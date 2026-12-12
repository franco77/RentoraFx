<?php

namespace Tests\Feature;

use App\Models\PropertyPhoto;
use App\Models\User;
use App\Services\PropertyPhotoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PropertyPhotoTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->rental();
    }

    public function test_photos_are_resized_and_served_through_expiring_links(): void
    {
        $photo = $this->upload($this->owner, UploadedFile::fake()->image('salon.png', 3000, 1500))->assertCreated()
            ->assertJsonPath('data.width', 1920)->assertJsonPath('data.height', 960)
            ->assertJsonMissingPath('data.storage_key')->json('data');
        $this->assertCount(2, Storage::disk('local')->allFiles());

        // Las etiquetas <img> no envían el token: basta el enlace firmado.
        $this->flushHeaders();
        $response = $this->get($photo['thumbnail_url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([480, 240], array_slice(getimagesizefromstring($response->streamedContent()), 0, 2));

        $this->get(strtok($photo['url'], '?'))->assertForbidden();
        $this->get(str_replace('/thumbnail?', '/full?', $photo['thumbnail_url']))->assertForbidden();
        $this->travel(4)->hours();
        $this->get($photo['url'])->assertForbidden();
    }

    public function test_metadata_is_removed_and_orientation_applied(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'foto');
        $image = imagecreatetruecolor(80, 40);
        imagejpeg($image, $path);
        $this->assertNotFalse($data = file_get_contents($path));
        // EXIF mínimo: orientación 6 (girada 90°) y un texto que no debe sobrevivir.
        $tiff = "II*\0".pack('V', 8).pack('v', 2)
            .pack('vvVV', 0x0112, 3, 1, 6)
            .pack('vvVV', 0x010E, 2, 16, 38).pack('V', 0)."UBICACION-GPS-1\0";
        $exif = "Exif\0\0".$tiff;
        file_put_contents($path, substr($data, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($data, 2));
        $this->assertSame(6, exif_read_data($path)['Orientation']);

        $this->upload($this->owner, new UploadedFile($path, 'movil.jpg', 'image/jpeg', null, true))->assertCreated()
            ->assertJsonPath('data.width', 40)->assertJsonPath('data.height', 80);
        $this->assertStringNotContainsString('UBICACION', Storage::disk('local')->get(PropertyPhoto::first()->storage_key));
        unlink($path);
    }

    public function test_files_that_are_not_safe_images_are_rejected(): void
    {
        $this->upload($this->owner, UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'))->assertUnprocessable();
        $this->upload($this->owner, UploadedFile::fake()->create('plano.pdf', 10, 'application/pdf'))->assertUnprocessable();

        // Un PNG que declara 30000 × 30000 píxeles en muy pocos bytes.
        $header = 'IHDR'.pack('NNCCCCC', 30000, 30000, 8, 2, 0, 0, 0);
        $bomb = "\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header)).pack('N', 0).'IEND'.pack('N', crc32('IEND'));
        $this->upload($this->owner, UploadedFile::fake()->createWithContent('bomba.png', $bomb))->assertUnprocessable()
            ->assertJsonPath('message', 'La foto es demasiado grande. El máximo son 25 megapíxeles.');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_first_photo_is_the_cover_and_can_be_changed(): void
    {
        [$first, $second, $third] = array_map(fn () => $this->upload($this->owner)->json('data.id'), range(1, 3));
        $url = "/api/v1/properties/{$this->property->id}/photos/order";

        $this->putJson($url, ['photo_ids' => [$third, $first]])->assertUnprocessable();
        $this->putJson($url, ['photo_ids' => [$third, $first, $second]])->assertOk()->assertJsonPath('data.0.id', $third);
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonPath('data.0.photos.0.id', $third)->assertJsonCount(3, 'data.0.photos');

        $this->deleteJson("/api/v1/properties/{$this->property->id}/photos/{$third}")->assertNoContent();
        $this->getJson("/api/v1/properties/{$this->property->id}")->assertJsonPath('data.photos.0.id', $first);
        $this->assertCount(4, Storage::disk('local')->allFiles());
        $this->assertDatabaseHas('audit_logs', ['action' => 'property.photo_deleted', 'entity_id' => $this->property->id]);
    }

    public function test_the_number_of_photos_is_limited(): void
    {
        foreach (range(1, PropertyPhotoStorage::MAX_PHOTOS) as $position) {
            PropertyPhoto::create([
                'organization_id' => $this->organization->id, 'property_id' => $this->property->id, 'storage_key' => "{$position}.jpg",
                'thumbnail_key' => "{$position}-mini.jpg", 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'position' => $position,
            ]);
        }
        $this->upload($this->owner)->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_managers_of_the_property_change_photos(): void
    {
        $id = $this->upload($this->owner)->assertCreated()->json('data.id');
        $url = "/api/v1/properties/{$this->property->id}/photos";

        $this->upload($this->tenant)->assertForbidden();
        $this->deleteJson("{$url}/{$id}")->assertForbidden();
        $this->getJson("/api/v1/properties/{$this->property->id}")->assertOk()->assertJsonPath('data.photos.0.id', $id);

        $this->upload($this->user('owner'))->assertNotFound();
        $this->deleteJson("{$url}/{$id}")->assertNotFound();
        $this->putJson("{$url}/order", ['photo_ids' => [$id]])->assertNotFound();
        $this->assertSame(1, PropertyPhoto::count());
    }

    private function upload(User $user, ?UploadedFile $file = null): TestResponse
    {
        return $this->as($user)->post(
            "/api/v1/properties/{$this->property->id}/photos",
            ['photo' => $file ?? UploadedFile::fake()->image('foto.jpg', 60, 40)],
            ['Accept' => 'application/json'],
        );
    }
}
