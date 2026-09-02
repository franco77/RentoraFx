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
