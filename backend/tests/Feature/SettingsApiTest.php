<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_appearance_and_document_format_are_saved_and_returned_after_reload(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $admin = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'admin',
            'password' => 'ValidPassword!123',
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email, 'password' => 'ValidPassword!123',
        ])->assertOk()->json('access_token');
        $payload = [
            'organization' => [
                'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
                'timezone' => 'Europe/Madrid', 'phone' => null, 'address' => null,
            ],
            'settings' => [
                'appearance' => [
                    'accent' => '#7c3aed',
                    'logo_data_url' => 'data:image/png;base64,dGVzdA==',
                    'theme' => 'dark',
                ],
                'documents' => [
                    'contract_format' => 'compact',
                    'footer_text' => 'Documento privado de Rentora',
                ],
                'payments' => [
                    'methods' => ['bank_transfer', 'direct_debit'],
                    'automatic_payments' => true,
                    'due_reminders' => true,
                ],
                'notifications' => [
                    'email_enabled' => true,
                    'whatsapp_enabled' => true,
                    'monthly_limit' => 750,
                    'overdue_notice_days' => 5,
                ],
                'templates' => [
                    'rent_reminder_subject' => 'Tu renta vence pronto',
                    'rent_reminder_email' => 'Hola {{inquilino}}, tu renta vence el {{fecha_vencimiento}}.',
                    'rent_reminder_whatsapp' => 'Recordatorio para {{inquilino}}: {{importe}}.',
                ],
            ],
        ];

        $this->withToken($token)->putJson('/api/v1/settings', $payload)
            ->assertOk()->assertJsonPath('data.settings.appearance.accent', '#7c3aed');
        $this->withToken($token)->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.settings.appearance.accent', '#7c3aed')
            ->assertJsonPath('data.settings.appearance.logo_data_url', 'data:image/png;base64,dGVzdA==')
            ->assertJsonPath('data.settings.appearance.theme', 'dark')
            ->assertJsonPath('data.settings.documents.contract_format', 'compact')
            ->assertJsonPath('data.settings.documents.footer_text', 'Documento privado de Rentora')
            ->assertJsonPath('data.settings.payments.methods.1', 'direct_debit')
            ->assertJsonPath('data.settings.payments.automatic_payments', true)
            ->assertJsonPath('data.settings.notifications.whatsapp_enabled', true)
            ->assertJsonPath('data.settings.notifications.monthly_limit', 750)
            ->assertJsonPath('data.settings.templates.rent_reminder_subject', 'Tu renta vence pronto')
            ->assertJsonPath('data.settings.templates.rent_reminder_whatsapp', 'Recordatorio para {{inquilino}}: {{importe}}.');
    }

    public function test_invalid_payment_and_notification_settings_are_rejected(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $admin = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'admin',
            'password' => 'ValidPassword!123',
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email, 'password' => 'ValidPassword!123',
        ])->assertOk()->json('access_token');

        $this->withToken($token)->putJson('/api/v1/settings', [
            'organization' => [
                'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
                'timezone' => 'Europe/Madrid', 'phone' => null, 'address' => null,
            ],
            'settings' => [
                'payments' => ['methods' => [], 'automatic_payments' => true, 'due_reminders' => true],
                'notifications' => ['monthly_limit' => -1, 'overdue_notice_days' => 120],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'settings.payments.methods',
                'settings.notifications.monthly_limit',
                'settings.notifications.overdue_notice_days',
            ]);
    }

    public function test_gateway_credentials_are_encrypted_and_never_returned_to_the_client(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $admin = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'admin',
            'password' => 'ValidPassword!123',
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email, 'password' => 'ValidPassword!123',
        ])->assertOk()->json('access_token');
        $payload = [
            'organization' => ['name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'timezone' => 'Europe/Madrid'],
            'settings' => ['payments' => [
                'methods' => ['card'], 'automatic_payments' => false, 'due_reminders' => true,
                'gateways' => ['stripe' => [
                    'enabled' => true, 'publishable_key' => 'pk_test_example', 'secret_key' => 'sk_test_private', 'webhook_secret' => 'whsec_private',
                ]],
            ]],
        ];

        $this->withToken($token)->putJson('/api/v1/settings', $payload)
            ->assertOk()
            ->assertJsonPath('data.settings.payments.gateways.stripe.enabled', true)
            ->assertJsonPath('data.settings.payments.gateways.stripe.secret_key_configured', true)
            ->assertJsonPath('data.settings.payments.gateways.stripe.webhook_secret_configured', true)
            ->assertJsonMissingPath('data.settings.payments.gateways.stripe.secret_key');

        $stored = \App\Models\SystemSetting::query()->where('organization_id', $organization->id)->where('key', 'payments')->value('value');
        $this->assertNotSame('sk_test_private', $stored['gateways']['stripe']['secret_key']);
    }

    public function test_gateway_cannot_be_activated_without_required_credentials(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $admin = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'admin',
            'password' => 'ValidPassword!123',
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email, 'password' => 'ValidPassword!123',
        ])->assertOk()->json('access_token');

        $this->withToken($token)->putJson('/api/v1/settings', [
            'organization' => ['name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'timezone' => 'Europe/Madrid'],
            'settings' => ['payments' => [
                'methods' => ['card'], 'automatic_payments' => false, 'due_reminders' => true,
                'gateways' => ['mercado_pago' => ['enabled' => true]],
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'settings.payments.gateways.mercado_pago.public_key',
            'settings.payments.gateways.mercado_pago.access_token',
        ]);
    }
}
