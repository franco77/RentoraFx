<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class OwnerStatementService
{
    /**
     * Liquidación mensual por criterio de caja: cobros recibidos, menos comisión
     * y gastos. Un pago anulado en un mes posterior al del cobro se descuenta en
     * el mes de la anulación, para no alterar liquidaciones ya entregadas.
     * Los depósitos no se incluyen porque no son ingresos.
     */
    public function build(User $owner, CarbonImmutable $month): array
    {
        $organization = $owner->organization;
        $start = CarbonImmutable::parse($month->format('Y-m-01'), $organization->timezone)->startOfMonth();
        $range = [$start->utc(), $start->addMonth()->utc()];
        $inRange = fn ($date) => $date !== null && $date->gte($range[0]) && $date->lt($range[1]);

        // Incluye inmuebles archivados: lo cobrado ese mes sigue siendo del propietario.
        $owned = Property::withTrashed()->where('organization_id', $organization->id)->where('owner_id', $owner->id)->orderBy('code')->get();
        $payments = Payment::query()
            ->whereIn('status', ['succeeded', 'voided', 'refunded'])
            ->whereHas('invoice.lease', fn (Builder $lease) => $lease->whereIn('property_id', $owned->modelKeys()))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $paid) => $paid->where('paid_at', '>=', $range[0])->where('paid_at', '<', $range[1]))
                ->orWhere(fn (Builder $reversed) => $reversed->where('reversed_at', '>=', $range[0])->where('reversed_at', '<', $range[1])))
            ->with(['invoice:id,code,lease_id', 'invoice.lease:id,property_id,tenant_id', 'invoice.lease.tenant:id,name'])
            ->orderBy('paid_at')->get();
        $expenses = Expense::query()
            ->whereIn('property_id', $owned->modelKeys())
            ->whereDate('incurred_at', '>=', $start->toDateString())
            ->whereDate('incurred_at', '<=', $start->endOfMonth()->toDateString())
            ->orderBy('incurred_at')->get();

        $day = fn ($moment) => $moment->copy()->setTimezone($organization->timezone)->toDateString();
        $properties = $owned
            ->map(function (Property $property) use ($organization, $payments, $expenses, $inRange, $day) {
                $movements = collect();
                foreach ($payments->filter(fn (Payment $payment) => $payment->invoice->lease->property_id === $property->id) as $payment) {
                    $detail = "{$payment->invoice->code}, {$payment->invoice->lease->tenant->name}";
                    $paidNow = $inRange($payment->paid_at);
                    $reversedNow = $payment->status !== 'succeeded' && $inRange($payment->reversed_at);
                    if ($paidNow && ! $reversedNow) {
                        $movements->push(['type' => 'income', 'date' => $day($payment->paid_at), 'description' => "Cobro {$detail}", 'amount_minor' => (int) $payment->amount_minor]);
                    } elseif ($reversedNow && ! $paidNow) {
                        $movements->push(['type' => 'income', 'date' => $day($payment->reversed_at), 'description' => "Pago anulado {$detail}", 'amount_minor' => -(int) $payment->amount_minor]);
                    }
                }
                foreach ($expenses->where('property_id', $property->id) as $expense) {
                    $movements->push(['type' => 'expense', 'date' => $expense->incurred_at->toDateString(), 'description' => $expense->description, 'amount_minor' => -(int) $expense->amount_minor]);
                }
                $income = (int) $movements->where('type', 'income')->sum('amount_minor');
                $expenseTotal = -(int) $movements->where('type', 'expense')->sum('amount_minor');
                $fee = Money::round($income * (float) $property->management_fee_percent / 100, $organization->currency);

                return [
                    'id' => $property->id, 'code' => $property->code, 'name' => $property->name,
                    'fee_percent' => (float) $property->management_fee_percent,
                    'income_minor' => $income, 'fee_minor' => $fee, 'expenses_minor' => $expenseTotal,
                    'net_minor' => $income - $fee - $expenseTotal,
                    'movements' => $movements->sortBy('date')->values()->all(),
                    'archived' => $property->trashed(),
                ];
            })
            ->toBase()
            ->reject(fn (array $row) => $row['archived'] && $row['movements'] === []);

        return [
            'month' => $start->format('Y-m'),
            'currency' => $organization->currency,
            'owner' => $owner->only(['id', 'name', 'email']),
            'properties' => $properties->values()->all(),
            'totals' => collect(['income_minor', 'fee_minor', 'expenses_minor', 'net_minor'])
                ->mapWithKeys(fn (string $key) => [$key => (int) $properties->sum($key)])->all(),
        ];
    }
}
