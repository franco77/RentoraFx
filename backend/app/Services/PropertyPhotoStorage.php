<?php

namespace App\Services;

use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PropertyPhotoStorage
{
    public const MAX_PHOTOS = 20;

    private const MAX_PIXELS = 25_000_000;

    /**
     * Vuelve a codificar la imagen en JPEG. Además de reducirla, elimina los
     * metadatos (como la ubicación GPS) y cualquier contenido oculto en el archivo.
     */
    public function store(UploadedFile $file, Property $property, User $uploader): PropertyPhoto
    {
        $image = $this->read($file);
        $full = $this->encode($image, 1920, 82);
        $thumbnail = $this->encode($image, 480, 78);

        $id = (string) Str::uuid();
        $folder = "organizations/{$property->organization_id}/properties/{$property->id}/photos";
        $keys = ["{$folder}/{$id}.jpg", "{$folder}/{$id}-mini.jpg"];
        $disk = Storage::disk('local');

        try {
            if (! $disk->put($keys[0], $full['data']) || ! $disk->put($keys[1], $thumbnail['data'])) {
                abort(500, 'No se pudo almacenar la foto.');
            }

            return DB::transaction(function () use ($property, $uploader, $id, $keys, $full, $thumbnail) {
                // Bloquea la propiedad: varias subidas a la vez no superan el límite.
                Property::query()->lockForUpdate()->findOrFail($property->id);
                $photos = PropertyPhoto::query()->where('property_id', $property->id);
                if ($photos->count() >= self::MAX_PHOTOS) {
                    throw ValidationException::withMessages(['photo' => 'Cada propiedad admite '.self::MAX_PHOTOS.' fotos como máximo.']);
                }
                $photo = new PropertyPhoto([
                    'organization_id' => $property->organization_id,
                    'property_id' => $property->id,
                    'storage_key' => $keys[0],
                    'thumbnail_key' => $keys[1],
                    'width' => $full['width'],
                    'height' => $full['height'],
                    'size_bytes' => strlen($full['data']) + strlen($thumbnail['data']),
                    'position' => (int) $photos->max('position') + 1,
                    'uploaded_by' => $uploader->id,
                ]);
                $photo->id = $id;
                $photo->save();

                return $photo;
            });
        } catch (Throwable $exception) {
            $disk->delete($keys);
            throw $exception;
        }
    }

    public function delete(PropertyPhoto $photo): void
    {
        $photo->delete();
        DB::afterCommit(fn () => Storage::disk('local')->delete([$photo->storage_key, $photo->thumbnail_key]));
    }

    private function read(UploadedFile $file): GdImage
    {
        // Las dimensiones se miran antes de descomprimir: un archivo pequeño puede ocupar gigas en memoria.
        $size = @getimagesize($file->getRealPath());
        if (! $size || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages(['photo' => 'El archivo no es una imagen válida.']);
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['photo' => 'La foto es demasiado grande. El máximo son 25 megapíxeles.']);
        }
        $this->ensureMemory();

        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw ValidationException::withMessages(['photo' => 'El archivo no es una imagen válida.']);
        }

        $orientation = $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')
            ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1)
            : 1;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0;

        return $angle ? imagerotate($image, $angle, 0) : $image;
    }

    /** @return array{data: string, width: int, height: int} */
    private function encode(GdImage $source, int $maxSide, int $quality): array
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxSide / max($width, $height));
        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        // JPEG no tiene transparencia: se rellena de blanco en vez de negro.
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);
        imageinterlace($target, true);

        ob_start();
        imagejpeg($target, null, $quality);

        return ['data' => (string) ob_get_clean(), 'width' => imagesx($target), 'height' => imagesy($target)];
    }

    private function ensureMemory(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < 384 * 1024 * 1024) {
            ini_set('memory_limit', '384M');
        }
    }
}
