<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Organization;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Str;

class ReceiptPdfService
{
    public function render(Invoice $invoice, Organization $organization, array $settings = []): DomPdfWrapper
    {
        $invoice->loadMissing([
            'lease.property.owner:id,name,email,phone',
            'lease.tenant:id,name,email,phone',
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
        $uniformTax = $charges->map(fn ($line) => (float) $line->tax_rate)->unique()->count() <= 1;
        $paidMinor = $payments->sum('amount_minor');
        $taxName = Str::limit((string) data_get($settings, 'tax.name', 'Impuesto'), 40, '');
        $taxRate = (float) data_get($invoice->fiscal_snapshot, 'tax_rate', 0);

        return Pdf::loadView('pdf.receipt', [
            'invoice' => $invoice,
            'organization' => $organization,
            'owner' => $invoice->lease->property->owner,
            'tenant' => $invoice->lease->tenant,
            'property' => $invoice->lease->property,
            'accent' => $accent,
            'logoDataUrl' => $logoDataUrl,
            'footerText' => Str::limit((string) data_get($settings, 'documents.footer_text', 'Documento generado por Rentora'), 160, ''),
            'receiptFormat' => (string) data_get($settings, 'tax.receipt_format', 'Clasico profesional'),
            'taxName' => $taxName ?: 'Impuesto',
            'taxRate' => $uniformTax ? $taxRate : null,
            'charges' => $charges->map(fn ($line) => [
                'description' => $line->description,
                'is_rent' => $line->type === 'rent',
                'amount' => $this->money((int) $line->unit_amount_minor, $invoice->currency),
            ]),
            'subtotal' => $this->money((int) $invoice->subtotal_minor, $invoice->currency),
            'taxAmount' => $this->money((int) $invoice->tax_minor, $invoice->currency),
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

    private function money(int $minor, string $currency): string
    {
        return number_format($minor / 100, 2, ',', '.').' '.strtoupper($currency);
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
