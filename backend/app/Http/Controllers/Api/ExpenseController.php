<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Property;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'property_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $this->visibleQuery($request->user())->with(['property:id,name,code', 'supplier:id,name,phone,email']);
        $query->when($request->property_id, fn (Builder $query, string $propertyId) => $query->where('property_id', $propertyId));
        $query->when($request->category, fn (Builder $query, string $category) => $query->where('category', $category));
        $query->when($request->from, fn (Builder $query, string $from) => $query->whereDate('incurred_at', '>=', $from));
        $query->when($request->to, fn (Builder $query, string $to) => $query->whereDate('incurred_at', '<=', $to));
        $query->when($request->search, function (Builder $query, string $search) {
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn (Builder $nested) => $nested
                ->where('description', $operator, "%{$search}%")
                ->orWhere('vendor', $operator, "%{$search}%")
                ->orWhereHas('property', fn (Builder $property) => $property
                    ->where('name', $operator, "%{$search}%")
                    ->orWhere('code', $operator, "%{$search}%")));
        });

        return response()->json($this->mapPaginator($query->latest('incurred_at')->latest()->paginate($request->integer('per_page', 15))));
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $this->validated($request);
        $this->visiblePropertyQuery($request->user())->findOrFail($data['property_id']);
        $data['organization_id'] = $request->user()->organization_id;
        $data['currency'] = $data['currency'] ?? $request->user()->organization->currency;

        $this->assignSupplier($request->user(), $data);
        $expense = DB::transaction(function () use ($request, $data) {
            $expense = Expense::create($data);
            $this->audit($request, 'expense.created', $expense, null, $expense->toArray());

            return $expense;
        });

        return response()->json(['data' => $this->payload($expense->load(['property:id,name,code', 'supplier:id,name,phone,email']))], 201);
    }

    public function update(Request $request, string $expense): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($expense);
        $before = $record->toArray();
        $data = $this->validated($request);
        $this->visiblePropertyQuery($request->user())->findOrFail($data['property_id']);
        $this->assignSupplier($request->user(), $data);

        DB::transaction(function () use ($request, $record, $before, $data) {
            $record->update($data);
            $this->audit($request, 'expense.updated', $record, $before, $record->fresh()->toArray());
        });

        return response()->json(['data' => $this->payload($record->fresh()->load(['property:id,name,code', 'supplier:id,name,phone,email']))]);
    }

    public function destroy(Request $request, string $expense): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($expense);
        $before = $record->toArray();

        DB::transaction(function () use ($request, $record, $before) {
            $record->delete();
            $this->audit($request, 'expense.deleted', $record, $before, null);
        });

        return response()->json(null, 204);
    }

    private function visibleQuery(User $user): Builder
    {
        return Expense::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    private function visiblePropertyQuery(User $user): Builder
    {
        return Property::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->where('owner_id', $user->id));
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar gastos.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'property_id' => ['required', 'uuid'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:220'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'tax_minor' => ['nullable', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'incurred_at' => ['required', 'date'],
            'vendor' => ['nullable', 'string', 'max:160'],
            'supplier_id' => ['nullable', 'uuid'],
            'document_key' => ['nullable', 'string', 'max:2000'],
            'deductible' => ['nullable', 'boolean'],
        ]);
    }

    private function payload(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'category' => $expense->category,
            'description' => $expense->description,
            'amount_minor' => $expense->amount_minor,
            'tax_minor' => $expense->tax_minor,
            'currency' => $expense->currency,
            'incurred_at' => $expense->incurred_at,
            'vendor' => $expense->vendor,
            'document_key' => $expense->document_key,
            'deductible' => $expense->deductible,
            'ticket_id' => $expense->ticket_id,
            'supplier' => $expense->supplier ? [
                'id' => $expense->supplier->id,
                'name' => $expense->supplier->name,
                'phone' => $expense->supplier->phone,
                'email' => $expense->supplier->email,
            ] : null,
            'property' => $expense->property,
            'created_at' => $expense->created_at,
            'updated_at' => $expense->updated_at,
        ];
    }

    private function assignSupplier(User $user, array &$data): void
    {
        if (empty($data['supplier_id'])) return;
        $supplier = Supplier::query()->where('organization_id', $user->organization_id)->findOrFail($data['supplier_id']);
        $data['vendor'] = $supplier->name;
    }

    private function mapPaginator(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'data' => collect($paginator->items())->map(fn (Expense $expense) => $this->payload($expense))->values(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function audit(Request $request, string $action, Expense $expense, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'expense',
            'entity_id' => $expense->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
