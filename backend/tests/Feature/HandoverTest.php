<?php

namespace Tests\Feature;

use App\Models\HandoverItem;
use App\Models\HandoverPhoto;
use App\Models\HandoverReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class HandoverTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    private const ITEMS = [
        ['area' => 'Salón', 'name' => 'Sofá', 'quantity' => 1, 'condition' => 'good', 'notes' => 'Gris'],
        ['area' => 'Cocina', 'name' => 'Sillas', 'quantity' => 4, 'condition' => 'new'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-08-15 12:00:00');
        $this->rental();
    }

    public function test_entry_report_is_written_closed_and_accepted_by_the_tenant(): void
    {
        $id = $this->as($this->owner)->create('check_in')->assertCreated()->assertJsonPath('data.0.status', 'draft')->json('data.0.id');
        $this->create('check_in')->assertUnprocessable();
        $this->postJson("/api/v1/handovers/{$id}/finalize")->assertUnprocessable();

        $items = $this->save($id, self::ITEMS, ['readings' => [['name' => 'Luz', 'value' => '1204']], 'keys' => '2 juegos'])->assertOk()
            ->assertJsonPath('data.0.items.1.name', 'Sillas')->assertJsonPath('data.0.readings.0.value', '1204')->json('data.0.items');
        // Guardar de nuevo conserva los elementos, cambia el orden y quita los que no llegan.
        $saved = $this->save($id, [[...$items[1], 'quantity' => 6], ['area' => 'Baño', 'name' => 'Espejo', 'quantity' => 1, 'condition' => 'fair']])->assertOk()
            ->assertJsonPath('data.0.items.0.id', $items[1]['id'])->assertJsonPath('data.0.items.0.quantity', 6)->assertJsonCount(2, 'data.0.items')->json('data.0.items');
        $this->save($id, [$items[0]])->assertUnprocessable();
        $this->save($id, $saved, ['occurred_on' => '2026-08-16'])->assertUnprocessable();

        $this->as($this->tenant)->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
        $this->as($this->owner)->postJson("/api/v1/handovers/{$id}/finalize")->assertOk()->assertJsonPath('data.0.status', 'final');
        $this->assertDatabaseHas('notifications', ['user_id' => $this->tenant->id, 'channel' => 'email']);
        $this->save($id, $saved)->assertUnprocessable();
        $this->deleteJson("/api/v1/handovers/{$id}")->assertUnprocessable();

        $this->as($this->tenant)->getJson($this->url())->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/handovers/{$id}/respond", ['accepted' => false])->assertUnprocessable();
        $this->postJson("/api/v1/handovers/{$id}/respond", ['accepted' => false, 'comments' => 'El espejo está roto'])->assertOk()->assertJsonPath('data.0.response', 'objected');
        $this->postJson("/api/v1/handovers/{$id}/respond", ['accepted' => true])->assertUnprocessable();
        $this->assertDatabaseHas('notifications', ['user_id' => $this->owner->id, 'channel' => 'email']);

        // Con objeciones se corrige y se vuelve a pedir la respuesta; aceptada ya no cambia.
        $this->as($this->owner)->postJson("/api/v1/handovers/{$id}/reopen")->assertOk()->assertJsonPath('data.0.response', null)->assertJsonPath('data.0.response_comments', null);
        $this->postJson("/api/v1/handovers/{$id}/finalize")->assertOk();
        $this->as($this->tenant)->postJson("/api/v1/handovers/{$id}/respond", ['accepted' => true])->assertOk()->assertJsonPath('data.0.response', 'accepted');
        $this->as($this->owner)->postJson("/api/v1/handovers/{$id}/reopen")->assertUnprocessable();
    }

    public function test_exit_report_starts_from_the_entry_even_after_a_renewal(): void
    {
        $entry = $this->finalEntry();
        $this->photo($entry, HandoverItem::query()->where('name', 'Sofá')->value('id'), reopen: true);
        $this->lease->update(['status' => 'renewed']);
        $renewal = $this->lease($this->property, $this->tenant, 'CTR-002', ['previous_lease_id' => $this->lease->id]);

        $this->postJson("/api/v1/contracts/{$renewal->id}/handovers", ['type' => 'check_in'])->assertUnprocessable();
        $reports = $this->postJson("/api/v1/contracts/{$renewal->id}/handovers", ['type' => 'check_out'])->assertCreated()
            ->assertJsonPath('data.0.id', $entry)->assertJsonCount(1, 'data.0.photos')->json('data');
        $exit = $reports[1];
        $this->assertSame(['item_id' => $reports[0]['items'][0]['id'], 'quantity' => 1, 'condition' => 'good', 'notes' => 'Gris'], $exit['items'][0]['initial']);
        $this->assertNull($exit['items'][0]['notes']);
        $this->assertSame(['name' => 'Luz', 'value' => null], $exit['readings'][0]);
        $this->postJson("/api/v1/handovers/{$entry}/reopen")->assertUnprocessable();
        $this->save($exit['id'], [[...$exit['items'][0], 'condition' => 'missing'], $exit['items'][1]])->assertOk()
            ->assertJsonPath('data.1.items.0.condition', 'missing')->assertJsonPath('data.1.items.0.initial.condition', 'good');
        $this->travel(5)->minutes();
        $this->postJson("/api/v1/handovers/{$exit['id']}/finalize")->assertOk();
        $pdf = $this->get("/api/v1/handovers/{$exit['id']}/report.pdf")->assertOk()->assertDownload('acta-de-salida-ctr-002.pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // La siguiente entrega del inmueble parte de lo que quedó: sin lo que falta.
        $next = $this->lease($this->property, $this->user('tenant'), 'CTR-003');
        $this->postJson("/api/v1/contracts/{$next->id}/handovers", ['type' => 'check_in'])->assertCreated()
            ->assertJsonCount(1, 'data.0.items')->assertJsonPath('data.0.items.0.name', 'Sillas')->assertJsonPath('data.0.items.0.initial', null);
    }

    public function test_entry_cannot_change_once_there_is_an_exit(): void
    {
        $this->as($this->owner)->create('check_in')->assertCreated();
        $this->create('check_out')->assertUnprocessable();
        $entry = HandoverReport::sole();
        $this->save($entry->id, self::ITEMS)->assertOk();
        $this->postJson("/api/v1/handovers/{$entry->id}/finalize")->assertOk();
        $this->create('check_out')->assertCreated()->assertJsonCount(2, 'data');
        $this->postJson("/api/v1/handovers/{$entry->id}/reopen")->assertUnprocessable();
    }

    public function test_photos_belong_to_the_report_and_disappear_with_it(): void
    {
        $id = $this->as($this->owner)->create('check_in')->json('data.0.id');
        $items = $this->save($id, self::ITEMS)->json('data.0.items');
        $linked = $this->photo($id, $items[0]['id'])->assertCreated()->assertJsonMissingPath('data.storage_key')->json('data');
        $general = $this->photo($id)->assertCreated()->json('data');
        $this->photo($id, HandoverReport::sole()->id)->assertUnprocessable();
        $this->assertCount(4, Storage::disk('local')->allFiles());

        $this->flushHeaders();
        $this->get($linked['thumbnail_url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(strtok($linked['url'], '?'))->assertForbidden();

        $this->as($this->owner)->save($id, [$items[1]])->assertOk()->assertJsonCount(1, 'data.0.photos');
        $this->assertCount(2, Storage::disk('local')->allFiles());
        $this->deleteJson("/api/v1/handovers/{$id}/photos/{$general['id']}")->assertOk()->assertJsonCount(0, 'data.0.photos');
        $this->photo($id)->assertCreated();
        $this->deleteJson("/api/v1/handovers/{$id}")->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, HandoverPhoto::count());
    }

    public function test_access_is_limited_to_the_people_of_the_contract(): void
    {
        $id = $this->finalEntry();
        $actions = fn () => [
            $this->getJson($this->url()), $this->create('check_out'), $this->save($id, self::ITEMS), $this->photo($id),
            $this->postJson("/api/v1/handovers/{$id}/reopen"), $this->deleteJson("/api/v1/handovers/{$id}"), $this->getJson("/api/v1/handovers/{$id}/report.pdf"),
        ];

        $this->as($this->user('owner'));
        foreach ($actions() as $response) {
            $response->assertNotFound();
        }
        $this->as($this->user('tenant'))->getJson($this->url())->assertNotFound();
        $this->postJson("/api/v1/handovers/{$id}/respond", ['accepted' => true])->assertNotFound();

        $this->as($this->tenant);
        $this->assertSame([200, 403, 403, 403, 403, 403, 200], array_map(fn (TestResponse $response) => $response->status(), $actions()));
        $this->as($this->owner)->postJson("/api/v1/handovers/{$id}/respond", ['accepted' => true])->assertForbidden();

        $this->lease->update(['status' => 'draft']);
        $this->create('check_out')->assertUnprocessable();
        $url = $this->url();
        $this->rental();
        $this->as($this->user('admin'))->getJson($url)->assertNotFound();
        $this->getJson("/api/v1/handovers/{$id}/report.pdf")->assertNotFound();
    }

    private function url(): string
    {
        return "/api/v1/contracts/{$this->lease->id}/handovers";
    }

    private function create(string $type): TestResponse
    {
        return $this->postJson($this->url(), ['type' => $type]);
    }

    private function save(string $id, array $items, array $data = []): TestResponse
    {
        return $this->putJson("/api/v1/handovers/{$id}", ['occurred_on' => '2026-08-15', 'items' => $items, ...$data]);
    }

    private function finalEntry(): string
    {
        $id = $this->as($this->owner)->create('check_in')->json('data.0.id');
        $this->save($id, self::ITEMS, ['readings' => [['name' => 'Luz', 'value' => '1204']]])->assertOk();
        $this->postJson("/api/v1/handovers/{$id}/finalize")->assertOk();

        return $id;
    }

    private function photo(string $id, ?string $item = null, bool $reopen = false): TestResponse
    {
        if ($reopen) {
            $this->postJson("/api/v1/handovers/{$id}/reopen")->assertOk();
        }
        $response = $this->post("/api/v1/handovers/{$id}/photos", array_filter(['photo' => UploadedFile::fake()->image('foto.jpg', 60, 40), 'item_id' => $item]), ['Accept' => 'application/json']);
        if ($reopen) {
            $this->postJson("/api/v1/handovers/{$id}/finalize")->assertOk();
        }

        return $response;
    }
}
