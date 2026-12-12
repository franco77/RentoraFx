<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\Taxes;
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

    /** @param list<array{name: string, rate: float, kind: string}> $taxes */
    public function addLine(Invoice $invoice, string $type, string $description, int $amountMinor, array $taxes = [], ?array $metadata = null): InvoiceLine
    {
        $line = InvoiceLine::create([
            'invoice_id' => $invoice->id,
            'type' => $type,
            'description' => $description,
            'quantity' => 1,
            'metadata' => $metadata,
            ...Taxes::line($amountMinor, $taxes, $invoice->currency),
        ]);
        $this->applyLine($invoice, $line, 1);

        return $line;
    }

    /** Descuenta del recibo lo que rectifica una nota de crédito. Los importes llegan en positivo. */
    public function addCredit(Invoice $invoice, string $documentId, array $credited, ?array $metadata = null): void
    {
        $line = InvoiceLine::create([
            'invoice_id' => $invoice->id,
            'electronic_document_id' => $documentId,
            'type' => 'credit',
            'description' => mb_substr("Nota de crédito: {$credited['description']}", 0, 220),
            'quantity' => 1,
            'unit_amount_minor' => -$credited['base_minor'],
            'taxes' => array_map(fn (array $tax) => [...$tax, 'amount_minor' => -$tax['amount_minor']], $credited['taxes']),
            'tax_rate' => collect($credited['taxes'])->where('kind', 'added')->sum('rate'),
            'total_minor' => -$credited['total_minor'],
            'metadata' => $metadata,
        ]);
        $this->applyLine($invoice, $line, 1);
    }

    /** Sin nada que cobrar no procede el recargo por mora, y un recibo a cero sin pagos queda anulado. */
    public function closeIfEmpty(Invoice $invoice): void
    {
        if ((int) $invoice->subtotal_minor === 0) {
            $invoice->lines()->where('type', 'late_fee')->get()->each(fn (InvoiceLine $line) => $this->removeLine($invoice, $line));
        }
        if ((int) $invoice->total_minor === 0 && $this->paidMinor($invoice) === 0) {
            $invoice->update(['status' => 'cancelled']);
        }
    }

    public function removeLine(Invoice $invoice, InvoiceLine $line): void
    {
        $this->applyLine($invoice, $line, -1);
        $line->delete();
    }

    /** Cambia el importe de la renta con los impuestos que tenía al emitirse. */
    public function replaceRent(Invoice $invoice, InvoiceLine $rent, int $amountMinor, string $description): void
    {
        $this->applyLine($invoice, $rent, -1);
        $taxes = $rent->taxes ?? Taxes::fromRate((float) $rent->tax_rate, Taxes::defaultName($invoice->organization_id));
        $rent->update(['description' => $description, ...Taxes::line($amountMinor, $taxes, $invoice->currency)]);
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
        $withheld = Taxes::sum($line->taxes ?? [], 'withheld');
        $tax = (int) $line->total_minor - $base + $withheld;
        $invoice->fill([
            'subtotal_minor' => $invoice->subtotal_minor + ($isLateFee ? 0 : $sign * $base),
            'tax_minor' => $invoice->tax_minor + ($isLateFee ? 0 : $sign * $tax),
            'withheld_minor' => $invoice->withheld_minor + $sign * $withheld,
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
