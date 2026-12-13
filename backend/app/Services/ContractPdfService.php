<?php

namespace App\Services;

use App\Models\Lease;
use App\Models\LeaseGuarantor;
use App\Models\Organization;
use App\Support\ContractClauses;
use App\Support\Money;
use App\Support\PdfLayout;
use App\Support\Taxes;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;

class ContractPdfService
{
    public function __construct(private readonly FiscalIdentity $identity) {}

    public function render(Lease $lease, Organization $organization, array $settings = []): DomPdfWrapper
    {
        $lease->loadMissing([
            'property.owner',
            'tenant.tenantProfile',
            'taxProfile',
            'guarantors',
        ]);

        $template = ContractTemplateResolver::for($lease);
        $landlord = $this->identity->landlord($lease);
        $customer = $this->identity->person($lease->tenant);
        if (($template['built_in'] ?? false) && $lease->guarantors->isNotEmpty()) {
            $template['clauses'][] = ContractClauses::guarantee();
        }
        $values = $this->variables($lease, $landlord, $customer);

        return PdfLayout::render('pdf.contract', [
            'lease' => $lease,
            'organization' => $organization,
            'landlord' => $landlord,
            'customer' => $customer,
            'guarantors' => $lease->guarantors->map(fn (LeaseGuarantor $guarantor) => ['name' => $guarantor->name, 'tax_id' => $guarantor->document_number, 'address' => $guarantor->address, 'email' => $guarantor->email, 'phone' => $guarantor->phone])->all(),
            'idLabel' => data_get($settings, 'tax.id_label') ?: 'Identificación fiscal',
            'title' => $template['title'],
            'usesBuiltInText' => $template['built_in'] ?? false,
            'clauses' => array_map(fn (array $clause) => array_map(fn (string $text) => ContractClauses::fill($text, $values), $clause), $template['clauses']),
            'contractFormat' => data_get($settings, 'documents.contract_format', 'professional'),
            'countryName' => $this->countryName($lease->property->country),
            'monthlyRent' => $this->money($lease->rentFor($lease->start_date), $lease->currency),
            'deposit' => $this->money((int) $lease->deposit_minor, $lease->currency),
            'startDate' => $lease->start_date->format('d/m/Y'),
            'endDate' => ($lease->original_end_date ?? $lease->end_date)->format('d/m/Y'),
            'generatedAt' => now($organization->timezone)->format('d/m/Y H:i'),
            'statusLabel' => $this->statusLabel($lease->status),
        ], $settings);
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
            'fiadores' => $lease->guarantors->map(fn (LeaseGuarantor $guarantor) => $guarantor->name.($guarantor->document_number ? " ({$guarantor->document_number})" : ''))->join(', ', ' y ') ?: 'sin fiadores',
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
