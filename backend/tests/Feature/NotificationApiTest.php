<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\RentReminderPlanner;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_due_reminders_follow_settings_are_deduplicated_and_visible_to_the_recipient(): void
    {
        Carbon::setTestNow('2026-08-15 10:00:00');
        [$organization, $owner, $tenant, $invoice] = $this->rentalSetup();
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'notifications',
            'value' => ['email_enabled' => true, 'whatsapp_enabled' => true, 'monthly_limit' => 10, 'overdue_notice_days' => 3],
        ]);
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'templates',
            'value' => [
                'rent_reminder_subject' => 'Renta de {{propiedad}}',
                'rent_reminder_email' => 'Hola {{inquilino}}, vence {{fecha_vencimiento}}.',
                'rent_reminder_whatsapp' => 'Hola {{inquilino}}, importe {{importe}}.',
            ],
        ]);

        $planner = app(RentReminderPlanner::class);
        $this->assertSame(2, $planner->queueDueReminders('2026-08-15'));
        $this->assertSame(0, $planner->queueDueReminders('2026-08-15'));
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $tenant->id,
            'channel' => 'email',
            'status' => 'queued',
            'deduplication_key' => "rent-due:{$invoice->id}:2026-08-18",
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $organization->id,
            'action' => 'notification.reminders_queued',
            'actor_id' => null,
        ]);

        $tenantToken = $this->token($tenant);
        $this->withToken($tenantToken)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.payload.event', 'rent_due_reminder')
            ->assertJsonPath('data.0.user.id', $tenant->id);

        $ownerToken = $this->token($owner);
        $this->withToken($ownerToken)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $notification = Notification::query()->where('user_id', $tenant->id)->firstOrFail();
        $this->withToken($tenantToken)->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonStructure(['data' => ['read_at']]);
        $this->assertDatabaseMissing('notifications', ['id' => $notification->id, 'read_at' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'notification.read', 'entity_id' => $notification->id]);

        $this->withToken($tenantToken)->postJson('/api/v1/notifications/mark-all-read')
            ->assertOk()
            ->assertJsonPath('data.updated', 1);
        $this->assertDatabaseMissing('notifications', ['user_id' => $tenant->id, 'read_at' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'notification.read_all', 'actor_id' => $tenant->id]);
    }

    public function test_overdue_reminders_use_their_own_templates_and_are_deduplicated(): void
    {
        Carbon::setTestNow('2026-08-15 10:00:00');
        [$organization, , $tenant, $invoice] = $this->rentalSetup();
        $invoice->update(['status' => 'overdue', 'due_at' => '2026-08-12']);
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'notifications',
            'value' => [
                'email_enabled' => true,
                'whatsapp_enabled' => true,
                'monthly_limit' => 10,
                'overdue_notice_days' => 3,
                'rent_overdue_reminder_days' => 3,
            ],
        ]);
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'templates',
            'value' => [
                'rent_overdue_subject' => 'Pago pendiente: {{propiedad}}',
                'rent_overdue_email' => 'Hola {{inquilino}}, llevas {{dias_atraso}} días de atraso.',
                'rent_overdue_whatsapp' => 'Pago pendiente de {{importe}} desde {{fecha_vencimiento}}.',
            ],
        ]);

        $planner = app(RentReminderPlanner::class);
        $this->assertSame(2, $planner->queueDueReminders('2026-08-15'));
        $this->assertSame(0, $planner->queueDueReminders('2026-08-15'));
        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $tenant->id,
            'channel' => 'email',
            'status' => 'queued',
            'deduplication_key' => "rent-overdue:{$invoice->id}:2026-08-12:3",
        ]);

        $notification = Notification::query()->where('channel', 'email')->firstOrFail();
        $this->assertSame('rent_overdue_reminder', $notification->payload['event']);
        $this->assertSame('overdue', $notification->payload['reminder_stage']);
        $this->assertSame(3, $notification->payload['days_offset']);
        $this->assertSame('Pago pendiente: Piso Centro', $notification->payload['subject']);
        $this->assertStringContainsString('3 días de atraso', $notification->payload['body']);
    }

    public function test_whatsapp_dispatch_marks_notification_as_sent_with_provider_reference(): void
    {
        Carbon::setTestNow('2026-08-15 10:00:00');
        [$organization, , $tenant] = $this->rentalSetup();
        Notification::create([
            'organization_id' => $organization->id,
            'user_id' => $tenant->id,
            'channel' => 'whatsapp',
            'payload' => ['subject' => 'Renta pendiente', 'body' => 'Tu pago sigue pendiente.'],
            'status' => 'queued',
            'scheduled_at' => now(),
            'deduplication_key' => 'whatsapp-dispatch-test',
        ]);
        config([
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v21.0',
        ]);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test-123']]], 200),
        ]);

        $result = app(\App\Services\NotificationDispatcher::class)->dispatchDue();

        $this->assertSame(['sent' => 1, 'failed' => 0, 'deferred' => 0], $result);
        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'channel' => 'whatsapp',
            'status' => 'sent',
            'provider_reference' => 'wamid.test-123',
        ]);
        Http::assertSent(fn ($request) => $request['to'] === '34600111222' && $request['messaging_product'] === 'whatsapp');
    }

    public function test_owner_can_retry_a_failed_notification_but_tenant_cannot(): void
    {
        [$organization, $owner, $tenant] = $this->rentalSetup();
        $notification = Notification::create([
            'organization_id' => $organization->id,
            'user_id' => $tenant->id,
            'channel' => 'email',
            'payload' => ['property_code' => 'MAD-001', 'subject' => 'Renta pendiente', 'body' => 'Tu pago sigue pendiente.'],
            'status' => 'failed',
            'scheduled_at' => now()->subMinute(),
            'failed_at' => now(),
            'deduplication_key' => 'retry-notification-test',
        ]);

        $this->withToken($this->token($tenant))->postJson("/api/v1/notifications/{$notification->id}/retry")
            ->assertForbidden();

        $this->withToken($this->token($owner))->postJson("/api/v1/notifications/{$notification->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.failed_at', null);
        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'status' => 'queued', 'failed_at' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'notification.retry_requested', 'actor_id' => $owner->id, 'entity_id' => $notification->id]);
    }

    public function test_owner_can_send_a_channel_test_to_their_own_email(): void
    {
        [$organization, $owner, $tenant] = $this->rentalSetup();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.rentora.test']);
        Mail::fake();

        $this->withToken($this->token($tenant))->postJson('/api/v1/notifications/test', ['channel' => 'email'])
            ->assertForbidden();
        $this->withToken($this->token($owner))->postJson('/api/v1/notifications/test', ['channel' => 'email'])
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.payload.event', 'notification_channel_test')
            ->assertJsonPath('data.user.id', $owner->id);
        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'channel' => 'email',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'notification.test_sent', 'actor_id' => $owner->id]);
    }

    public function test_whatsapp_rent_reminder_uses_the_configured_meta_template_and_parameters(): void
    {
        [$organization, , $tenant] = $this->rentalSetup();
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'communication',
            'value' => ['whatsapp' => [
                'phone_number_id' => '123456',
                'access_token' => Crypt::encryptString('template-token'),
                'api_version' => 'v21.0',
                'use_templates' => true,
                'due_template_name' => 'rent_due_reminder',
                'overdue_template_name' => 'rent_overdue_reminder',
                'template_language' => 'es',
                'template_parameters' => ['inquilino', 'importe', 'dias_atraso'],
            ]],
        ]);
        $notification = Notification::create([
            'organization_id' => $organization->id,
            'user_id' => $tenant->id,
            'channel' => 'whatsapp',
            'payload' => [
                'event' => 'rent_due_reminder', 'tenant_name' => 'Ana', 'amount_label' => '750,00 EUR', 'days_overdue' => 0,
            ],
            'status' => 'queued',
            'scheduled_at' => now(),
            'deduplication_key' => 'whatsapp-template-test',
        ]);
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.template-test']]], 200)]);

        $this->assertSame('sent', app(\App\Services\NotificationDispatcher::class)->dispatch($notification));
        Http::assertSent(fn ($request) => $request['type'] === 'template'
            && $request['template']['name'] === 'rent_due_reminder'
            && $request['template']['language']['code'] === 'es'
            && $request['template']['components'][0]['parameters'][1]['text'] === '750,00 EUR');
    }

    private function rentalSetup(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'owner',
            'email' => 'owner-notifications@rentora.test', 'password' => 'ValidPassword!123',
        ]);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'tenant', 'phone' => '+34600111222',
            'email' => 'tenant-notifications@rentora.test', 'password' => 'ValidPassword!123',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id, 'owner_id' => $owner->id,
            'code' => 'MAD-001', 'name' => 'Piso Centro', 'type' => 'apartment', 'status' => 'rented',
            'address_line' => 'Calle Mayor 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'code' => 'CTR-001', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31',
            'monthly_rent_minor' => 100000, 'deposit_minor' => 100000, 'billing_day' => 18,
            'late_fee_type' => 'none', 'late_fee_value' => 0, 'tax_rate' => 0, 'currency' => 'EUR', 'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'organization_id' => $organization->id, 'lease_id' => $lease->id,
            'code' => 'REC-202608-TEST', 'period' => '2026-08-01', 'issued_at' => '2026-08-01', 'due_at' => '2026-08-18',
            'subtotal_minor' => 100000, 'tax_minor' => 0, 'late_fee_minor' => 0, 'total_minor' => 100000, 'balance_minor' => 100000,
            'currency' => 'EUR', 'status' => 'pending',
        ]);

        return [$organization, $owner, $tenant, $invoice];
    }

    private function token(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'ValidPassword!123',
        ])->assertOk()->json('access_token');
    }
}
