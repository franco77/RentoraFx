<?php

namespace App\Services;

use App\Models\ElectronicDocument;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Support\Taxes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Impuestos de un periodo. Los conceptos con factura electrónica cuentan en la
 * fecha de ese documento, y sus notas de crédito restan en la suya. El resto
 * cuenta por la fecha de emisión del recibo, sin los anulados.
 */
class TaxReportService
{
    public function __construct(private readonly FiscalIdentity $identity) {}

    public function summary(User $viewer, string $from, string $to, ?string $ownerId): array
    {
        $empty = ['documents' => 0, 'base_minor' => 0, 'added_minor' => 0, 'withheld_minor' => 0, 'deductible_minor' => 0];
        $rows = [];
        $totals = [];
        foreach ($this->entries($viewer, $from, $to, $ownerId) as $entry) {
            if ($entry['only_late_fee']) {
                continue;
            }
            $currency = $entry['currency'];
            $totals[$currency] ??= ['currency' => $currency, ...$empty];
            $totals[$currency]['documents']++;
            foreach (['base_minor', 'added_minor', 'withheld_minor'] as $amount) {
                $totals[$currency][$amount] += $entry[$amount];
            }
            foreach ($entry['lines'] as $line) {
                foreach ($line['taxes'] ?: [['name' => 'Sin impuestos', 'rate' => 0, 'kind' => 'none', 'amount_minor' => 0]] as $tax) {
                    $key = implode('|', [$currency, $tax['kind'], $tax['name'], (float) $tax['rate']]);
                    $rows[$key] ??= ['currency' => $currency, 'kind' => $tax['kind'], 'name' => $tax['name'], 'rate' => (float) $tax['rate'], 'base_minor' => 0, 'amount_minor' => 0];
                    $rows[$key]['base_minor'] += $entry['sign'] * $line['base_minor'];
                    $rows[$key]['amount_minor'] += $entry['sign'] * $tax['amount_minor'];
                }
            }
        }
        foreach ($this->expenses($viewer, $from, $to, $ownerId)->get() as $expense) {
            $totals[$expense->currency] ??= ['currency' => $expense->currency, ...$empty];
            $totals[$expense->currency]['deductible_minor'] += $expense->tax_minor;
        }
        ksort($rows);
        ksort($totals);

        return ['from' => $from, 'to' => $to, 'taxes' => array_values($rows), 'totals' => array_values($totals)];
    }

    /** Libro de documentos emitidos, una fila por recibo, factura o nota de crédito. */
    public function book(User $viewer, string $from, string $to, ?string $ownerId): Collection
    {
        return $this->entries($viewer, $from, $to, $ownerId, true)->sortBy([['issued_at', 'asc'], ['code', 'asc']])->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function entries(User $viewer, string $from, string $to, ?string $ownerId, bool $withParties = false): Collection
    {
        $defaultName = Taxes::defaultName($viewer->organization_id);
        $relations = $withParties
            ? ['lease.organization', 'lease.property' => fn ($query) => $query->withTrashed(), 'lease.property.owner', 'lease.tenant' => fn ($query) => $query->withTrashed(), 'lease.tenant.tenantProfile']
            : [];
        $receipts = $this->invoices($viewer, $from, $to, $ownerId)->with($relations)->get()
            ->filter(fn (Invoice $invoice) => $invoice->lines->isEmpty() || $invoice->lines->contains('electronic_document_id', null))
            ->map(fn (Invoice $invoice) => [...$this->receipt($invoice, $defaultName), ...($withParties ? $this->identity->forInvoice($invoice) : [])]);

        return $receipts->toBase()->merge($this->documents($viewer, $from, $to, $ownerId)->get()->map($this->document(...))->toBase());
    }

    private function receipt(Invoice $invoice, string $defaultName): array
    {
        $pending = $invoice->lines->whereNull('electronic_document_id');
        $lines = $pending->where('type', '!=', 'late_fee')->map(fn (InvoiceLine $line) => [
            'base_minor' => (int) $line->unit_amount_minor,
            'total_minor' => (int) $line->total_minor,
            // Los recibos anteriores a los perfiles solo guardaban un porcentaje.
            'taxes' => $line->taxes ?? array_map(
                fn (array $tax) => [...$tax, 'amount_minor' => $line->total_minor - $line->unit_amount_minor],
                Taxes::fromRate((float) $line->tax_rate, $defaultName),
            ),
        ])->values();
        $row = ['code' => $invoice->code, 'issued_at' => $invoice->issued_at->toDateString(), 'currency' => $invoice->currency, 'kind' => 'Recibo', 'rectifies' => null, 'sign' => 1, 'lines' => $lines->all()];
        if ($pending->count() === $invoice->lines->count()) {
            return [...$row, 'only_late_fee' => false, 'base_minor' => (int) $invoice->subtotal_minor, 'added_minor' => (int) $invoice->tax_minor, 'withheld_minor' => (int) $invoice->withheld_minor, 'late_fee_minor' => (int) $invoice->late_fee_minor, 'total_minor' => (int) $invoice->total_minor];
        }
        $taxes = $lines->flatMap(fn (array $line) => $line['taxes'])->all();

        return [
            ...$row,
            'only_late_fee' => $lines->isEmpty(),
            'base_minor' => (int) $lines->sum('base_minor'),
            'added_minor' => Taxes::sum($taxes, 'added'),
            'withheld_minor' => Taxes::sum($taxes, 'withheld'),
            'late_fee_minor' => (int) $invoice->late_fee_minor,
            'total_minor' => (int) $lines->sum('total_minor') + (int) $invoice->late_fee_minor,
        ];
    }

    private function document(ElectronicDocument $document): array
    {
        $payload = $document->payload;
        $sign = $document->type === 'credit_note' ? -1 : 1;

        return [
            'code' => $document->code,
            'issued_at' => $document->issued_at->toDateString(),
            'currency' => $document->currency,
            'kind' => $sign < 0 ? 'Nota de crédito' : 'Factura electrónica',
            'rectifies' => data_get($payload, 'references.code'),
            'sign' => $sign,
            'lines' => $payload['lines'],
            'only_late_fee' => false,
            'base_minor' => $sign * $document->subtotal_minor,
            'added_minor' => $sign * $document->tax_minor,
            'withheld_minor' => $sign * $document->withheld_minor,
            'late_fee_minor' => 0,
            'total_minor' => $sign * $document->total_minor,
            'issuer' => $payload['issuer'],
            'customer' => $payload['customer'],
        ];
    }

    /** Una factura rechazada que liberó sus conceptos no cuenta: lo hace su recibo. */
    private function documents(User $viewer, string $from, string $to, ?string $ownerId): Builder
    {
        return ElectronicDocument::query()
            ->where('organization_id', $viewer->organization_id)
            ->where(fn (Builder $query) => $query->where('status', '!=', 'rejected')->orWhere('type', 'credit_note')
                ->orWhereExists(fn ($lines) => $lines->from('invoice_lines')->whereColumn('invoice_lines.electronic_document_id', 'electronic_documents.id')))
            ->whereDate('issued_at', '>=', $from)->whereDate('issued_at', '<=', $to)
            ->when($ownerId, fn (Builder $query) => $query->whereHas('invoice.lease.property', fn (Builder $property) => $property->withTrashed()->where('owner_id', $ownerId)));
    }

    private function invoices(User $viewer, string $from, string $to, ?string $ownerId): Builder
    {
        return Invoice::query()->with('lines')
            ->where('organization_id', $viewer->organization_id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('issued_at', '>=', $from)->whereDate('issued_at', '<=', $to)
            ->when($ownerId, fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->withTrashed()->where('owner_id', $ownerId)));
    }

    private function expenses(User $viewer, string $from, string $to, ?string $ownerId): Builder
    {
        return Expense::query()
            ->where('organization_id', $viewer->organization_id)
            ->where('deductible', true)->where('tax_minor', '>', 0)
            ->whereDate('incurred_at', '>=', $from)->whereDate('incurred_at', '<=', $to)
            ->when($ownerId, fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->withTrashed()->where('owner_id', $ownerId)));
    }
}
