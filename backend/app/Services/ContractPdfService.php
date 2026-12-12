<?php

namespace App\Services;

use App\Models\Lease;
use App\Models\Organization;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Str;

class ContractPdfService
{
    public function render(Lease $lease, Organization $organization, array $settings = []): DomPdfWrapper
    {
        $lease->loadMissing([
            'property.owner:id,name,email,phone',
            'tenant:id,name,email,phone',
        ]);

        $accent = data_get($settings, 'appearance.accent', '#3874ff');
        if (! is_string($accent) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
            $accent = '#3874ff';
        }

        $logoDataUrl = data_get($settings, 'appearance.logo_data_url');
        if (! is_string($logoDataUrl) || strlen($logoDataUrl) > 3 * 1024 * 1024 || ! preg_match('#^data:image/(png|jpe?g|webp);base64,#', $logoDataUrl)) {
            $logoDataUrl = null;
        }

        $pdf = Pdf::loadView('pdf.contract', [
            'lease' => $lease,
            'organization' => $organization,
            'owner' => $lease->property->owner,
            'accent' => $accent,
            'logoDataUrl' => $logoDataUrl,
            'contractFormat' => data_get($settings, 'documents.contract_format', 'professional'),
            'footerText' => Str::limit((string) data_get($settings, 'documents.footer_text', 'Documento generado por Rentora'), 160, ''),
            'taxName' => data_get($settings, 'tax.name', 'Impuesto'),
            'countryName' => $this->countryName($organization->country),
            'monthlyRent' => $this->money($lease->rentFor($lease->start_date), $lease->currency),
            'deposit' => $this->money((int) $lease->deposit_minor, $lease->currency),
            'startDate' => $lease->start_date->format('d/m/Y'),
            'endDate' => ($lease->original_end_date ?? $lease->end_date)->format('d/m/Y'),
            'generatedAt' => now($organization->timezone)->format('d/m/Y H:i'),
            'statusLabel' => $this->statusLabel($lease->status),
            'lateFeeLabel' => $this->lateFeeLabel($lease),
        ])->setPaper('a4');

        $pdf->render();
        $domPdf = $pdf->getDomPDF();
        $font = $domPdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $domPdf->getCanvas()->page_text(490, 806, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, [0.42, 0.45, 0.52]);

        return $pdf;
    }

    private function money(int $minor, string $currency): string
    {
        return number_format($minor / 100, 2, ',', '.').' '.strtoupper($currency);
    }

    private function countryName(string $country): string
    {
        return match (strtoupper($country)) {
            'ES' => 'España',
            'MX' => 'México',
            'CO' => 'Colombia',
            'US' => 'Estados Unidos',
            default => strtoupper($country),
        };
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Borrador',
            'active' => 'Activo',
            'terminated' => 'Finalizado',
            'expired' => 'Vencido',
            default => ucfirst($status),
        };
    }

    private function lateFeeLabel(Lease $lease): string
    {
        return match ($lease->late_fee_type) {
            'fixed' => number_format((float) $lease->late_fee_value, 2, ',', '.').' '.strtoupper($lease->currency),
            'percentage' => number_format((float) $lease->late_fee_value, 2, ',', '.').'%',
            default => 'Sin penalización automática',
        };
    }
}
