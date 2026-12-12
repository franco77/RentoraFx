<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Único punto que modifica los importes de un recibo. El saldo siempre se
 * calcula como total menos pagos confirmados, nunca por diferencia.
 * Los métodos deben ejecutarse dentro de una transacción con el recibo bloqueado.
 */
class InvoiceLedger
{
    public const CHARGE_TYPES = ['utilities', 'community', 'repair', 'other'];

    public function addLine(Invoice $invoice, string $type, string $description, int $amountMinor, float $taxRate = 0): InvoiceLine
    {
        $tax = (int) round($amountMinor * $taxRate / 100);
        $line = InvoiceLine::create([
            'invoice_id' => $invoice->id,
            'type' => $type,
            'description' => $description,
            'quantity' => 1,
            'unit_amount_minor' => $amountMinor,
            'tax_rate' => $taxRate,
            'total_minor' => $amountMinor + $tax,
        ]);
        $this->applyLine($invoice, $line, 1);

        return $line;
    }

    public function removeLine(Invoice $invoice, InvoiceLine $line): void
    {
        $this->applyLine($invoice, $line, -1);
        $line->delete();
    }

    /** Cambia el importe de la renta conservando su impuesto y el resto de cargos. */
    public function replaceRent(Invoice $invoice, InvoiceLine $rent, int $amountMinor, string $description): void
    {
        $this->applyLine($invoice, $rent, -1);
        $rent->update([
            'description' => $description,
            'unit_amount_minor' => $amountMinor,
            'total_minor' => $amountMinor + (int) round($amountMinor * (float) $rent->tax_rate / 100),
        ]);
        $this->applyLine($invoice, $rent, 1);
    }

    public function paidMinor(Invoice $invoice): int
    {
        return (int) DB::table('payments')->where('invoice_id', $invoice->id)->where('status', 'succeeded')->sum('amount_minor');
    }

    public function refreshBalance(Invoice $invoice): void
    {
        $balance = max(0, (int) $invoice->total_minor - $this->paidMinor($invoice));
        $invoice->update([
            'balance_minor' => $balance,
            'status' => $balance === 0 ? 'paid' : ($this->isPastDue($invoice) ? 'overdue' : 'pending'),
        ]);
    }

    private function applyLine(Invoice $invoice, InvoiceLine $line, int $sign): void
    {
        $isLateFee = $line->type === 'late_fee';
        $base = (int) $line->unit_amount_minor;
        $tax = (int) $line->total_minor - $base;
        $invoice->fill([
            'subtotal_minor' => $invoice->subtotal_minor + ($isLateFee ? 0 : $sign * $base),
            'tax_minor' => $invoice->tax_minor + ($isLateFee ? 0 : $sign * $tax),
            'late_fee_minor' => $invoice->late_fee_minor + ($isLateFee ? $sign * $base : 0),
            'total_minor' => $invoice->total_minor + $sign * (int) $line->total_minor,
        ]);
        $this->refreshBalance($invoice);
    }

    private function isPastDue(Invoice $invoice): bool
    {
        $today = now($invoice->organization?->timezone ?: config('app.timezone'))->toDateString();

        return Carbon::parse($invoice->due_at)->toDateString() < $today;
    }
}
