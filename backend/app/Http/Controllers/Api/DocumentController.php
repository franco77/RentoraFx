<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'lease_id' => ['nullable', 'uuid'],
            'property_id' => ['nullable', 'uuid'],
            'ticket_id' => ['nullable', 'uuid'],
            'type' => ['nullable', Rule::in($this->types())],
        ]);

        $documents = $this->visibleQuery($request->user())
            ->with($this->relations())
            ->when($request->lease_id, fn (Builder $query, string $leaseId) => $query->where('lease_id', $leaseId))
            ->when($request->property_id, fn (Builder $query, string $propertyId) => $query->where('property_id', $propertyId))
            ->when($request->ticket_id, fn (Builder $query, string $ticketId) => $query->where('ticket_id', $ticketId))
            ->when($request->type, fn (Builder $query, string $type) => $query->where('type', $type))
            ->latest('created_at')
            ->get();

        return response()->json([
            'data' => $documents->map(fn (Document $document) => $this->payload($document))->values(),
            'total' => $documents->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
            'type' => ['required', Rule::in($this->types())],
            'lease_id' => ['nullable', 'uuid'],
            'property_id' => ['nullable', 'uuid'],
            'tenant_id' => ['nullable', 'uuid'],
            'ticket_id' => ['nullable', 'uuid'],
        ]);

        $lease = isset($data['lease_id'])
            ? $this->visibleLeaseQuery($request->user())->findOrFail($data['lease_id'])
            : null;
        $property = $lease?->property ?? (isset($data['property_id'])
            ? $this->visiblePropertyQuery($request->user())->findOrFail($data['property_id'])
            : null);
        $tenant = $lease?->tenant ?? (isset($data['tenant_id'])
            ? $this->visibleTenantQuery($request->user())->findOrFail($data['tenant_id'])
            : null);
        $ticket = isset($data['ticket_id'])
            ? $this->visibleTicketQuery($request->user())->findOrFail($data['ticket_id'])
            : null;
        $property = $ticket?->property ?? $property;
        $tenant = $ticket?->tenant ?? $tenant;

        if ($lease && isset($data['property_id']) && $data['property_id'] !== $lease->property_id) {
            return response()->json(['message' => 'La propiedad no corresponde al contrato seleccionado.'], 422);
        }
        if ($lease && isset($data['tenant_id']) && $data['tenant_id'] !== $lease->tenant_id) {
            return response()->json(['message' => 'El inquilino no corresponde al contrato seleccionado.'], 422);
        }
        if ($ticket && $data['type'] !== 'maintenance') {
            return response()->json(['message' => 'Las evidencias de una incidencia deben ser documentos de mantenimiento.'], 422);
        }
        if (! $lease && ! $ticket && ! $property && ! $tenant) {
            return response()->json(['message' => 'Vincula el documento a un contrato, propiedad, inquilino o incidencia.'], 422);
        }

        $file = $data['file'];
        $documentId = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension());
        $storageKey = $file->storeAs(
            "organizations/{$request->user()->organization_id}/documents/{$documentId}",
            Str::uuid().($extension ? ".{$extension}" : ''),
            'local'
        );

        abort_if($storageKey === false, 500, 'No se pudo almacenar el documento.');

        try {
            $document = DB::transaction(function () use ($request, $file, $data, $documentId, $storageKey, $property, $lease, $tenant, $ticket) {
                $document = new Document([
                    'organization_id' => $request->user()->organization_id,
                    'property_id' => $property?->id,
                    'lease_id' => $lease?->id,
                    'tenant_id' => $tenant?->id,
                    'ticket_id' => $ticket?->id,
                    'type' => $data['type'],
                    'name' => Str::limit($file->getClientOriginalName(), 220, ''),
                    'storage_key' => $storageKey,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size_bytes' => $file->getSize(),
                    'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
                    'uploaded_by' => $request->user()->id,
                    'scan_status' => 'unscanned',
                ]);
                $document->id = $documentId;
                $document->save();
                $this->audit($request, 'document.created', $document, null, $this->payload($document->load($this->relations())));

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storageKey);
            throw $exception;
        }

        return response()->json(['data' => $this->payload($document->load($this->relations()))], 201);
    }

    public function download(Request $request, string $document): StreamedResponse
    {
        $record = $this->visibleQuery($request->user())->findOrFail($document);
        abort_unless(Storage::disk('local')->exists($record->storage_key), 404, 'El archivo ya no está disponible.');

        $this->audit($request, 'document.downloaded', $record, null, ['name' => $record->name]);

        return Storage::disk('local')->download($record->storage_key, $record->name, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $document): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($document);
        $before = $this->payload($record->load($this->relations()));
        $storageKey = $record->storage_key;

        DB::transaction(function () use ($request, $record, $before) {
            $record->delete();
            $this->audit($request, 'document.deleted', $record, $before, null);
        });
        Storage::disk('local')->delete($storageKey);

        return response()->json(null, 204);
    }

    private function visibleQuery(User $user): Builder
    {
        $query = Document::query()->where('organization_id', $user->organization_id);
        if ($user->role === 'owner') {
            $query->where(function (Builder $query) use ($user) {
                $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id))
                    ->orWhereHas('lease.property', fn (Builder $property) => $property->where('owner_id', $user->id));
            });
        } elseif ($user->role === 'tenant') {
            $query->where(function (Builder $query) use ($user) {
                $query->where('tenant_id', $user->id)
                    ->orWhereHas('lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id));
            });
        }

        return $query;
    }

    private function visibleLeaseQuery(User $user): Builder
    {
        return Lease::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->with(['property', 'tenant']);
    }

    private function visiblePropertyQuery(User $user): Builder
    {
        return Property::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->where('owner_id', $user->id));
    }

    private function visibleTenantQuery(User $user): Builder
    {
        return User::query()
            ->where('organization_id', $user->organization_id)
            ->where('role', 'tenant')
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('leases.property', fn (Builder $property) => $property->where('owner_id', $user->id)));
    }

    private function visibleTicketQuery(User $user): Builder
    {
        return Ticket::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->with(['property', 'tenant']);
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar documentos.');
    }

    private function relations(): array
    {
        return [
            'property:id,name,code',
            'lease:id,code,property_id,tenant_id',
            'tenant:id,name,email',
            'ticket:id,code,property_id,tenant_id',
            'uploader:id,name',
        ];
    }

    private function payload(Document $document): array
    {
        return [
            'id' => $document->id,
            'type' => $document->type,
            'name' => $document->name,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
            'scan_status' => $document->scan_status,
            'property' => $document->property,
            'lease' => $document->lease,
            'tenant' => $document->tenant,
            'ticket' => $document->ticket,
            'uploaded_by' => $document->uploader,
            'created_at' => $document->created_at,
        ];
    }

    private function types(): array
    {
        return ['contract', 'identity', 'property', 'receipt', 'maintenance', 'other'];
    }

    private function audit(Request $request, string $action, Document $document, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'document',
            'entity_id' => $document->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
