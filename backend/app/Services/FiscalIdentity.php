<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Quién emite y quién recibe cada documento, con sus datos fiscales. */
class FiscalIdentity
{
    public function __construct(private readonly InvoiceNumbering $numbering) {}

    /** @return array{issuer: array<string, ?string>, customer: array<string, ?string>} */
    public function parties(Lease $lease): array
    {
        $owner = $lease->property->owner;
        $issuer = $this->numbering->settings($lease->organization_id)['issuer'] === 'owner' && $owner
            ? $this->person($owner, $lease->organization->country)
            : $this->organization($lease);

        return ['issuer' => $issuer, 'customer' => $this->person($lease->tenant, $lease->property->country)];
    }

    /** Quien figura como arrendador en el contrato y en las actas, aunque facture la organización. */
    public function landlord(Lease $lease): array
    {
        return $lease->property->owner ? $this->person($lease->property->owner) : $this->organization($lease);
    }

    /** @return array{title: ?string, legal_text: ?string, id_label: ?string} Textos del documento tal como se configuran hoy. */
    public function documentTexts(string $organizationId): array
    {
        $settings = SystemSetting::query()->where('organization_id', $organizationId)->whereIn('key', ['invoicing', 'tax'])->get()->pluck('value', 'key');

        return [
            'title' => data_get($settings, 'invoicing.title'),
            'legal_text' => data_get($settings, 'invoicing.legal_text'),
            'id_label' => data_get($settings, 'tax.id_label'),
        ];
    }

    /** Datos guardados al emitir. Lo que entonces faltaba se completa con lo que se sabe hoy. */
    public function forInvoice(Invoice $invoice): array
    {
        $current = $this->parties($invoice->lease);
        foreach ($invoice->parties ?? [] as $role => $saved) {
            if ($saved['name'] === $current[$role]['name'] || ! $saved['name']) {
                $current[$role] = [...$current[$role], ...array_filter($saved)];
            } else {
                $current[$role] = [...array_fill_keys(array_keys($current[$role]), null), ...$saved];
            }
        }

        return $current;
    }

    public function person(User $user, ?string $country = null): array
    {
        return [
            'name' => $user->legal_name ?: $user->name,
            'tax_id' => $user->role === 'tenant' ? $this->document($user) : $user->tax_id,
            'address' => $user->billing_address,
            'email' => $user->email,
            'phone' => $user->phone,
            'country' => $user->billing_country ?: $country,
            'electronic_address' => $user->electronic_address,
        ];
    }

    private function organization(Lease $lease): array
    {
        $organization = $lease->organization;

        return [
            'name' => $organization->legal_name ?: $organization->name,
            'tax_id' => $organization->tax_id,
            'address' => $organization->address,
            'email' => null,
            'phone' => $organization->phone,
            'country' => $organization->country,
            'electronic_address' => $organization->electronic_address,
        ];
    }

    private function document(User $tenant): ?string
    {
        $encrypted = $tenant->tenantProfile?->getRawOriginal('document_number_encrypted');
        try {
            return $encrypted ? Crypt::decryptString($encrypted) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
