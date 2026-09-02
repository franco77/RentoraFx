<?php

namespace App\Services;

use App\Models\Lease;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeaseInvoiceGenerator
{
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

                $subtotal = (int) $lease->monthly_rent_minor;
                $tax = (int) round($subtotal * ((float) $lease->tax_rate / 100));
                $total = $subtotal + $tax;
                $status = $dueAt->lt(today()) ? 'overdue' : 'pending';
                $invoiceId = (string) Str::uuid();

                DB::table('invoices')->insert([
                    'id' => $invoiceId,
                    'organization_id' => $lease->organization_id,
                    'lease_id' => $lease->id,
                    'code' => sprintf('REC-%s-%s', $period->format('Ym'), Str::upper(Str::random(7))),
                    'period' => $period->toDateString(),
                    'issued_at' => $issuedAt->toDateString(),
                    'due_at' => $dueAt->toDateString(),
                    'subtotal_minor' => $subtotal,
                    'tax_minor' => $tax,
                    'late_fee_minor' => 0,
                    'total_minor' => $total,
                    'balance_minor' => $total,
                    'currency' => $lease->currency,
                    'status' => $status,
                    'fiscal_snapshot' => json_encode(['tax_rate' => $lease->tax_rate]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('invoice_lines')->insert([
                    'id' => (string) Str::uuid(),
                    'invoice_id' => $invoiceId,
                    'type' => 'rent',
                    'description' => "Renta mensual · {$period->translatedFormat('F Y')}",
                    'quantity' => 1,
                    'unit_amount_minor' => $subtotal,
                    'tax_rate' => $lease->tax_rate,
                    'total_minor' => $total,
                ]);
                $created++;
            }

            $period->addMonthNoOverflow()->startOfMonth();
        }

        return $created;
    }
}
