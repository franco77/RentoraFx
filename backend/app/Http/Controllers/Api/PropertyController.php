<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['available', 'rented', 'maintenance'])],
            'type' => ['nullable', Rule::in(['house', 'apartment', 'commercial'])],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $this->visibleQuery($request->user())->with('owner:id,name,email');
        $query->when($request->status, fn (Builder $q, string $status) => $q->where('status', $status));
        $query->when($request->type, fn (Builder $q, string $type) => $q->where('type', $type));
        $query->when($request->search, function (Builder $q, string $search) {
            $q->where(fn (Builder $nested) => $nested
                ->where('name', 'ilike', "%{$search}%")
                ->orWhere('code', 'ilike', "%{$search}%")
                ->orWhere('city', 'ilike', "%{$search}%"));
        });

        $page = $query->latest()->paginate($request->integer('per_page', 15));
        $page->getCollection()->each(fn (Property $property) => $this->hidePrivateFields($request->user(), $property));

        return response()->json($page);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureManager($user);
        $data = $this->validated($request);
        $data = $this->onlyAdminFields($user, $data);
        $data['organization_id'] = $user->organization_id;
        $data['owner_id'] = $user->role === 'owner' ? $user->id : ($data['owner_id'] ?? $user->id);

        $property = DB::transaction(function () use ($request, $data) {
            $property = Property::create($data);
            $this->audit($request, 'property.created', $property, null, $property->toArray());

            return $property;
        });

        return response()->json(['data' => $property->load('owner:id,name,email')], 201);
    }

    public function show(Request $request, string $property): JsonResponse
    {
        $record = $this->visibleQuery($request->user())
            ->with([
                'owner:id,name,email',
                'leases' => fn ($leases) => $leases->when($request->user()->role === 'tenant', fn ($query) => $query->where('tenant_id', $request->user()->id)),
                'leases.tenant:id,name,email',
            ])
            ->findOrFail($property);
        $this->hidePrivateFields($request->user(), $record);

        return response()->json(['data' => $record]);
    }

    public function update(Request $request, string $property): JsonResponse
    {
        $user = $request->user();
        $this->ensureManager($user);
        $record = $this->visibleQuery($user)->findOrFail($property);
        $before = $record->toArray();
        $data = $this->validated($request, $record);
        $data = $this->onlyAdminFields($user, $data);
        if ($user->role === 'owner') {
            unset($data['owner_id']);
        }

        DB::transaction(function () use ($request, $record, $before, $data) {
            $record->update($data);
            $this->audit($request, 'property.updated', $record, $before, $record->fresh()->toArray());
        });

        return response()->json(['data' => $record->fresh()->load('owner:id,name,email')]);
    }

    public function destroy(Request $request, string $property): JsonResponse
    {
        $user = $request->user();
        $this->ensureManager($user);
        $record = $this->visibleQuery($user)->findOrFail($property);
        abort_if($record->leases()->where('status', 'active')->exists(), 422, 'La propiedad tiene un contrato activo. Finalízalo antes de eliminarla.');
        $before = $record->toArray();

        DB::transaction(function () use ($request, $record, $before) {
            $record->delete();
            $this->audit($request, 'property.deleted', $record, $before, null);
        });

        return response()->json(null, 204);
    }

    private function visibleQuery(User $user): Builder
    {
        $query = Property::query()->where('organization_id', $user->organization_id);
        if ($user->role === 'owner') {
            $query->where('owner_id', $user->id);
        } elseif ($user->role === 'tenant') {
            $query->whereHas('leases', fn (Builder $lease) => $lease->where('tenant_id', $user->id));
        }

        return $query;
    }

    /** La comisión la fija el administrador; el propietario solo la consulta. */
    private function onlyAdminFields(User $user, array $data): array
    {
        if ($user->role !== 'admin') {
            unset($data['management_fee_percent']);
        }

        return $data;
    }

    private function hidePrivateFields(User $user, Property $property): void
    {
        if ($user->role === 'tenant') {
            $property->makeHidden(['acquisition_cost_minor', 'market_value_minor', 'management_fee_percent']);
            if ($property->relationLoaded('leases')) {
                $property->leases->each(fn ($lease) => $lease->makeHidden('termination_reason'));
            }
        }
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar propiedades.');
    }

    private function validated(Request $request, ?Property $property = null): array
    {
        $user = $request->user();
        $uniqueCode = Rule::unique('properties', 'code')->where('organization_id', $user->organization_id);
        if ($property) {
            $uniqueCode->ignore($property->id);
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:40', $uniqueCode],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(['house', 'apartment', 'commercial'])],
            'status' => ['required', Rule::in(['available', 'rented', 'maintenance'])],
            'address_line' => ['required', 'string', 'max:220'],
            'city' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['required', 'string', 'size:2'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:100'],
            'bathrooms' => ['nullable', 'numeric', 'min:0'],
            'area_m2' => ['nullable', 'numeric', 'min:0'],
            'acquisition_cost_minor' => ['nullable', 'integer', 'min:0'],
            'market_value_minor' => ['nullable', 'integer', 'min:0'],
            'management_fee_percent' => ['sometimes', 'numeric', 'between:0,100'],
            'features' => ['nullable', 'array'],
            'owner_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('organization_id', $user->organization_id)],
        ]);
    }

    private function audit(Request $request, string $action, Property $property, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'property',
            'entity_id' => $property->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
