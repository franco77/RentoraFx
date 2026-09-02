<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_update_and_soft_delete_a_tenant(): void
    {
        [$organization, $owner] = $this->owner();
        $token = $this->token($organization, $owner);

        $created = $this->withToken($token)->postJson('/api/v1/tenants', [
            'name' => 'Lucia Perez',
            'email' => 'LUCIA@EXAMPLE.TEST',
            'phone' => '+34 600 100 200',
            'status' => 'active',
            'password' => 'Tenant1234',
            'document_type' => 'DNI',
            'document_number' => '12345678',
            'preferred_channel' => 'whatsapp',
            'emergency_contact' => ['name' => 'Mario Perez', 'phone' => '+34 600 300 400'],
            'notes' => 'Prefiere contacto por la tarde.',
        ])->assertCreated()
            ->assertJsonPath('data.email', 'lucia@example.test')
            ->assertJsonPath('data.profile.document_number_masked', '••••5678')
            ->assertJsonPath('data.profile.preferred_channel', 'whatsapp');

        $tenantId = $created->json('data.id');
        $encryptedDocument = $this->getConnection()->table('tenant_profiles')
            ->where('user_id', $tenantId)
            ->value('document_number_encrypted');
        $this->assertNotSame('12345678', $encryptedDocument);

        $this->withToken($token)->putJson("/api/v1/tenants/{$tenantId}", [
            'name' => 'Lucia Perez Gomez',
            'email' => 'lucia@example.test',
            'phone' => '+34 600 100 201',
            'status' => 'inactive',
            'preferred_channel' => 'email',
            'document_type' => 'DNI',
            'notes' => 'Perfil actualizado.',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Lucia Perez Gomez')
            ->assertJsonPath('data.profile.document_number_masked', '••••5678');

        $this->withToken($token)->deleteJson("/api/v1/tenants/{$tenantId}")
            ->assertNoContent();

        $this->assertSoftDeleted('users', ['id' => $tenantId]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $tenantId, 'action' => 'tenant.created']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $tenantId, 'action' => 'tenant.updated']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $tenantId, 'action' => 'tenant.deleted']);
    }

    public function test_owner_cannot_delete_a_tenant_with_an_active_lease(): void
    {
        [$organization, $owner] = $this->owner();
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'email' => 'tenant@rentora.test',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'code' => 'MAD-LEASED',
            'name' => 'Piso alquilado',
            'type' => 'apartment',
            'status' => 'rented',
            'address_line' => 'Calle Mayor 20',
            'city' => 'Madrid',
            'country' => 'ES',
        ]);
        Lease::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'code' => 'CTR-001',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'monthly_rent_minor' => 120000,
            'currency' => 'EUR',
            'status' => 'active',
        ]);

        $this->withToken($this->token($organization, $owner))
            ->deleteJson("/api/v1/tenants/{$tenant->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'No se puede eliminar un inquilino con contratos activos.');

        $this->assertDatabaseHas('users', ['id' => $tenant->id, 'deleted_at' => null]);
    }

    public function test_tenant_records_are_isolated_by_organization(): void
    {
        [$organization, $owner] = $this->owner();
        $otherOrganization = $this->organization('Otra empresa');
        $foreignTenant = User::factory()->create([
            'organization_id' => $otherOrganization->id,
            'role' => 'tenant',
            'email' => 'foreign@rentora.test',
        ]);

        $this->withToken($this->token($organization, $owner))
            ->getJson("/api/v1/tenants/{$foreignTenant->id}")
            ->assertNotFound();
    }

    public function test_tenant_cannot_manage_other_tenants(): void
    {
        $organization = $this->organization();
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'email' => 'tenant@rentora.test',
            'password' => 'ValidPassword!123',
        ]);

        $this->withToken($this->token($organization, $tenant))->postJson('/api/v1/tenants', [
            'name' => 'Otro inquilino',
            'email' => 'other@example.test',
            'status' => 'active',
            'password' => 'Tenant1234',
            'preferred_channel' => 'email',
        ])->assertForbidden();
    }

    private function owner(): array
    {
        $organization = $this->organization();
        $owner = User::factory()->create([
            'organization_id' => $organization->id,
            'email' => 'owner@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'owner',
        ]);

        return [$organization, $owner];
    }

    private function organization(string $name = 'Rentora Test'): Organization
    {
        return Organization::create([
            'name' => $name,
            'country' => 'ES',
            'currency' => 'EUR',
            'locale' => 'es-ES',
            'timezone' => 'Europe/Madrid',
        ]);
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
