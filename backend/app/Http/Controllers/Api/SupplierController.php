<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->ensureManager($request->user());
        $request->validate([
            'active' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $this->visibleQuery($request->user());
        $query->when($request->has('active'), fn (Builder $query) => $query->where('active', $request->boolean('active')));
        $query->when($request->search, function (Builder $query, string $search) {
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn (Builder $nested) => $nested
                ->where('name', $operator, "%{$search}%")
                ->orWhere('category', $operator, "%{$search}%")
                ->orWhere('contact_name', $operator, "%{$search}%")
                ->orWhere('email', $operator, "%{$search}%")
                ->orWhere('phone', $operator, "%{$search}%"));
        });

        return response()->json($this->mapPaginator($query->orderBy('name')->paginate($request->integer('per_page', 100))));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureManager($user);
        $supplier = DB::transaction(function () use ($request, $user) {
            $supplier = Supplier::create([
                ...$this->validated($request),
                'organization_id' => $user->organization_id,
            ]);
            $this->audit($request, 'supplier.created', $supplier, null, $supplier->toArray());

            return $supplier;
        });

        return response()->json(['data' => $this->payload($supplier)], 201);
    }

    public function show(Request $request, string $supplier): JsonResponse
    {
        $this->ensureManager($request->user());

        return response()->json(['data' => $this->payload($this->visibleQuery($request->user())->findOrFail($supplier))]);
    }

    public function update(Request $request, string $supplier): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($supplier);
        $before = $record->toArray();
        $data = $this->validated($request, $record);

        DB::transaction(function () use ($request, $record, $before, $data) {
            $record->update($data);
            $this->audit($request, 'supplier.updated', $record, $before, $record->fresh()->toArray());
        });

        return response()->json(['data' => $this->payload($record->fresh())]);
    }

    public function destroy(Request $request, string $supplier): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($supplier);
        $before = $record->toArray();

        DB::transaction(function () use ($request, $record, $before) {
            $record->delete();
            $this->audit($request, 'supplier.deleted', $record, $before, null);
        });

        return response()->json(null, 204);
    }

    private function visibleQuery(User $user): Builder
    {
        return Supplier::query()->where('organization_id', $user->organization_id);
    }

    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $uniqueName = Rule::unique('suppliers', 'name')->where('organization_id', $request->user()->organization_id);
        if ($supplier) $uniqueName->ignore($supplier->id);

        return $request->validate([
            'name' => ['required', 'string', 'max:160', $uniqueName],
            'category' => ['nullable', 'string', 'max:60'],
            'contact_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'active' => ['required', 'boolean'],
        ]);
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar proveedores.');
    }

    private function payload(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'category' => $supplier->category,
            'contact_name' => $supplier->contact_name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'tax_id' => $supplier->tax_id,
            'notes' => $supplier->notes,
            'active' => $supplier->active,
            'created_at' => $supplier->created_at,
            'updated_at' => $supplier->updated_at,
        ];
    }

    private function mapPaginator(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'data' => collect($paginator->items())->map(fn (Supplier $supplier) => $this->payload($supplier))->values(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function audit(Request $request, string $action, Supplier $supplier, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id, 'action' => $action, 'entity_type' => 'supplier', 'entity_id' => $supplier->id,
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null, 'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
        ]);
    }
}
