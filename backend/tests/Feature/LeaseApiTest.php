<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaseApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_activate_contract_and_generate_monthly_rents(): void
    {
        [$organization, $owner, $property, $tenant] = $this->rentalSetup();
        $token = $this->token($organization, $owner);
        $start = now()->startOfMonth();
        $end = $start->copy()->addMonths(2)->endOfMonth();
        $payload = $this->payload($property, $tenant, $start->toDateString(), $end->toDateString());

        $created = $this->withToken($token)->postJson('/api/v1/contracts', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.invoice_count', 1)
            ->assertJsonPath('data.monthly_rent_minor', 100000)
            ->assertJsonPath('data.invoices.0.total_minor', 121000);

        $leaseId = $created->json('data.id');
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'status' => 'rented']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_lines', 1);

        $this->withToken($token)->postJson("/api/v1/contracts/{$leaseId}/generate-rents", [
            'through' => $end->toDateString(),
        ])->assertOk()
            ->assertJsonPath('generated', 2)
            ->assertJsonPath('data.invoice_count', 3);

        $this->withToken($token)->putJson("/api/v1/contracts/{$leaseId}", [
            ...$payload,
            'status' => 'terminated',
        ])->assertUnprocessable();
        $this->withToken($token)->putJson("/api/v1/contracts/{$leaseId}", [...$payload, 'status' => 'draft'])->assertUnprocessable();
        $this->withToken($token)->postJson("/api/v1/contracts/{$leaseId}/terminate", [
            'last_day' => now('Europe/Madrid')->toDateString(), 'reason' => 'Acuerdo entre las partes',
        ])->assertOk()->assertJsonPath('data.status', 'terminated');

        $this->assertDatabaseHas('properties', ['id' => $property->id, 'status' => 'available']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $leaseId, 'action' => 'lease.rents_generated']);
    }

    public function test_only_drafts_without_invoices_can_be_deleted(): void
    {
        [$organization, $owner, $property, $tenant] = $this->rentalSetup();
        $token = $this->token($organization, $owner);
        $start = now()->addMonth()->startOfMonth();
        $payload = $this->payload($property, $tenant, $start->toDateString(), $start->copy()->addYear()->subDay()->toDateString());
        $payload['status'] = 'draft';

        $leaseId = $this->withToken($token)->postJson('/api/v1/contracts', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.invoice_count', 0)
            ->json('data.id');

        $this->withToken($token)->deleteJson("/api/v1/contracts/{$leaseId}")
            ->assertNoContent();
        $this->assertDatabaseMissing('leases', ['id' => $leaseId]);
    }

    public function test_property_cannot_have_two_active_contracts(): void
    {
        [$organization, $owner, $property, $tenant] = $this->rentalSetup();
        $otherTenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'created_by' => $owner->id,
            'email' => 'other-tenant@rentora.test',
        ]);
        $token = $this->token($organization, $owner);
        $start = now()->startOfMonth();
        $this->withToken($token)->postJson('/api/v1/contracts', $this->payload($property, $tenant, $start->toDateString(), $start->copy()->addYear()->subDay()->toDateString()))
            ->assertCreated();

        $second = $this->payload($property, $otherTenant, $start->toDateString(), $start->copy()->addYear()->subDay()->toDateString());
        $second['code'] = 'CTR-002';
        $this->withToken($token)->postJson('/api/v1/contracts', $second)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'La propiedad ya tiene un contrato activo.');
    }

    public function test_owner_can_create_an_idempotent_renewal_draft(): void
    {
        [$organization, $owner, $property, $tenant] = $this->rentalSetup();
        $token = $this->token($organization, $owner);
        $start = now()->startOfMonth();
        $end = $start->copy()->addYear()->subDay();
        $originalId = $this->withToken($token)->postJson('/api/v1/contracts', $this->payload($property, $tenant, $start->toDateString(), $end->toDateString()))
            ->assertCreated()
            ->json('data.id');

        $renewal = $this->withToken($token)->postJson("/api/v1/contracts/{$originalId}/renewal-draft")
            ->assertCreated()
            ->assertJsonPath('data.code', 'CTR-001-R1')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('idempotent', false);
        $renewalId = $renewal->json('data.id');
        $this->assertDatabaseHas('leases', [
            'id' => $renewalId,
            'previous_lease_id' => $originalId,
            'start_date' => $end->copy()->addDay()->startOfDay()->toDateTimeString(),
            'end_date' => $end->copy()->addDay()->addYear()->subDay()->startOfDay()->toDateTimeString(),
            'status' => 'draft',
        ]);

        $this->withToken($token)->postJson("/api/v1/contracts/{$originalId}/renewal-draft")
            ->assertOk()
            ->assertJsonPath('data.id', $renewalId)
            ->assertJsonPath('idempotent', true);
        $this->assertDatabaseCount('leases', 2);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $renewalId, 'action' => 'lease.renewal_draft_created']);

        $this->withToken($this->token($organization, $tenant))
            ->postJson("/api/v1/contracts/{$originalId}/renewal-draft")
            ->assertForbidden();
    }

    public function test_owner_can_activate_a_started_renewal_and_close_the_previous_contract(): void
    {
        [$organization, $owner, $property, $tenant] = $this->rentalSetup();
        $today = now()->startOfDay();
        $previous = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'code' => 'CTR-ANTERIOR', 'start_date' => $today->copy()->subYear(), 'end_date' => $today->copy()->subDay(),
            'monthly_rent_minor' => 100000, 'deposit_minor' => 100000, 'billing_day' => 5,
            'late_fee_type' => 'none', 'late_fee_value' => 0, 'tax_rate' => 0, 'currency' => 'EUR', 'status' => 'active',
        ]);
        $renewal = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'previous_lease_id' => $previous->id, 'code' => 'CTR-ANTERIOR-R1', 'start_date' => $today,
            'end_date' => $today->copy()->addYear()->subDay(), 'monthly_rent_minor' => 110000, 'deposit_minor' => 100000,
            'billing_day' => 5, 'late_fee_type' => 'none', 'late_fee_value' => 0, 'tax_rate' => 0, 'currency' => 'EUR', 'status' => 'draft',
        ]);
        $property->update(['status' => 'rented']);

        $this->withToken($this->token($organization, $owner))
            ->postJson("/api/v1/contracts/{$renewal->id}/activate-renewal")
            ->assertOk()
            ->assertJsonPath('data.id', $renewal->id)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('generated', 1);

        $this->assertDatabaseHas('leases', ['id' => $previous->id, 'status' => 'terminated']);
        $this->assertDatabaseHas('leases', ['id' => $renewal->id, 'status' => 'active']);
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'status' => 'rented']);
        $this->assertDatabaseHas('invoices', ['lease_id' => $renewal->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $renewal->id, 'action' => 'lease.renewal_activated']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $previous->id, 'action' => 'lease.renewal_replaced']);
    }

    private function rentalSetup(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Test',
            'country' => 'ES',
            'currency' => 'EUR',
            'locale' => 'es-ES',
            'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create([
            'organization_id' => $organization->id,
            'email' => 'owner@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'owner',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'code' => 'MAD-001',
            'name' => 'Piso Centro',
            'type' => 'apartment',
            'status' => 'available',
            'address_line' => 'Calle Mayor 1',
            'city' => 'Madrid',
            'country' => 'ES',
        ]);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'created_by' => $owner->id,
            'email' => 'tenant@rentora.test',
            'password' => 'ValidPassword!123',
        ]);

        return [$organization, $owner, $property, $tenant];
    }

    private function payload(Property $property, User $tenant, string $start, string $end): array
    {
        return [
            'code' => 'CTR-001',
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'start_date' => $start,
            'end_date' => $end,
            'monthly_rent_minor' => 100000,
            'deposit_minor' => 100000,
            'billing_day' => 5,
            'late_fee_type' => 'percentage',
            'late_fee_value' => 5,
            'tax_rate' => 21,
            'currency' => 'EUR',
            'terms' => ['notice_days' => 30],
            'status' => 'active',
        ];
    }

    private function token(Organization $organization, User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'ValidPassword!123',
            'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');
    }
}
