<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DocumentStorage
{
    /**
     * Guarda el archivo en el disco privado y su registro. Si el registro o la
     * acción posterior fallan, elimina el archivo para no dejar restos.
     */
    public function store(UploadedFile $file, User $uploader, array $attributes, ?callable $afterSave = null): Document
    {
        $documentId = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension());
        $storageKey = $file->storeAs(
            "organizations/{$uploader->organization_id}/documents/{$documentId}",
            Str::uuid().($extension ? ".{$extension}" : ''),
            'local',
        );
        if ($storageKey === false) {
            throw new HttpException(500, 'No se pudo almacenar el documento.');
        }

        try {
            return DB::transaction(function () use ($file, $uploader, $attributes, $afterSave, $documentId, $storageKey) {
                $document = new Document([
                    ...$attributes,
                    'organization_id' => $uploader->organization_id,
                    'name' => Str::limit($file->getClientOriginalName(), 220, ''),
                    'storage_key' => $storageKey,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size_bytes' => $file->getSize(),
                    'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
                    'uploaded_by' => $uploader->id,
                    'scan_status' => 'unscanned',
                ]);
                $document->id = $documentId;
                $document->save();
                if ($afterSave) {
                    $afterSave($document);
                }

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storageKey);
            throw $exception;
        }
    }
}
