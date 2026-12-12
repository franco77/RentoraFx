<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\TaxProfile;
use App\Support\Money;
use App\Support\Taxes;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class LeaseInvoiceGenerator
{
    public function __construct(
        private readonly InvoiceNumbering $numbering,
        private readonly FiscalIdentity $identity,
    ) {}

    /**
     * Creates one rent invoice per lease month up to the requested date.
     * Existing periods are preserved, so the operation is safe to repeat.
     */
    public function generateThrough(Lease $lease, Carbon|string|null $through = null): int
    {
        $end = Carbon::parse($through ?? now())->endOfDay();
        $leaseEnd = Carbon::parse($lease->end_date)->endOfDay();
        if ($end->gt($leaseEnd)) {
            $end = $leaseEnd;
        }

        $period = Carbon::parse($lease->start_date)->startOfMonth();
        if ($lease->billing_starts_on) {
            $period = $period->max(Carbon::parse($lease->billing_starts_on)->startOfMonth());
        }
        $lastPeriod = $end->copy()->startOfMonth();
        $created = 0;

        while ($period->lte($lastPeriod)) {
            if (! DB::table('invoices')
                ->where('lease_id', $lease->id)
                ->whereDate('period', $period->toDateString())
                ->exists()) {
                $issuedAt = $period->copy();
                if ($issuedAt->lt(Carbon::parse($lease->start_date)->startOfDay())) {
                    $issuedAt = Carbon::parse($lease->start_date)->startOfDay();
                }

                $dueAt = $period->copy()->day(min($lease->billing_day, $period->daysInMonth));
                if ($dueAt->lt($issuedAt)) {
                    $dueAt = $issuedAt->copy();
                }

                DB::transaction(fn () => $this->createInvoice($lease, $period, $issuedAt, $dueAt));
                $created++;
            }

            $period->addMonthNoOverflow()->startOfMonth();
        }

        return $created;
    }

    private function createInvoice(Lease $lease, Carbon $period, Carbon $issuedAt, Carbon $dueAt): void
    {
        $billing = $this->rentForPeriod($lease, $period);
        $line = Taxes::line($billing['amount'], Taxes::forLease($lease), $lease->currency);
        $invoice = Invoice::create([
            'organization_id' => $lease->organization_id,
            'lease_id' => $lease->id,
            'code' => $this->numbering->next($lease, $issuedAt),
            'period' => $period->toDateString(),
            'issued_at' => $issuedAt->toDateString(),
            'due_at' => $dueAt->toDateString(),
            'subtotal_minor' => $billing['amount'],
            'tax_minor' => Taxes::sum($line['taxes'], 'added'),
            'withheld_minor' => Taxes::sum($line['taxes'], 'withheld'),
            'late_fee_minor' => 0,
            'total_minor' => $line['total_minor'],
            'balance_minor' => $line['total_minor'],
            'currency' => $lease->currency,
            'status' => $dueAt->lt(today()) ? 'overdue' : 'pending',
            'parties' => $this->identity->parties($lease),
            'fiscal_snapshot' => [
                'tax_rate' => $line['tax_rate'],
                'legal_note' => $lease->taxProfile?->legal_note,
                'document' => $this->identity->documentTexts($lease->organization_id),
                'billed_days' => $billing['days'],
                'days_in_month' => $period->daysInMonth,
            ],
        ]);
        $invoice->lines()->create(['type' => 'rent', 'description' => $billing['description'], 'quantity' => 1, 'metadata' => self::exemption($lease->taxProfile), ...$line]);
    }

    public static function exemption(?TaxProfile $profile): ?array
    {
        $exemption = $profile?->exemption();

        return $exemption ? ['exemption' => $exemption] : null;
    }

    /**
     * Renta de un mes. El primero y el último se cobran solo por los días de contrato.
     *
     * @return array{amount: int, days: int, description: string}
     */
    public function rentForPeriod(Lease $lease, CarbonInterface $period): array
    {
        $first = Carbon::parse($period->format('Y-m-01'));
        $from = $first->copy()->max(Carbon::parse($lease->start_date)->startOfDay());
        $to = $first->copy()->endOfMonth()->startOfDay()->min(Carbon::parse($lease->end_date)->startOfDay());
        $days = $to->lt($from) ? 0 : (int) $from->diffInDays($to) + 1;
        $prorated = $days < $first->daysInMonth;

        return [
            'amount' => Money::round($lease->rentFor($first) * $days / $first->daysInMonth, $lease->currency),
            'days' => $days,
            'description' => "Renta mensual · {$first->translatedFormat('F Y')}".($prorated ? " ({$days} de {$first->daysInMonth} días)" : ''),
        ];
    }
}
