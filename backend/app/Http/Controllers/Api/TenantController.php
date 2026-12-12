<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class TenantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $this->visibleQuery($request->user())
            ->with(['tenantProfile', 'leases' => fn ($lease) => $this->visibleLeases($lease, $request->user())]);

        $query->when($request->status, fn (Builder $builder, string $status) => $builder->where('status', $status));
        $query->when($request->search, function (Builder $builder, string $search) {
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $builder->where(fn (Builder $nested) => $nested
                ->where('name', $operator, "%{$search}%")
                ->orWhere('email', $operator, "%{$search}%")
                ->orWhere('phone', $operator, "%{$search}%"));
        });

        $tenants = $query->latest()->paginate($request->integer('per_page', 15));

        return response()->json($this->mapPaginator($tenants));
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $this->validated($request);

        $tenant = DB::transaction(function () use ($request, $data) {
            $tenant = User::create([
                'organization_id' => $request->user()->organization_id,
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'role' => 'tenant',
                'created_by' => $request->user()->id,
                'status' => $data['status'],
                'password' => $data['password'],
            ]);
            $this->saveProfile($tenant, $data);
            $this->audit($request, 'tenant.created', $tenant, null, $tenant->toArray());

            return $tenant;
        });

        return response()->json(['data' => $this->tenantPayload($this->loadTenant($tenant))], 201);
    }

    public function show(Request $request, string $tenant): JsonResponse
    {
        $record = $this->loadTenant($this->visibleQuery($request->user())->findOrFail($tenant));

        return response()->json(['data' => $this->tenantPayload($record)]);
    }

    public function update(Request $request, string $tenant): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($tenant);
        $data = $this->validated($request, $record);
        if (! empty($data['password']) || $data['status'] !== $record->status || $data['email'] !== mb_strtolower($record->email)) {
            $this->ensureAccountCanBeManaged($request->user(), $record);
        }
        $before = $this->tenantPayload($this->loadTenant($record));

        DB::transaction(function () use ($request, $record, $data, $before) {
            $attributes = [
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'status' => $data['status'],
            ];
            if (! empty($data['password'])) {
                $attributes['password'] = $data['password'];
            }
            $record->update($attributes);
            if (! empty($data['password'])) {
                $record->revokeSessions();
            }
            $this->saveProfile($record, $data);
            $after = $this->tenantPayload($this->loadTenant($record->fresh()));
            $this->audit($request, 'tenant.updated', $record, $before, $after);
        });

        return response()->json(['data' => $this->tenantPayload($this->loadTenant($record->fresh()))]);
    }

    public function destroy(Request $request, string $tenant): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($tenant);
        $this->ensureAccountCanBeManaged($request->user(), $record);
        if ($record->leases()->where('status', 'active')->exists()) {
            return response()->json(['message' => 'No se puede eliminar un inquilino con contratos activos.'], 422);
        }
        $before = $this->tenantPayload($this->loadTenant($record));

        DB::transaction(function () use ($request, $record, $before) {
            $record->delete();
            $this->audit($request, 'tenant.deleted', $record, $before, null);
        });

        return response()->json(null, 204);
    }

    private function visibleQuery(User $user): Builder
    {
        return User::query()->tenantsVisibleTo($user);
    }

    /** Un propietario solo ve los contratos del inquilino en sus propios inmuebles. */
    private function visibleLeases($leases, User $user)
    {
        return $leases
            ->when($user->role === 'owner', fn ($query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->with(['property:id,name,code', 'invoices:id,lease_id,balance_minor,status'])
            ->latest('start_date');
    }

    /**
     * Las credenciales de un inquilino compartido con otro propietario solo las
     * cambia un administrador: de lo contrario se podría entrar en su cuenta.
     */
    private function ensureAccountCanBeManaged(User $user, User $tenant): void
    {
        abort_if(
            $user->role === 'owner' && $tenant->leases()->whereHas('property', fn (Builder $property) => $property->where('owner_id', '!=', $user->id))->exists(),
            403,
            'Este inquilino también tiene contratos con otro propietario. Pide a un administrador que cambie su correo, contraseña o estado.',
        );
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar inquilinos.');
    }

    private function validated(Request $request, ?User $tenant = null): array
    {
        if ($request->filled('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }

        $uniqueEmail = Rule::unique('users', 'email')
            ->where('organization_id', $request->user()->organization_id);
        if ($tenant) {
            $uniqueEmail->ignore($tenant->id);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', $uniqueEmail],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => [$tenant ? 'nullable' : 'required', 'string', Password::min(8)->letters()->numbers()],
            'document_type' => ['nullable', 'string', 'max:30'],
            'document_number' => ['nullable', 'string', 'max:120'],
            'preferred_channel' => ['required', Rule::in(['email', 'whatsapp', 'phone'])],
            'emergency_contact' => ['nullable', 'array'],
            'emergency_contact.name' => ['nullable', 'string', 'max:160'],
            'emergency_contact.phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function saveProfile(User $tenant, array $data): void
    {
        $profile = [
            'document_type' => $data['document_type'] ?? null,
            'preferred_channel' => $data['preferred_channel'],
            'emergency_contact' => $data['emergency_contact'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
        if (array_key_exists('document_number', $data)) {
            $profile['document_number_encrypted'] = $data['document_number']
                ? Crypt::encryptString($data['document_number'])
                : null;
        }
        $tenant->tenantProfile()->updateOrCreate([], $profile);
    }

    private function loadTenant(User $tenant): User
    {
        return $tenant->load(['tenantProfile', 'leases' => fn ($lease) => $this->visibleLeases($lease, request()->user())]);
    }

    private function tenantPayload(User $tenant): array
    {
        $activeLease = $tenant->leases->firstWhere('status', 'active');
        $balance = $tenant->leases
            ->flatMap->invoices
            ->whereIn('status', ['pending', 'overdue'])
            ->sum('balance_minor');
        $encryptedDocument = $tenant->tenantProfile?->getRawOriginal('document_number_encrypted');
        $document = $encryptedDocument ? Crypt::decryptString($encryptedDocument) : null;

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'email' => $tenant->email,
            'phone' => $tenant->phone,
            'status' => $tenant->status,
            'created_at' => $tenant->created_at,
            'profile' => [
                'document_type' => $tenant->tenantProfile?->document_type,
                'document_number_masked' => $document ? str_repeat('•', max(0, mb_strlen($document) - 4)).mb_substr($document, -4) : null,
                'preferred_channel' => $tenant->tenantProfile?->preferred_channel ?? 'email',
                'emergency_contact' => $tenant->tenantProfile?->emergency_contact,
                'notes' => $tenant->tenantProfile?->notes,
            ],
            'active_lease' => $activeLease ? [
                'id' => $activeLease->id,
                'code' => $activeLease->code,
                'start_date' => $activeLease->start_date,
                'end_date' => $activeLease->end_date,
                'property' => $activeLease->property,
            ] : null,
            'balance_minor' => $balance,
        ];
    }

    private function mapPaginator(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'data' => collect($paginator->items())->map(fn (User $tenant) => $this->tenantPayload($tenant))->values(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function audit(Request $request, string $action, User $tenant, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'tenant',
            'entity_id' => $tenant->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
