<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $settings = SystemSetting::query()->where('organization_id', $user->organization_id)
            ->get()->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value]);
        if (is_array($settings['payments'] ?? null)) {
            $settings['payments'] = $this->publicPaymentSettings($settings['payments']);
        }

        return response()->json(['data' => [
            'organization' => $user->organization,
            'settings' => $settings,
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureManager($user);
        $data = $request->validate([
            'organization.name' => ['required', 'string', 'max:160'],
            'organization.country' => ['required', 'string', 'size:2'],
            'organization.currency' => ['required', 'string', 'size:3'],
            'organization.timezone' => ['required', 'string', 'max:80'],
            'organization.phone' => ['nullable', 'string', 'max:40'],
            'organization.address' => ['nullable', 'string', 'max:2000'],
            'settings' => ['nullable', 'array'],
            'settings.tax' => ['nullable', 'array'],
            'settings.tax.name' => ['nullable', 'string', 'max:40'],
            'settings.tax.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.tax.receipt_format' => ['nullable', 'string', 'max:80'],
            'settings.appearance' => ['nullable', 'array'],
            'settings.appearance.accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'settings.appearance.logo_data_url' => ['nullable', 'string', 'max:3000000'],
            'settings.appearance.theme' => ['nullable', Rule::in(['light', 'dark', 'system'])],
            'settings.documents' => ['nullable', 'array'],
            'settings.documents.contract_format' => ['nullable', Rule::in(['professional', 'compact'])],
            'settings.documents.footer_text' => ['nullable', 'string', 'max:160'],
            'settings.payments' => ['nullable', 'array'],
            'settings.payments.methods' => ['nullable', 'array', 'min:1'],
            'settings.payments.methods.*' => [Rule::in(['bank_transfer', 'card', 'direct_debit', 'cash'])],
            'settings.payments.automatic_payments' => ['nullable', 'boolean'],
            'settings.payments.due_reminders' => ['nullable', 'boolean'],
            'settings.payments.gateways' => ['nullable', 'array'],
            'settings.payments.gateways.stripe' => ['nullable', 'array'],
            'settings.payments.gateways.stripe.enabled' => ['nullable', 'boolean'],
            'settings.payments.gateways.stripe.publishable_key' => ['nullable', 'string', 'max:255'],
            'settings.payments.gateways.stripe.secret_key' => ['nullable', 'string', 'max:255'],
            'settings.payments.gateways.stripe.webhook_secret' => ['nullable', 'string', 'max:255'],
            'settings.payments.gateways.mercado_pago' => ['nullable', 'array'],
            'settings.payments.gateways.mercado_pago.enabled' => ['nullable', 'boolean'],
            'settings.payments.gateways.mercado_pago.public_key' => ['nullable', 'string', 'max:255'],
            'settings.payments.gateways.mercado_pago.access_token' => ['nullable', 'string', 'max:255'],
            'settings.payments.gateways.mercado_pago.webhook_secret' => ['nullable', 'string', 'max:255'],
            'settings.notifications' => ['nullable', 'array'],
            'settings.notifications.email_enabled' => ['nullable', 'boolean'],
            'settings.notifications.whatsapp_enabled' => ['nullable', 'boolean'],
            'settings.notifications.monthly_limit' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'settings.notifications.overdue_notice_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'settings.notifications.lease_expiry_enabled' => ['nullable', 'boolean'],
            'settings.notifications.lease_expiry_notice_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'settings.templates' => ['nullable', 'array'],
            'settings.templates.rent_reminder_subject' => ['nullable', 'string', 'max:160'],
            'settings.templates.rent_reminder_email' => ['nullable', 'string', 'max:4000'],
            'settings.templates.rent_reminder_whatsapp' => ['nullable', 'string', 'max:1600'],
            'settings.templates.lease_expiry_subject' => ['nullable', 'string', 'max:160'],
            'settings.templates.lease_expiry_email' => ['nullable', 'string', 'max:4000'],
            'settings.templates.lease_expiry_whatsapp' => ['nullable', 'string', 'max:1600'],
        ]);

        $this->validateGatewayActivation($user, $data);

        DB::transaction(function () use ($request, $user, $data) {
            $before = $user->organization->toArray();
            $user->organization->update($data['organization']);
            foreach ($data['settings'] ?? [] as $key => $value) {
                $setting = SystemSetting::query()->firstOrNew([
                    'organization_id' => $user->organization_id,
                    'key' => $key,
                ]);
                $setting->value = $key === 'payments'
                    ? $this->normalizePaymentSettings($value, $setting->value ?? [])
                    : $value;
                if ($setting->exists) {
                    $setting->version++;
                }
                $setting->save();
            }
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'organization_id' => $user->organization_id,
                'actor_id' => $user->id, 'action' => 'settings.updated', 'entity_type' => 'organization',
                'entity_id' => $user->organization_id, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
                'before_data' => json_encode($before), 'after_data' => json_encode($this->redactSensitiveData($data)),
                'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
            ]);
        });
        $user->organization->refresh();

        return $this->show($request);
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para modificar la configuración global.');
    }

    private function validateGatewayActivation(User $user, array $data): void
    {
        $payments = data_get($data, 'settings.payments');
        if (! is_array($payments)) {
            return;
        }

        $existing = SystemSetting::query()->where('organization_id', $user->organization_id)
            ->where('key', 'payments')->value('value') ?? [];
        $candidate = $this->normalizePaymentSettings($payments, is_array($existing) ? $existing : []);
        $methods = $candidate['methods'] ?? [];
        $errors = [];
        foreach ([
            'stripe' => ['public' => 'publishable_key', 'secret' => 'secret_key'],
            'mercado_pago' => ['public' => 'public_key', 'secret' => 'access_token'],
        ] as $gatewayName => $keys) {
            $gateway = $candidate['gateways'][$gatewayName] ?? [];
            if (! ($gateway['enabled'] ?? false)) {
                continue;
            }
            if (! in_array('card', $methods, true)) {
                $errors['settings.payments.methods'][] = 'Activa el método Tarjeta para usar una pasarela de pago en línea.';
            }
            if (blank($gateway[$keys['public']] ?? null)) {
                $errors["settings.payments.gateways.{$gatewayName}.{$keys['public']}"][] = 'Esta credencial es obligatoria para activar la pasarela.';
            }
            if (blank($gateway[$keys['secret']] ?? null)) {
                $errors["settings.payments.gateways.{$gatewayName}.{$keys['secret']}"][] = 'Esta credencial es obligatoria para activar la pasarela.';
            }
            if (blank($gateway['webhook_secret'] ?? null)) {
                $errors["settings.payments.gateways.{$gatewayName}.webhook_secret"][] = 'El secreto del webhook es obligatorio para confirmar los pagos automáticamente.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function normalizePaymentSettings(array $payments, array $existing): array
    {
        $payments['gateways'] = is_array($payments['gateways'] ?? null) ? $payments['gateways'] : [];
        $existingGateways = is_array($existing['gateways'] ?? null) ? $existing['gateways'] : [];
        foreach ([
            'stripe' => ['public' => 'publishable_key', 'secrets' => ['secret_key', 'webhook_secret']],
            'mercado_pago' => ['public' => 'public_key', 'secrets' => ['access_token', 'webhook_secret']],
        ] as $gatewayName => $schema) {
            $incoming = is_array($payments['gateways'][$gatewayName] ?? null) ? $payments['gateways'][$gatewayName] : [];
            $stored = is_array($existingGateways[$gatewayName] ?? null) ? $existingGateways[$gatewayName] : [];
            $gateway = [
                'enabled' => (bool) ($incoming['enabled'] ?? $stored['enabled'] ?? false),
                $schema['public'] => $incoming[$schema['public']] ?? $stored[$schema['public']] ?? null,
            ];
            foreach ($schema['secrets'] as $secret) {
                $gateway[$secret] = filled($incoming[$secret] ?? null)
                    ? Crypt::encryptString($incoming[$secret])
                    : ($stored[$secret] ?? null);
            }
            $payments['gateways'][$gatewayName] = $gateway;
        }

        return $payments;
    }

    private function publicPaymentSettings(array $payments): array
    {
        $gateways = is_array($payments['gateways'] ?? null) ? $payments['gateways'] : [];
        foreach ([
            'stripe' => ['public' => 'publishable_key', 'secrets' => ['secret_key', 'webhook_secret']],
            'mercado_pago' => ['public' => 'public_key', 'secrets' => ['access_token', 'webhook_secret']],
        ] as $gatewayName => $schema) {
            $gateway = is_array($gateways[$gatewayName] ?? null) ? $gateways[$gatewayName] : [];
            $public = ['enabled' => (bool) ($gateway['enabled'] ?? false), $schema['public'] => $gateway[$schema['public']] ?? null];
            foreach ($schema['secrets'] as $secret) {
                $public["{$secret}_configured"] = filled($gateway[$secret] ?? null);
            }
            $gateways[$gatewayName] = $public;
        }
        $payments['gateways'] = $gateways;

        return $payments;
    }

    private function redactSensitiveData(array $data): array
    {
        array_walk_recursive($data, function (&$value, $key): void {
            if (in_array($key, ['secret_key', 'webhook_secret', 'access_token'], true) && filled($value)) {
                $value = '[REDACTED]';
            }
        });

        return $data;
    }
}
