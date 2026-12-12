<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Taxes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Impuestos de los recibos emitidos en un periodo, por fecha de emisión y sin los anulados. */
class TaxReportService
{
    public function __construct(private readonly FiscalIdentity $identity) {}

    public function summary(User $viewer, string $from, string $to, ?string $ownerId): array
    {
        $defaultName = Taxes::defaultName($viewer->organization_id);
        $empty = ['documents' => 0, 'base_minor' => 0, 'added_minor' => 0, 'withheld_minor' => 0, 'deductible_minor' => 0];
        $rows = [];
        $totals = [];
        foreach ($this->invoices($viewer, $from, $to, $ownerId)->get() as $invoice) {
            $currency = $invoice->currency;
            $totals[$currency] ??= ['currency' => $currency, ...$empty];
            $totals[$currency]['documents']++;
            $totals[$currency]['base_minor'] += $invoice->subtotal_minor;
            $totals[$currency]['added_minor'] += $invoice->tax_minor;
            $totals[$currency]['withheld_minor'] += $invoice->withheld_minor;

            foreach ($invoice->lines->where('type', '!=', 'late_fee') as $line) {
                // Los recibos anteriores a los perfiles solo guardaban un porcentaje.
                $taxes = $line->taxes ?? array_map(
                    fn (array $tax) => [...$tax, 'amount_minor' => $line->total_minor - $line->unit_amount_minor],
                    Taxes::fromRate((float) $line->tax_rate, $defaultName),
                );
                foreach ($taxes ?: [['name' => 'Sin impuestos', 'rate' => 0, 'kind' => 'none', 'amount_minor' => 0]] as $tax) {
                    $key = implode('|', [$currency, $tax['kind'], $tax['name'], (float) $tax['rate']]);
                    $rows[$key] ??= ['currency' => $currency, 'kind' => $tax['kind'], 'name' => $tax['name'], 'rate' => (float) $tax['rate'], 'base_minor' => 0, 'amount_minor' => 0];
                    $rows[$key]['base_minor'] += $line->unit_amount_minor;
                    $rows[$key]['amount_minor'] += $tax['amount_minor'];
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

    /** Libro de documentos emitidos, una fila por recibo. */
    public function book(User $viewer, string $from, string $to, ?string $ownerId): Collection
    {
        return $this->invoices($viewer, $from, $to, $ownerId)
            ->with(['lease.organization', 'lease.property' => fn ($query) => $query->withTrashed(), 'lease.property.owner', 'lease.tenant' => fn ($query) => $query->withTrashed(), 'lease.tenant.tenantProfile'])
            ->orderBy('issued_at')->orderBy('code')->get()
            ->map(fn (Invoice $invoice) => ['invoice' => $invoice, ...$this->identity->forInvoice($invoice)])
            ->toBase();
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
