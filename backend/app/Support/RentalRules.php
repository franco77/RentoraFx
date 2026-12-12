<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/** Reglas comunes a los formularios y a la importación, para que ambos acepten lo mismo. */
class RentalRules
{
    public static function property(): array
    {
        return [
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(['house', 'apartment', 'commercial'])],
            'status' => ['required', Rule::in(['available', 'rented', 'maintenance'])],
            'address_line' => ['required', 'string', 'max:220'],
            'city' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['required', 'string', 'size:2'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:100'],
            'bathrooms' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'area_m2' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'acquisition_cost_minor' => ['nullable', 'integer', 'min:0'],
            'market_value_minor' => ['nullable', 'integer', 'min:0'],
            'management_fee_percent' => ['sometimes', 'numeric', 'between:0,100'],
            'features' => ['nullable', 'array'],
        ];
    }

    public static function tenant(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            ...self::fiscalAddress(),
            'document_type' => ['nullable', 'string', 'max:30'],
            'document_number' => ['nullable', 'string', 'max:120'],
            'preferred_channel' => ['required', Rule::in(['email', 'whatsapp', 'phone'])],
            'emergency_contact' => ['nullable', 'array'],
            'emergency_contact.name' => ['nullable', 'string', 'max:160'],
            'emergency_contact.phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** La dirección electrónica es «esquema:identificador», como 0088:5790000436101 en la red Peppol. */
    public static function fiscalAddress(): array
    {
        return [
            'billing_country' => ['nullable', 'regex:/^[A-Z]{2}$/'],
            'electronic_address' => ['nullable', 'string', 'max:80', 'regex:/^[A-Z0-9]{2,4}:\S+$/'],
        ];
    }

    public static function lease(): array
    {
        return [
            'code' => ['required', 'string', 'max:40'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'billing_starts_on' => ['nullable', 'date', 'before_or_equal:end_date'],
            'monthly_rent_minor' => ['required', 'integer', 'min:1'],
            'deposit_minor' => ['nullable', 'integer', 'min:0'],
            'billing_day' => ['required', 'integer', 'between:1,31'],
            'late_fee_type' => ['required', Rule::in(['none', 'fixed', 'percentage'])],
            'late_fee_value' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['required', Rule::in(['draft', 'active', 'terminated'])],
        ];
    }
}
