<?php

namespace App\Services\ElectronicInvoicing;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;

/** Ajustes de factura electrónica de una organización. Las claves se guardan cifradas. */
class InvoicingSettings
{
    public const FORMATS = ['en16931', 'peppol', 'ubl'];

    private const KEY = 'e_invoicing';

    private const DEFAULTS = [
        'enabled' => false,
        'enabled_on' => null,
        'format' => 'en16931',
        'delivery' => 'manual',
        'endpoint' => null,
        'token' => null,
        'secret' => null,
        'auto_issue' => false,
        'credit_series' => 'NC',
        'exemption_reason' => null,
        'require_customer_id' => true,
    ];

    public function get(string $organizationId): array
    {
        $saved = SystemSetting::query()->where('organization_id', $organizationId)->where('key', self::KEY)->first()?->value ?? [];
        $settings = [...self::DEFAULTS, ...array_intersect_key($saved, self::DEFAULTS)];
        foreach (['token', 'secret'] as $key) {
            $settings[$key] = $settings[$key] ? Crypt::decryptString($settings[$key]) : null;
        }

        return $settings;
    }

    public function save(string $organizationId, array $changes): void
    {
        $setting = SystemSetting::query()->firstOrNew(['organization_id' => $organizationId, 'key' => self::KEY]);
        foreach (['token', 'secret'] as $key) {
            if (isset($changes[$key])) {
                $changes[$key] = Crypt::encryptString($changes[$key]);
            }
        }
        $setting->value = [...($setting->value ?? []), ...array_intersect_key($changes, self::DEFAULTS)];
        $setting->version = $setting->exists ? $setting->version + 1 : 1;
        $setting->save();
    }

    public function isConnected(array $settings): bool
    {
        return $settings['enabled'] && $settings['delivery'] === 'api' && $settings['endpoint'] && $settings['secret'];
    }

    /** El propietario emite solo cuando los documentos salen a su nombre. */
    public function canIssue(User $user): bool
    {
        if ($user->role !== 'owner') {
            return $user->role === 'admin';
        }
        $invoicing = SystemSetting::query()->where('organization_id', $user->organization_id)->where('key', 'invoicing')->first()?->value;

        return data_get($invoicing, 'issuer') === 'owner';
    }
}
