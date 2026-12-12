<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Services\ElectronicInvoicing\DocumentIssuer;
use App\Services\ElectronicInvoicing\InvoicingSettings;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RentalBillingProcessor
{
    public function __construct(
        private readonly LeaseInvoiceGenerator $invoiceGenerator,
        private readonly InvoiceLedger $ledger,
        private readonly RentReminderPlanner $reminderPlanner,
        private readonly LeaseExpiryReminderPlanner $leaseExpiryReminderPlanner,
        private readonly LeaseTerminationService $terminations,
        private readonly DocumentIssuer $documents,
        private readonly InvoicingSettings $electronicInvoicing,
    ) {}

    /**
     * Generates missing monthly rent invoices and moves unpaid, due invoices to overdue.
     * The process can be safely executed more than once for the same day.
     *
     * @return array{leases: int, generated: int, overdue: int, late_fees: int, closed: int, electronic_documents: int, reminders: int, lease_expiries: int}
     */
    public function process(Carbon|string|null $date = null): array
    {
        $runDate = Carbon::parse($date ?? now())->startOfDay();
        $leaseIds = Lease::query()
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $runDate)
            ->whereDate('end_date', '>=', $runDate->copy()->startOfMonth())
            ->pluck('id');

        $generated = 0;
        foreach ($leaseIds as $leaseId) {
            $created = DB::transaction(function () use ($leaseId, $runDate) {
                $lease = Lease::query()->lockForUpdate()->find($leaseId);
                if (! $lease || $lease->status !== 'active') {
                    return 0;
                }

                $count = $this->invoiceGenerator->generateThrough($lease, $runDate);
                if ($count > 0) {
                    $this->audit($lease, 'billing.rents_generated', ['generated' => $count, 'through' => $runDate->toDateString()]);
                }

                return $count;
            });
            $generated += $created;
        }

        $overdue = 0;
        $lateFees = 0;
        $closed = 0;
        $electronic = 0;
        foreach (Organization::query()->get(['id', 'timezone']) as $organization) {
            // Un recibo vence según el día de la organización, no el del servidor.
            $localDate = $date === null ? Carbon::parse(now($organization->timezone)->toDateString()) : $runDate;
            $this->syncRents($organization->id);
            $closed += $this->closeTerminated($organization->id, $localDate);
            $overdue += $this->markOverdue($organization->id, $localDate);
            $lateFees += $this->applyLateFees($organization->id, $localDate);
            if ($this->electronicInvoicing->get($organization->id)['auto_issue']) {
                $electronic += count($this->documents->issuePending($organization)['issued']);
            }
        }
        $reminders = $this->reminderPlanner->queueDueReminders($runDate);
        $leaseExpiries = $this->leaseExpiryReminderPlanner->queueExpiryReminders($runDate);

        return ['leases' => $leaseIds->count(), 'generated' => $generated, 'overdue' => $overdue, 'late_fees' => $lateFees, 'closed' => $closed, 'electronic_documents' => $electronic, 'reminders' => $reminders, 'lease_expiries' => $leaseExpiries];
    }

    /** Pasa a vigentes las actualizaciones de renta cuya fecha ya llegó. */
    private function syncRents(string $organizationId): void
    {
        Lease::query()->where('organization_id', $organizationId)->where('status', 'active')->whereHas('rentAdjustments')
            ->get()->each(fn (Lease $lease) => $lease->syncCurrentRent());
    }

    /**
     * Cierra los contratos con una finalización registrada cuyo último día ya pasó.
     * Los que solo llegaron a su vencimiento siguen abiertos: suelen renovarse.
     */
    private function closeTerminated(string $organizationId, Carbon $runDate): int
    {
        $ids = Lease::query()->where('organization_id', $organizationId)->where('status', 'active')
            ->whereNotNull('terminated_on')->whereDate('terminated_on', '<', $runDate)->pluck('id');

        return $ids->sum(fn (string $id) => DB::transaction(function () use ($id, $runDate) {
            $lease = Lease::query()->lockForUpdate()->find($id);
            if ($lease?->status !== 'active' || ! $lease->terminated_on?->lt($runDate)) {
                return 0;
            }
            $this->invoiceGenerator->generateThrough($lease, $lease->terminated_on);
            $this->terminations->close($lease);
            $this->audit($lease, 'lease.closed', ['last_day' => $lease->terminated_on->toDateString()]);

            return 1;
        }));
    }

    private function markOverdue(string $organizationId, Carbon $runDate): int
    {
        $query = Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->where('balance_minor', '>', 0)
            ->whereDate('due_at', '<', $runDate);

        $byOrganization = (clone $query)
            ->select('organization_id', DB::raw('count(*) as invoices'))
            ->groupBy('organization_id')
            ->get();
        if ($byOrganization->isEmpty()) {
            return 0;
        }

        $count = $query->update(['status' => 'overdue', 'updated_at' => now()]);
        foreach ($byOrganization as $group) {
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $group->organization_id,
                'actor_id' => null,
                'action' => 'billing.invoices_overdue',
                'entity_type' => 'invoice',
                'entity_id' => null,
                'before_data' => null,
                'after_data' => json_encode(['count' => (int) $group->invoices, 'as_of' => $runDate->toDateString()]),
                'correlation_id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);
        }

        return $count;
    }

    /**
     * Aplica el recargo pactado una sola vez por recibo, al pasar su vencimiento.
     * Los recibos emitidos ya vencidos (altas con fecha pasada) no llevan recargo.
     */
    private function applyLateFees(string $organizationId, Carbon $runDate): int
    {
        $ids = Invoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['pending', 'overdue'])
            ->whereNull('late_fee_checked_at')
            ->whereDate('due_at', '<', $runDate)
            ->pluck('id');

        return $ids->sum(fn (string $id) => DB::transaction(function () use ($id) {
            $invoice = Invoice::query()->with('lease')->lockForUpdate()->find($id);
            if (! $invoice || $invoice->late_fee_checked_at || $invoice->balance_minor < 1) {
                return 0;
            }
            $invoice->update(['late_fee_checked_at' => now()]);
            $lease = $invoice->lease;
            $value = (float) $lease->late_fee_value;
            $fee = match ($lease->late_fee_type) {
                'fixed' => Money::round($value * 100, $invoice->currency),
                'percentage' => Money::round($invoice->balance_minor * $value / 100, $invoice->currency),
                default => 0,
            };
            if ($fee < 1 || $invoice->created_at->toDateString() > $invoice->due_at->toDateString()) {
                return 0;
            }
            $this->ledger->addLine($invoice, 'late_fee', 'Recargo por mora', $fee);
            $this->audit($lease, 'billing.late_fee_applied', ['invoice' => $invoice->code, 'late_fee_minor' => $fee]);

            return 1;
        }));
    }

    private function audit(Lease $lease, string $action, array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $lease->organization_id,
            'actor_id' => null,
            'action' => $action,
            'entity_type' => 'lease',
            'entity_id' => $lease->id,
            'before_data' => null,
            'after_data' => json_encode($after),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
