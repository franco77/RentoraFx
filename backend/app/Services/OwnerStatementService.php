<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\OwnerPayout;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Records;
use Illuminate\Support\Collection;

class OwnerStatementService
{
    /**
     * Liquidación mensual por criterio de caja: cobros recibidos, menos comisión
     * y gastos. Un pago anulado en un mes posterior al del cobro se descuenta en
     * el mes de la anulación, para no alterar liquidaciones ya entregadas.
     * Los depósitos no se incluyen porque no son ingresos.
     *
     * El saldo se arrastra desde el primer mes en que se registró un pago al
     * propietario: lo anterior se considera liquidado fuera de Rentora.
     */
    public function build(User $owner, CarbonImmutable $month): array
    {
        $organization = $owner->organization;
        $start = CarbonImmutable::parse($month->format('Y-m-01'), $organization->timezone)->startOfMonth();
        $payouts = OwnerPayout::query()->where('owner_id', $owner->id)->whereDate('month', '<=', $start->toDateString())
            ->orderBy('paid_at')->orderBy('created_at')->get();
        $valid = $payouts->whereNull('voided_at');
        $first = $valid->min(fn (OwnerPayout $payout) => $payout->month->toDateString());
        $from = $first && $first < $start->toDateString() ? CarbonImmutable::parse($first, $organization->timezone) : $start;

        // Incluye inmuebles archivados: lo cobrado ese mes sigue siendo del propietario.
        $owned = Property::withTrashed()->where('organization_id', $organization->id)->where('owner_id', $owner->id)->orderBy('code')->get()
            ->each(fn (Property $property) => $property->setRelation('organization', $organization));
        $payments = $this->payments($owned, $from, $start->addMonth());
        $expenses = Expense::query()
            ->whereIn('property_id', $owned->modelKeys())
            ->whereDate('incurred_at', '>=', $from->toDateString())
            ->whereDate('incurred_at', '<=', $start->endOfMonth()->toDateString())
            ->orderBy('incurred_at')->get();
        $rows = fn (CarbonImmutable $period) => $owned->toBase()->map(fn (Property $property) => $this->row($property, $period, $payments, $expenses));

        $previous = 0;
        for ($period = $from; $period->lt($start); $period = $period->addMonth()) {
            $previous += (int) $rows($period)->sum('net_minor');
        }
        $paidBy = fn (string $operator) => (int) $valid->filter(fn (OwnerPayout $payout) => $operator === '='
            ? $payout->month->toDateString() === $start->toDateString()
            : $payout->month->toDateString() < $start->toDateString())->sum('amount_minor');
        $previous -= $paidBy('<');

        $properties = $rows($start)->reject(fn (array $row) => $row['archived'] && $row['movements'] === [])->values();
        $totals = collect(['income_minor', 'fee_minor', 'expenses_minor', 'net_minor'])
            ->mapWithKeys(fn (string $key) => [$key => (int) $properties->sum($key)])->all();
        $pending = $previous + $totals['net_minor'] - $paidBy('=');

        // Un pago de un mes posterior incluye el saldo arrastrado de este: no se puede pagar otra vez.
        $settledLater = 0;
        $later = $first && $first <= $start->toDateString() && $pending > 0
            ? OwnerPayout::query()->where('owner_id', $owner->id)->whereNull('voided_at')->whereDate('month', '>', $start->toDateString())->max('month')
            : null;
        if ($later) {
            $settledLater = $pending - max(0, min($pending, $this->build($owner, CarbonImmutable::parse(substr((string) $later, 0, 10)))['settlement']['pending_minor']));
        }

        return [
            'month' => $start->format('Y-m'),
            'currency' => $organization->currency,
            'owner' => $owner->only(['id', 'name', 'email']),
            'properties' => $properties->all(),
            'totals' => $totals,
            'settlement' => [
                'previous_minor' => $previous,
                'paid_minor' => $paidBy('='),
                'settled_later_minor' => $settledLater,
                'pending_minor' => $pending - $settledLater,
            ],
            'payouts' => $payouts->filter(fn (OwnerPayout $payout) => $payout->month->toDateString() === $start->toDateString())->values()->all(),
        ];
    }

    /**
     * Fija la comisión de los cobros incluidos en liquidaciones ya pagadas, y la
     * libera en el resto. Cambiar la comisión del inmueble no altera lo liquidado.
     */
    public function freezeFees(User $owner): void
    {
        $timezone = $owner->organization->timezone;
        $last = OwnerPayout::query()->where('owner_id', $owner->id)->whereNull('voided_at')->max('month');
        $limit = $last ? CarbonImmutable::parse(substr((string) $last, 0, 10), $timezone)->addMonth()->utc() : null;

        foreach (Property::withTrashed()->where('owner_id', $owner->id)->get() as $property) {
            $payments = fn () => Payment::query()->whereHas('invoice.lease', fn (Builder $lease) => $lease->where('property_id', $property->id));
            if ($limit) {
                $payments()->whereNull('management_fee_percent')->where('paid_at', '<', $limit)->update(['management_fee_percent' => $property->management_fee_percent]);
            }
            $payments()->whereNotNull('management_fee_percent')->when($limit, fn (Builder $query) => $query->where('paid_at', '>=', $limit))->update(['management_fee_percent' => null]);
        }
    }

    private function payments(Records $owned, CarbonImmutable $from, CarbonImmutable $until): Records
    {
        $range = [$from->utc(), $until->utc()];

        return Payment::query()
            ->whereIn('status', ['succeeded', 'voided', 'refunded'])
            ->whereHas('invoice.lease', fn (Builder $lease) => $lease->whereIn('property_id', $owned->modelKeys()))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $paid) => $paid->where('paid_at', '>=', $range[0])->where('paid_at', '<', $range[1]))
                ->orWhere(fn (Builder $reversed) => $reversed->where('reversed_at', '>=', $range[0])->where('reversed_at', '<', $range[1])))
            ->with(['invoice:id,code,lease_id', 'invoice.lease:id,property_id,tenant_id', 'invoice.lease.tenant:id,name'])
            ->orderBy('paid_at')->get();
    }

    private function row(Property $property, CarbonImmutable $month, Records $payments, Records $expenses): array
    {
        $range = [$month->utc(), $month->addMonth()->utc()];
        $inMonth = fn ($date) => $date !== null && $date->gte($range[0]) && $date->lt($range[1]);
        $day = fn ($moment) => $moment->copy()->setTimezone($month->timezone)->toDateString();
        $movements = collect();
        $fees = collect();

        foreach ($payments->filter(fn (Payment $payment) => $payment->invoice->lease->property_id === $property->id) as $payment) {
            $detail = "{$payment->invoice->code}, {$payment->invoice->lease->tenant->name}";
            $paidNow = $inMonth($payment->paid_at);
            $reversedNow = $payment->status !== 'succeeded' && $inMonth($payment->reversed_at);
            if ($paidNow === $reversedNow) {
                continue;
            }
            $amount = ($paidNow ? 1 : -1) * (int) $payment->amount_minor;
            $movements->push(['type' => 'income', 'date' => $day($paidNow ? $payment->paid_at : $payment->reversed_at), 'description' => ($paidNow ? 'Cobro' : 'Pago anulado')." {$detail}", 'amount_minor' => $amount]);
            $fees->push(['percent' => (float) ($payment->management_fee_percent ?? $property->management_fee_percent), 'amount' => $amount]);
        }
        foreach ($expenses->where('property_id', $property->id) as $expense) {
            $date = $expense->incurred_at->toDateString();
            if (substr($date, 0, 7) === $month->format('Y-m')) {
                $movements->push(['type' => 'expense', 'date' => $date, 'description' => $expense->description, 'amount_minor' => -(int) $expense->amount_minor]);
            }
        }
        $income = (int) $movements->where('type', 'income')->sum('amount_minor');
        $expenseTotal = -(int) $movements->where('type', 'expense')->sum('amount_minor');
        $fee = Money::round($fees->groupBy(fn (array $row) => (string) $row['percent'])->sum(fn (Collection $group) => $group->sum('amount') * $group[0]['percent'] / 100), $property->organization->currency);
        $percents = $fees->pluck('percent')->unique();

        return [
            'id' => $property->id, 'code' => $property->code, 'name' => $property->name,
            // Nula cuando el mes reúne cobros con comisiones distintas.
            'fee_percent' => $percents->count() > 1 ? null : (float) ($percents->first() ?? $property->management_fee_percent),
            'income_minor' => $income, 'fee_minor' => $fee, 'expenses_minor' => $expenseTotal,
            'net_minor' => $income - $fee - $expenseTotal,
            'movements' => $movements->sortBy('date')->values()->all(),
            'archived' => $property->trashed(),
        ];
    }
}
