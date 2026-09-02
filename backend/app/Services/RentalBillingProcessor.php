<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Lease;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RentalBillingProcessor
{
    public function __construct(
        private readonly LeaseInvoiceGenerator $invoiceGenerator,
        private readonly RentReminderPlanner $reminderPlanner,
        private readonly LeaseExpiryReminderPlanner $leaseExpiryReminderPlanner,
    ) {}

    /**
     * Generates missing monthly rent invoices and moves unpaid, due invoices to overdue.
     * The process can be safely executed more than once for the same day.
     *
     * @return array{leases: int, generated: int, overdue: int, reminders: int, lease_expiries: int}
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

        $overdue = $this->markOverdue($runDate);
        $reminders = $this->reminderPlanner->queueDueReminders($runDate);
        $leaseExpiries = $this->leaseExpiryReminderPlanner->queueExpiryReminders($runDate);

        return ['leases' => $leaseIds->count(), 'generated' => $generated, 'overdue' => $overdue, 'reminders' => $reminders, 'lease_expiries' => $leaseExpiries];
    }

    private function markOverdue(Carbon $runDate): int
    {
        $query = Invoice::query()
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
