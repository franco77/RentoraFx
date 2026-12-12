<?php

namespace App\Services;

use App\Models\Lease;
use App\Models\Organization;
use App\Support\ContractClauses;
use App\Support\Money;
use App\Support\Taxes;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Str;

class ContractPdfService
{
    public function __construct(private readonly FiscalIdentity $identity) {}

    public function render(Lease $lease, Organization $organization, array $settings = []): DomPdfWrapper
    {
        $lease->loadMissing([
            'property.owner',
            'tenant.tenantProfile',
            'taxProfile',
        ]);

        $accent = data_get($settings, 'appearance.accent', '#3874ff');
        if (! is_string($accent) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
            $accent = '#3874ff';
        }

        $logoDataUrl = data_get($settings, 'appearance.logo_data_url');
        if (! is_string($logoDataUrl) || strlen($logoDataUrl) > 3 * 1024 * 1024 || ! preg_match('#^data:image/(png|jpe?g|webp);base64,#', $logoDataUrl)) {
            $logoDataUrl = null;
        }

        $template = ContractTemplateResolver::for($lease);
        $owner = $lease->property->owner;
        $landlord = $owner ? $this->identity->person($owner) : ['name' => $organization->legal_name ?: $organization->name, 'tax_id' => $organization->tax_id, 'address' => $organization->address, 'email' => null, 'phone' => $organization->phone];
        $customer = $this->identity->person($lease->tenant);
        $values = $this->variables($lease, $landlord, $customer);

        $pdf = Pdf::loadView('pdf.contract', [
            'lease' => $lease,
            'organization' => $organization,
            'landlord' => $landlord,
            'customer' => $customer,
            'idLabel' => data_get($settings, 'tax.id_label') ?: 'Identificación fiscal',
            'title' => $template['title'],
            'usesBuiltInText' => $template['built_in'] ?? false,
            'clauses' => array_map(fn (array $clause) => array_map(fn (string $text) => ContractClauses::fill($text, $values), $clause), $template['clauses']),
            'accent' => $accent,
            'logoDataUrl' => $logoDataUrl,
            'contractFormat' => data_get($settings, 'documents.contract_format', 'professional'),
            'footerText' => Str::limit((string) data_get($settings, 'documents.footer_text', 'Documento generado por Rentora'), 160, ''),
            'countryName' => $this->countryName($lease->property->country),
            'monthlyRent' => $this->money($lease->rentFor($lease->start_date), $lease->currency),
            'deposit' => $this->money((int) $lease->deposit_minor, $lease->currency),
            'startDate' => $lease->start_date->format('d/m/Y'),
            'endDate' => ($lease->original_end_date ?? $lease->end_date)->format('d/m/Y'),
            'generatedAt' => now($organization->timezone)->format('d/m/Y H:i'),
            'statusLabel' => $this->statusLabel($lease->status),
        ])->setPaper('a4');

        $pdf->render();
        $domPdf = $pdf->getDomPDF();
        $font = $domPdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas = $domPdf->getCanvas();
        $pages = $canvas->get_page_count();
        $width = $domPdf->getFontMetrics()->getTextWidth("Página {$pages} de {$pages}", $font, 6.5);
        // En la línea del pie, alineado con el margen derecho de la plantilla (46 pt).
        $canvas->page_text($canvas->get_width() - 46 - $width, $canvas->get_height() - 41, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 6.5, [0.36, 0.4, 0.48]);

        return $pdf;
    }

    private function money(int $minor, string $currency): string
    {
        return Money::format($minor, $currency);
    }

    /** Valores de las variables que admiten las plantillas. Un dato sin rellenar queda como hueco visible. */
    private function variables(Lease $lease, array $landlord, array $customer): array
    {
        $property = $lease->property;

        return array_map(fn ($value) => filled($value) ? (string) $value : '____________', [
            'arrendador' => $landlord['name'],
            'id_arrendador' => $landlord['tax_id'],
            'domicilio_arrendador' => $landlord['address'],
            'inquilino' => $customer['name'],
            'id_inquilino' => $customer['tax_id'],
            'domicilio_inquilino' => $customer['address'],
            'propiedad' => $property->name,
            'direccion' => collect([$property->address_line, trim("{$property->postal_code} {$property->city}"), $property->region])->filter()->join(', '),
            'ciudad' => $property->city,
            'pais' => $this->countryName($property->country),
            'inicio' => $lease->start_date->format('d/m/Y'),
            'fin' => ($lease->original_end_date ?? $lease->end_date)->format('d/m/Y'),
            'renta' => $this->money($lease->rentFor($lease->start_date), $lease->currency),
            'deposito' => $this->money((int) $lease->deposit_minor, $lease->currency),
            'moneda' => strtoupper($lease->currency),
            'dia_cobro' => $lease->billing_day,
            'impuestos' => Taxes::describe(Taxes::forLease($lease)),
            'mora' => $this->lateFeeLabel($lease),
            'preaviso' => data_get($lease->terms, 'notice_days', 30),
        ]);
    }

    private function countryName(string $country): string
    {
        // Sin la extensión intl se muestra el código del país.
        return class_exists(\Locale::class) ? (\Locale::getDisplayRegion("-{$country}", 'es') ?: $country) : strtoupper($country);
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
            'fixed' => $this->money((int) round((float) $lease->late_fee_value * 100), $lease->currency),
            'percentage' => Taxes::rate($lease->late_fee_value).' %',
            default => 'Sin penalización automática',
        };
    }
}
