<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Lease;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;

class LeaseTerminationService
{
    public function __construct(
        private readonly LeaseInvoiceGenerator $generator,
        private readonly InvoiceLedger $ledger,
        private readonly DepositService $deposits,
    ) {}

    /**
     * Fija el último día del contrato, ajusta los recibos a los días reales y
     * devuelve la liquidación. Con fecha futura, el cierre lo completa el proceso
     * diario. Debe ejecutarse en una transacción con el contrato bloqueado.
     */
    public function terminate(Lease $lease, Carbon $lastDay, ?string $reason): array
    {
        if ($lease->status !== 'active') {
            throw new HttpException(422, 'Solo se pueden finalizar contratos activos o vencidos.');
        }
        $limit = $lease->original_end_date ?? $lease->end_date;
        if ($lastDay->lt($lease->start_date) || $lastDay->gt($limit)) {
            throw new HttpException(422, 'El último día debe estar entre el '.$lease->start_date->format('d/m/Y').' y el '.$limit->format('d/m/Y').'.');
        }

        $previousEnd = $lease->end_date->copy();
        $today = $lease->organization->localToday();
        $lease->update([
            'original_end_date' => $limit,
            'end_date' => $lastDay,
            'terminated_on' => $lastDay,
            'termination_reason' => $reason,
        ]);
        $this->adjustInvoices($lease, $previousEnd->min($lastDay)->copy()->startOfMonth());
        $this->generator->generateThrough($lease, $today->copy()->min($lastDay));
        if ($lastDay->lte($today)) {
            $this->close($lease);
        }

        return $this->settlement($lease);
    }

    public function close(Lease $lease): void
    {
        $lease->update(['status' => 'terminated']);
        $property = $lease->property;
        $occupied = Lease::query()->where('property_id', $property->id)->where('status', 'active')->exists();
        if (! $occupied && $property->status === 'rented') {
            $property->update(['status' => 'available']);
        }
    }

    public function settlement(Lease $lease): array
    {
        $invoices = $lease->invoices()->get();
        $credit = $invoices->sum(fn (Invoice $invoice) => max(0, $this->ledger->paidMinor($invoice) - (int) $invoice->total_minor));

        return [
            'last_day' => $lease->end_date->toDateString(),
            'status' => $lease->status,
            'currency' => $lease->currency,
            'pending_minor' => (int) $invoices->whereIn('status', ['pending', 'overdue'])->sum('balance_minor'),
            'credit_minor' => (int) $credit,
            'deposit_held_minor' => $this->deposits->summary($lease)['held_minor'],
            'cancelled_invoices' => $invoices->where('status', 'cancelled')->count(),
        ];
    }

    /** Recalcula la renta de los recibos afectados; los que quedan a cero se cancelan. */
    private function adjustInvoices(Lease $lease, Carbon $fromPeriod): void
    {
        $invoices = $lease->invoices()->whereDate('period', '>=', $fromPeriod)->lockForUpdate()->get();
        foreach ($invoices as $invoice) {
            $rent = $invoice->lines()->where('type', 'rent')->first();
            if (! $rent) {
                continue;
            }
            $billing = $this->generator->rentForPeriod($lease, $invoice->period);
            $this->ledger->replaceRent($invoice, $rent, $billing['amount'], $billing['description']);
            $invoice->update(['fiscal_snapshot' => [...($invoice->fiscal_snapshot ?? []), 'billed_days' => $billing['days']]]);
            if ($billing['amount'] === 0) {
                // Sin renta que cobrar tampoco procede el recargo por haberla pagado tarde.
                $invoice->lines()->where('type', 'late_fee')->get()->each(fn ($line) => $this->ledger->removeLine($invoice, $line));
            }
            if ($invoice->total_minor === 0 && $this->ledger->paidMinor($invoice) === 0) {
                $invoice->update(['status' => 'cancelled']);
            }
        }
    }
}
