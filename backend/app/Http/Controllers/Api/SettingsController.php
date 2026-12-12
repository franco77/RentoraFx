<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AutomationRunMonitor;
use App\Services\CommunicationChannelSettings;
use App\Services\InvoiceNumbering;
use App\Services\NotificationChannelStatus;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function __construct(
        private readonly NotificationChannelStatus $notificationChannelStatus,
        private readonly CommunicationChannelSettings $communicationChannelSettings,
        private readonly AutomationRunMonitor $automationRunMonitor,
        private readonly InvoiceNumbering $numbering,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $settings = SystemSetting::query()->where('organization_id', $user->organization_id)
            ->get()->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value]);
        if (is_array($settings['payments'] ?? null)) {
            $settings['payments'] = $this->publicPaymentSettings($settings['payments']);
        }
        $notifications = is_array($settings['notifications'] ?? null) ? $settings['notifications'] : [];
        $notifications['channel_status'] = $this->notificationChannelStatus->all($user->organization_id);
        $settings['notifications'] = $notifications;
        $settings['communication'] = $this->communicationChannelSettings->public($user->organization_id);
        $settings['invoicing'] = [
            ...(is_array($settings['invoicing'] ?? null) ? $settings['invoicing'] : []),
            ...$this->numbering->settings($user->organization_id),
            'next_number' => $this->numbering->nextNumber($user->organization_id, $user->organization->localToday()),
        ];
        // Las claves del proveedor se gestionan aparte; aquí solo interesa si está activa.
        $settings['e_invoicing'] = ['enabled' => (bool) data_get($settings, 'e_invoicing.enabled', false)];
        $settings['automation'] = $this->automationRunMonitor->latest();

        return response()->json(['data' => [
            'organization' => $user->organization,
            'settings' => $settings,
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureAdmin($user);
        $data = $request->validate([
            'organization.name' => ['required', 'string', 'max:160'],
            'organization.legal_name' => ['nullable', 'string', 'max:160'],
            'organization.tax_id' => ['nullable', 'string', 'max:80'],
            'organization.country' => ['required', 'regex:/^[A-Z]{2}$/'],
            'organization.currency' => ['required', 'regex:/^[A-Z]{3}$/', Rule::notIn(Money::UNSUPPORTED)],
            'organization.timezone' => ['required', 'timezone:all_with_bc'],
            'organization.phone' => ['nullable', 'string', 'max:40'],
            'organization.address' => ['nullable', 'string', 'max:2000'],
            'settings' => ['nullable', 'array'],
            'settings.tax' => ['nullable', 'array'],
            'settings.tax.name' => ['nullable', 'string', 'max:40'],
            'settings.tax.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.tax.id_label' => ['nullable', 'string', 'max:40'],
            'settings.invoicing' => ['nullable', 'array'],
            'settings.invoicing.series' => ['nullable', 'string', 'max:12', 'regex:/^[A-Z0-9]+$/'],
            'settings.invoicing.digits' => ['nullable', 'integer', 'between:1,10'],
            'settings.invoicing.yearly' => ['nullable', 'boolean'],
            'settings.invoicing.issuer' => ['nullable', Rule::in(['organization', 'owner'])],
            'settings.invoicing.title' => ['nullable', 'string', 'max:80'],
            'settings.invoicing.legal_text' => ['nullable', 'string', 'max:1000'],
            'settings.invoicing.next_number' => ['nullable', 'integer', 'between:1,999999999'],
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
            'settings.notifications.rent_overdue_reminder_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'settings.notifications.overdue_notice_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'settings.notifications.lease_expiry_enabled' => ['nullable', 'boolean'],
            'settings.notifications.lease_expiry_notice_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'settings.communication' => ['nullable', 'array'],
            'settings.communication.email' => ['nullable', 'array'],
            'settings.communication.email.host' => ['nullable', 'string', 'max:255'],
            'settings.communication.email.port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'settings.communication.email.encryption' => ['nullable', Rule::in(['tls', 'ssl', 'none'])],
            'settings.communication.email.username' => ['nullable', 'string', 'max:255'],
            'settings.communication.email.password' => ['nullable', 'string', 'max:255'],
            'settings.communication.email.from_address' => ['nullable', 'email:rfc', 'max:255'],
            'settings.communication.email.from_name' => ['nullable', 'string', 'max:160'],
            'settings.communication.whatsapp' => ['nullable', 'array'],
            'settings.communication.whatsapp.phone_number_id' => ['nullable', 'string', 'max:80'],
            'settings.communication.whatsapp.access_token' => ['nullable', 'string', 'max:1000'],
            'settings.communication.whatsapp.api_version' => ['nullable', 'string', 'max:20'],
            'settings.communication.whatsapp.use_templates' => ['nullable', 'boolean'],
            'settings.communication.whatsapp.due_template_name' => ['nullable', 'string', 'max:160'],
            'settings.communication.whatsapp.overdue_template_name' => ['nullable', 'string', 'max:160'],
            'settings.communication.whatsapp.template_language' => ['nullable', 'string', 'max:20'],
            'settings.communication.whatsapp.template_parameters' => ['nullable', 'array', 'max:10'],
            'settings.communication.whatsapp.template_parameters.*' => [Rule::in(['inquilino', 'propiedad', 'importe', 'fecha_vencimiento', 'dias_atraso'])],
            'settings.templates' => ['nullable', 'array'],
            'settings.templates.rent_reminder_subject' => ['nullable', 'string', 'max:160'],
            'settings.templates.rent_reminder_email' => ['nullable', 'string', 'max:4000'],
            'settings.templates.rent_reminder_whatsapp' => ['nullable', 'string', 'max:1600'],
            'settings.templates.rent_overdue_subject' => ['nullable', 'string', 'max:160'],
            'settings.templates.rent_overdue_email' => ['nullable', 'string', 'max:4000'],
            'settings.templates.rent_overdue_whatsapp' => ['nullable', 'string', 'max:1600'],
            'settings.templates.lease_expiry_subject' => ['nullable', 'string', 'max:160'],
            'settings.templates.lease_expiry_email' => ['nullable', 'string', 'max:4000'],
            'settings.templates.lease_expiry_whatsapp' => ['nullable', 'string', 'max:1600'],
        ]);

        $this->validateGatewayActivation($user, $data);
        $this->validateWhatsAppTemplateSettings($data);

        DB::transaction(function () use ($request, $user, $data) {
            $before = $user->organization->toArray();
            $user->organization->update($data['organization']);
            foreach ($data['settings'] ?? [] as $key => $value) {
                $setting = SystemSetting::query()->firstOrNew([
                    'organization_id' => $user->organization_id,
                    'key' => $key,
                ]);
                $setting->value = match ($key) {
                    'payments' => $this->normalizePaymentSettings($value, $setting->value ?? []),
                    'communication' => $this->normalizeCommunicationSettings($value, $setting->value ?? []),
                    // El próximo número es un contador, no un ajuste.
                    'invoicing' => Arr::except($value ?? [], 'next_number'),
                    default => $value,
                };
                if ($setting->exists) {
                    $setting->version++;
                }
                $setting->save();
            }
            $this->continueNumbering($user, $data['settings']['invoicing']['next_number'] ?? null);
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

    private function continueNumbering(User $user, ?int $next): void
    {
        $today = $user->organization->localToday();
        $current = $this->numbering->nextNumber($user->organization_id, $today);
        if ($next !== null && $next !== $current && ! $this->numbering->continueFrom($user->organization_id, $today, $next)) {
            throw ValidationException::withMessages(['settings.invoicing.next_number' => "El próximo número no puede ser menor que {$current}: los anteriores ya se han usado."]);
        }
    }

    /** Incluye las claves de cobro: quien las cambia decide a qué cuenta llega el dinero. */
    private function ensureAdmin(User $user): void
    {
        abort_unless($user->role === 'admin', 403, 'Solo un administrador puede modificar la configuración global.');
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

    private function normalizeCommunicationSettings(array $communication, array $existing): array
    {
        $email = is_array($communication['email'] ?? null) ? $communication['email'] : [];
        $storedEmail = is_array($existing['email'] ?? null) ? $existing['email'] : [];
        $whatsapp = is_array($communication['whatsapp'] ?? null) ? $communication['whatsapp'] : [];
        $storedWhatsapp = is_array($existing['whatsapp'] ?? null) ? $existing['whatsapp'] : [];

        return [
            'email' => [
                'host' => $email['host'] ?? $storedEmail['host'] ?? null,
                'port' => $email['port'] ?? $storedEmail['port'] ?? 587,
                'encryption' => $email['encryption'] ?? $storedEmail['encryption'] ?? 'tls',
                'username' => $email['username'] ?? $storedEmail['username'] ?? null,
                'password' => filled($email['password'] ?? null)
                    ? Crypt::encryptString($email['password'])
                    : ($storedEmail['password'] ?? null),
                'from_address' => $email['from_address'] ?? $storedEmail['from_address'] ?? null,
                'from_name' => $email['from_name'] ?? $storedEmail['from_name'] ?? null,
            ],
            'whatsapp' => [
                'phone_number_id' => $whatsapp['phone_number_id'] ?? $storedWhatsapp['phone_number_id'] ?? null,
                'access_token' => filled($whatsapp['access_token'] ?? null)
                    ? Crypt::encryptString($whatsapp['access_token'])
                    : ($storedWhatsapp['access_token'] ?? null),
                'api_version' => $whatsapp['api_version'] ?? $storedWhatsapp['api_version'] ?? 'v21.0',
                'use_templates' => (bool) ($whatsapp['use_templates'] ?? $storedWhatsapp['use_templates'] ?? false),
                'due_template_name' => $whatsapp['due_template_name'] ?? $storedWhatsapp['due_template_name'] ?? null,
                'overdue_template_name' => $whatsapp['overdue_template_name'] ?? $storedWhatsapp['overdue_template_name'] ?? null,
                'template_language' => $whatsapp['template_language'] ?? $storedWhatsapp['template_language'] ?? 'es',
                'template_parameters' => $whatsapp['template_parameters'] ?? $storedWhatsapp['template_parameters'] ?? ['inquilino', 'propiedad', 'importe', 'fecha_vencimiento', 'dias_atraso'],
            ],
        ];
    }

    private function validateWhatsAppTemplateSettings(array $data): void
    {
        $whatsapp = data_get($data, 'settings.communication.whatsapp');
        if (! is_array($whatsapp) || ! ($whatsapp['use_templates'] ?? false)) {
            return;
        }

        $errors = [];
        if (blank($whatsapp['due_template_name'] ?? null)) {
            $errors['settings.communication.whatsapp.due_template_name'][] = 'Indica la plantilla para rentas próximas a vencer.';
        }
        if (blank($whatsapp['overdue_template_name'] ?? null)) {
            $errors['settings.communication.whatsapp.overdue_template_name'][] = 'Indica la plantilla para rentas vencidas.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function redactSensitiveData(array $data): array
    {
        array_walk_recursive($data, function (&$value, $key): void {
            if (in_array($key, ['secret_key', 'webhook_secret', 'access_token', 'password'], true) && filled($value)) {
                $value = '[REDACTED]';
            }
        });

        return $data;
    }
}
