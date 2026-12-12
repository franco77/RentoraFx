<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElectronicDocument;
use App\Services\ElectronicInvoicing\DocumentSender;
use App\Services\ElectronicInvoicing\InvoicingSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Recibe del proveedor el resultado de un documento, cuando no lo da al enviarlo. */
class ElectronicInvoicingCallbackController extends Controller
{
    public function __invoke(Request $request, string $organization, InvoicingSettings $settings, DocumentSender $sender): JsonResponse
    {
        $secret = $settings->get($organization)['secret'];
        abort_unless($secret && DocumentSender::isSigned($request->getContent(), (string) $request->header('X-Rentora-Signature'), $secret), 401, 'Firma no válida.');
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', Rule::in(['sent', 'accepted', 'rejected'])],
            'reference' => ['nullable', 'string', 'max:160'],
            'official_id' => ['nullable', 'string', 'max:200'],
            'verification_url' => ['nullable', 'url:http,https', 'max:1000'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);
        $document = ElectronicDocument::query()->where('organization_id', $organization)->findOrFail($data['id']);
        abort_if($document->status === 'issued', 409, 'Este documento no se ha enviado al proveedor.');
        $record = $sender->resolve($document, (int) $data['revision'], $data['status'], $data);

        return response()->json(['data' => $record->only(['id', 'revision', 'status'])]);
    }
}
