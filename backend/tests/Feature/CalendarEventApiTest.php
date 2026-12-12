<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarEventApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_schedule_an_event_for_a_tenant_and_the_tenant_can_only_read_it(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Calendar Test', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'owner', 'password' => 'ValidPassword!123']);
        $tenant = User::factory()->create(['organization_id' => $organization->id, 'role' => 'tenant', 'created_by' => $owner->id, 'password' => 'ValidPassword!123']);
        $property = Property::create([
            'organization_id' => $organization->id, 'owner_id' => $owner->id, 'code' => 'CAL-001', 'name' => 'Piso calendario', 'type' => 'apartment', 'status' => 'rented', 'address_line' => 'Calle Agenda 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);

        $ownerToken = $this->token($organization, $owner);
        $eventId = $this->withToken($ownerToken)->postJson('/api/v1/calendar-events', [
            'title' => 'Inspección anual',
            'type' => 'inspection',
            'visibility' => 'tenant',
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'starts_at' => '2026-10-14T09:00:00+02:00',
            'all_day' => false,
        ])->assertCreated()->assertJsonPath('data.title', 'Inspección anual')->json('data.id');

        $tenantToken = $this->token($organization, $tenant);
        $this->withToken($tenantToken)->getJson('/api/v1/calendar-events?from=2026-10-01&to=2026-10-31')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $eventId);

        $this->withToken($tenantToken)->postJson('/api/v1/calendar-events', [
            'title' => 'No permitido', 'starts_at' => '2026-10-15T09:00:00+02:00',
        ])->assertForbidden();
    }

    private function token(Organization $organization, User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');
    }
}
