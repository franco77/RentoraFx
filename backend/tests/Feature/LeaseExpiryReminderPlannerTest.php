<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\LeaseExpiryReminderPlanner;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaseExpiryReminderPlannerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_expiring_lease_reminders_are_configurable_and_deduplicated(): void
    {
        Carbon::setTestNow('2026-08-01 10:00:00');
        [$organization, $owner, $tenant, $lease] = $this->setupLease();
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'notifications',
            'value' => [
                'email_enabled' => true, 'whatsapp_enabled' => true, 'monthly_limit' => 10,
                'lease_expiry_enabled' => true, 'lease_expiry_notice_days' => 30,
            ],
        ]);
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'templates',
            'value' => [
                'lease_expiry_subject' => 'Renovación de {{propiedad}}',
                'lease_expiry_email' => 'Hola {{destinatario}}, vence el {{fecha_vencimiento}}.',
                'lease_expiry_whatsapp' => 'Hola {{destinatario}}, quedan {{dias_restantes}} días.',
            ],
        ]);

        $planner = app(LeaseExpiryReminderPlanner::class);
        $this->assertSame(4, $planner->queueExpiryReminders('2026-08-01'));
        $this->assertSame(0, $planner->queueExpiryReminders('2026-08-01'));
        $this->assertDatabaseCount('notifications', 4);
        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $tenant->id,
            'channel' => 'email',
            'deduplication_key' => "lease-expiry:{$lease->id}:2026-08-31:{$tenant->id}",
        ]);
        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'channel' => 'whatsapp',
            'deduplication_key' => "lease-expiry:{$lease->id}:2026-08-31:{$owner->id}",
        ]);
        $this->assertSame('lease_expiry_reminder', Notification::query()->firstOrFail()->payload['event']);
        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $organization->id,
            'action' => 'notification.lease_expiry_queued',
            'actor_id' => null,
        ]);
    }

    private function setupLease(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Contratos', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'owner', 'phone' => '+34600111222',
        ]);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'tenant', 'phone' => '+34600333444',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id, 'owner_id' => $owner->id,
            'code' => 'MAD-EXP-001', 'name' => 'Piso de vencimiento', 'type' => 'apartment', 'status' => 'rented',
            'address_line' => 'Calle Mayor 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'code' => 'CTR-EXP-001', 'start_date' => '2025-09-01', 'end_date' => '2026-08-31',
            'monthly_rent_minor' => 100000, 'currency' => 'EUR', 'status' => 'active',
        ]);

        return [$organization, $owner, $tenant, $lease];
    }
}
