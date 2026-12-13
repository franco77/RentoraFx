<?php

namespace App\Services;

use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class PropertyPhotoStorage
{
    public const MAX_PHOTOS = 20;

    public function __construct(private readonly PhotoFiles $files) {}

    public function store(UploadedFile $file, Property $property, User $uploader): PropertyPhoto
    {
        return $this->files->store($file, "organizations/{$property->organization_id}/properties/{$property->id}/photos", function (string $id, array $data) use ($property, $uploader) {
            // Bloquea la propiedad: varias subidas a la vez no superan el límite.
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $photos = PropertyPhoto::query()->where('property_id', $property->id);
            if ($photos->count() >= self::MAX_PHOTOS) {
                throw ValidationException::withMessages(['photo' => 'Cada propiedad admite '.self::MAX_PHOTOS.' fotos como máximo.']);
            }
            $photo = new PropertyPhoto([
                ...$data,
                'organization_id' => $property->organization_id,
                'property_id' => $property->id,
                'position' => (int) $photos->max('position') + 1,
                'uploaded_by' => $uploader->id,
            ]);
            $photo->id = $id;
            $photo->save();

            return $photo;
        });
    }

    public function delete(PropertyPhoto $photo): void
    {
        $photo->delete();
        $this->files->delete([$photo]);
    }
}
