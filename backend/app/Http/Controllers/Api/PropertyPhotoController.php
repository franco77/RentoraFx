<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Services\AuditTrail;
use App\Services\PropertyPhotoStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyPhotoController extends Controller
{
    public function __construct(private readonly PropertyPhotoStorage $storage, private readonly AuditTrail $audit) {}

    /** Público pero firmado: solo se llega con un enlace emitido por la API a quien puede ver la propiedad. */
    public function show(PropertyPhoto $photo, string $size): StreamedResponse
    {
        $key = $size === 'thumbnail' ? $photo->thumbnail_key : $photo->storage_key;
        abort_unless(Storage::disk('local')->exists($key), 404);

        return Storage::disk('local')->response($key, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=10800, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, string $property): JsonResponse
    {
        $record = $this->property($request, $property);
        $data = $request->validate(['photo' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp']]);
        $photo = $this->storage->store($data['photo'], $record, $request->user());
        $this->audit->record($request, 'property.photo_added', 'property', $record->id, ['photo_id' => $photo->id]);

        return response()->json(['data' => $photo], 201);
    }

    /** Recibe todas las fotos en su nuevo orden. La primera es la portada. */
    public function reorder(Request $request, string $property): JsonResponse
    {
        $record = $this->property($request, $property);
        $ids = $request->validate(['photo_ids' => ['required', 'array', 'max:'.PropertyPhotoStorage::MAX_PHOTOS], 'photo_ids.*' => ['uuid', 'distinct']])['photo_ids'];

        DB::transaction(function () use ($record, $ids) {
            Property::query()->lockForUpdate()->findOrFail($record->id);
            $photos = $record->photos()->get()->keyBy('id');
            if ($photos->count() !== count($ids) || $photos->keys()->diff($ids)->isNotEmpty()) {
                throw ValidationException::withMessages(['photo_ids' => 'Las fotos han cambiado. Vuelve a abrir la galería.']);
            }
            foreach ($ids as $position => $id) {
                $photos[$id]->update(['position' => $position + 1]);
            }
        });
        $this->audit->record($request, 'property.photos_reordered', 'property', $record->id);

        return response()->json(['data' => $record->photos()->get()]);
    }

    public function destroy(Request $request, string $property, string $photo): JsonResponse
    {
        $record = $this->property($request, $property);
        $item = $record->photos()->findOrFail($photo);
        DB::transaction(function () use ($request, $record, $item) {
            $this->storage->delete($item);
            $this->audit->record($request, 'property.photo_deleted', 'property', $record->id, ['photo_id' => $item->id]);
        });

        return response()->json(null, 204);
    }

    private function property(Request $request, string $id): Property
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar las fotos.');

        return Property::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn ($query) => $query->where('owner_id', $user->id))
            ->findOrFail($id);
    }
}
