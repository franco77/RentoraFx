<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Organization;
use App\Support\Money;
use App\Support\Taxes;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ReceiptPdfService
{
    public function __construct(private readonly FiscalIdentity $identity) {}

    public function render(Invoice $invoice, Organization $organization, array $settings = []): DomPdfWrapper
    {
        $invoice->loadMissing([
            'lease.property.owner',
            'lease.tenant.tenantProfile',
            'payments' => fn ($query) => $query->where('status', 'succeeded')->orderBy('paid_at'),
        ]);

        $accent = data_get($settings, 'appearance.accent', '#3874ff');
        if (! is_string($accent) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
            $accent = '#3874ff';
        }

        $logoDataUrl = data_get($settings, 'appearance.logo_data_url');
        if (! is_string($logoDataUrl) || strlen($logoDataUrl) > 3 * 1024 * 1024 || ! preg_match('#^data:image/(png|jpe?g|webp);base64,#', $logoDataUrl)) {
            $logoDataUrl = null;
        }

        $payments = $invoice->payments->where('status', 'succeeded')->values();
        $charges = $invoice->lines()->where('type', '!=', 'late_fee')->get();
        $paidMinor = $payments->sum('amount_minor');
        $parties = $this->identity->forInvoice($invoice);
        // Un documento emitido conserva su título y sus textos aunque cambie la configuración.
        $document = data_get($invoice->fiscal_snapshot, 'document', []);

        return Pdf::loadView('pdf.receipt', [
            'invoice' => $invoice,
            'organization' => $organization,
            'issuer' => $parties['issuer'],
            'customer' => $parties['customer'],
            'idLabel' => data_get($document, 'id_label') ?: data_get($settings, 'tax.id_label') ?: 'Identificación fiscal',
            'title' => data_get($document, 'title') ?: 'Recibo de renta',
            'legalNote' => data_get($invoice->fiscal_snapshot, 'legal_note'),
            'legalText' => data_get($document, 'legal_text'),
            'property' => $invoice->lease->property,
            'accent' => $accent,
            'logoDataUrl' => $logoDataUrl,
            'footerText' => Str::limit((string) data_get($settings, 'documents.footer_text', 'Documento generado por Rentora'), 160, ''),
            'taxes' => $this->taxes($invoice, $charges, (string) (data_get($settings, 'tax.name') ?: 'Impuesto')),
            'charges' => $charges->map(fn ($line) => [
                'description' => $line->description,
                'is_rent' => $line->type === 'rent',
                'amount' => $this->money((int) $line->unit_amount_minor, $invoice->currency),
            ]),
            'subtotal' => $this->money((int) $invoice->subtotal_minor, $invoice->currency),
            'lateFee' => $this->money((int) $invoice->late_fee_minor, $invoice->currency),
            'total' => $this->money((int) $invoice->total_minor, $invoice->currency),
            'paid' => $this->money((int) $paidMinor, $invoice->currency),
            'balance' => $this->money((int) $invoice->balance_minor, $invoice->currency),
            'period' => $invoice->period->format('m/Y'),
            'issuedAt' => $invoice->issued_at->format('d/m/Y'),
            'dueAt' => $invoice->due_at->format('d/m/Y'),
            'generatedAt' => now($organization->timezone)->format('d/m/Y H:i'),
            'statusLabel' => $this->statusLabel($invoice->status),
            'statusClass' => $this->statusClass($invoice->status),
            'payments' => $payments,
        ])->setPaper('a4');
    }

    /** Un renglón por impuesto y porcentaje. Los recibos antiguos solo guardaban el total. */
    private function taxes(Invoice $invoice, Collection $charges, string $defaultName): array
    {
        return $charges
            ->flatMap(fn ($line) => $line->taxes ?? array_map(
                fn (array $tax) => [...$tax, 'amount_minor' => $line->total_minor - $line->unit_amount_minor],
                Taxes::fromRate((float) $line->tax_rate, $defaultName),
            ))
            ->groupBy(fn (array $tax) => "{$tax['kind']}|{$tax['name']}|{$tax['rate']}")
            ->map(fn (Collection $group) => [
                'label' => $group[0]['name'].' ('.Taxes::rate($group[0]['rate']).' %)'.($group[0]['kind'] === 'withheld' ? ', retención' : ''),
                'amount' => $this->money(($group[0]['kind'] === 'withheld' ? -1 : 1) * $group->sum('amount_minor'), $invoice->currency),
            ])
            ->values()->all();
    }

    private function money(int $minor, string $currency): string
    {
        return Money::format($minor, $currency);
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente de pago',
            'overdue' => 'Pago vencido',
            'paid' => 'Pagado',
            'cancelled' => 'Anulado',
            default => ucfirst($status),
        };
    }

    private function statusClass(string $status): string
    {
        return match ($status) {
            'paid' => 'paid',
            'overdue' => 'overdue',
            'cancelled' => 'cancelled',
            default => 'pending',
        };
    }
}
