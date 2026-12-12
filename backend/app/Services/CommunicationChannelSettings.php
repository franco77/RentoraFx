<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class CommunicationChannelSettings
{
    public function email(string $organizationId): array
    {
        $stored = data_get($this->stored($organizationId), 'email', []);
        $dynamic = filled($stored['host'] ?? null);
        $defaultMailer = (string) config('mail.default', 'log');
        $fallback = config("mail.mailers.{$defaultMailer}", []);

        return [
            'dynamic' => $dynamic,
            'host' => $stored['host'] ?? ($fallback['host'] ?? null),
            'port' => (int) ($stored['port'] ?? ($fallback['port'] ?? 587)),
            'encryption' => $stored['encryption'] ?? ($fallback['scheme'] ?? 'tls'),
            'username' => $stored['username'] ?? ($fallback['username'] ?? null),
            'password' => $this->decrypt($stored['password'] ?? null) ?? ($fallback['password'] ?? null),
            'from_address' => $stored['from_address'] ?? config('mail.from.address'),
            'from_name' => $stored['from_name'] ?? config('mail.from.name'),
            'mailer' => $dynamic ? 'smtp' : $defaultMailer,
        ];
    }

    public function whatsapp(string $organizationId): array
    {
        $stored = data_get($this->stored($organizationId), 'whatsapp', []);

        return [
            'dynamic' => filled($stored['phone_number_id'] ?? null),
            'access_token' => $this->decrypt($stored['access_token'] ?? null) ?? config('services.whatsapp.access_token'),
            'phone_number_id' => $stored['phone_number_id'] ?? config('services.whatsapp.phone_number_id'),
            'api_version' => $stored['api_version'] ?? config('services.whatsapp.api_version', 'v21.0'),
            'api_url' => config('services.whatsapp.api_url'),
            'use_templates' => (bool) ($stored['use_templates'] ?? false),
            'due_template_name' => $stored['due_template_name'] ?? null,
            'overdue_template_name' => $stored['overdue_template_name'] ?? null,
            'template_language' => $stored['template_language'] ?? 'es',
            'template_parameters' => is_array($stored['template_parameters'] ?? null)
                ? $stored['template_parameters']
                : ['inquilino', 'propiedad', 'importe', 'fecha_vencimiento', 'dias_atraso'],
        ];
    }

    public function public(string $organizationId): array
    {
        $stored = $this->stored($organizationId);
        $email = is_array($stored['email'] ?? null) ? $stored['email'] : [];
        $whatsapp = is_array($stored['whatsapp'] ?? null) ? $stored['whatsapp'] : [];

        return [
            'email' => [
                'host' => $email['host'] ?? null,
                'port' => $email['port'] ?? 587,
                'encryption' => $email['encryption'] ?? 'tls',
                'username' => $email['username'] ?? null,
                'from_address' => $email['from_address'] ?? null,
                'from_name' => $email['from_name'] ?? null,
                'password_configured' => filled($email['password'] ?? null),
            ],
            'whatsapp' => [
                'phone_number_id' => $whatsapp['phone_number_id'] ?? null,
                'api_version' => $whatsapp['api_version'] ?? 'v21.0',
                'access_token_configured' => filled($whatsapp['access_token'] ?? null),
                'use_templates' => (bool) ($whatsapp['use_templates'] ?? false),
                'due_template_name' => $whatsapp['due_template_name'] ?? null,
                'overdue_template_name' => $whatsapp['overdue_template_name'] ?? null,
                'template_language' => $whatsapp['template_language'] ?? 'es',
                'template_parameters' => is_array($whatsapp['template_parameters'] ?? null)
                    ? $whatsapp['template_parameters']
                    : ['inquilino', 'propiedad', 'importe', 'fecha_vencimiento', 'dias_atraso'],
            ],
        ];
    }

    private function stored(string $organizationId): array
    {
        $value = SystemSetting::query()
            ->where('organization_id', $organizationId)
            ->where('key', 'communication')
            ->value('value');

        return is_array($value) ? $value : [];
    }

    private function decrypt(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
}
