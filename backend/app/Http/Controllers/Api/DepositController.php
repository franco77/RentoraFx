<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DepositMovement;
use App\Models\Lease;
use App\Models\User;
use App\Services\DepositService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DepositController extends Controller
{
    public function __construct(private readonly DepositService $deposits) {}

    public function index(Request $request, string $lease): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->visibleQuery($request->user())->findOrFail($lease))]);
    }

    public function store(Request $request, string $lease): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $request->validate([
            'type' => ['required', Rule::in(['received', 'deduction', 'returned'])],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'occurred_at' => ['required', 'date', 'before_or_equal:tomorrow'],
            'method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'card', 'direct_debit', 'other'])],
            'notes' => ['nullable', 'required_if:type,deduction', 'string', 'max:1000'],
        ]);
        $record = DB::transaction(function () use ($request, $lease, $data) {
            $record = $this->visibleQuery($request->user())->lockForUpdate()->findOrFail($lease);
            $movement = $this->deposits->record($record, $request->user(), $data);
            $this->audit($request, "deposit.{$data['type']}", $movement);

            return $record;
        });

        return response()->json(['data' => $this->payload($record)], 201);
    }

    public function destroy(Request $request, string $lease, string $movement): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = DB::transaction(function () use ($request, $lease, $movement) {
            $record = $this->visibleQuery($request->user())->lockForUpdate()->findOrFail($lease);
            $entry = $record->depositMovements()->findOrFail($movement);
            $this->deposits->void($record, $entry, $request->user());
            $this->audit($request, 'deposit.voided', $entry);

            return $record;
        });

        return response()->json(['data' => $this->payload($record)]);
    }

    private function payload(Lease $lease): array
    {
        return [
            'lease_id' => $lease->id,
            'currency' => $lease->currency,
            ...$this->deposits->summary($lease),
            'movements' => $lease->depositMovements()->orderBy('occurred_at')->orderBy('created_at')->get()
                ->map(fn (DepositMovement $movement) => $movement->only([
                    'id', 'type', 'amount_minor', 'currency', 'occurred_at', 'method', 'notes', 'voided_at',
                ])),
        ];
    }

    private function visibleQuery(User $user): Builder
    {
        return Lease::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->where('tenant_id', $user->id));
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar depósitos.');
    }

    private function audit(Request $request, string $action, DepositMovement $movement): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'deposit_movement',
            'entity_id' => $movement->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'after_data' => json_encode($movement->only(['lease_id', 'type', 'amount_minor', 'currency'])),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
