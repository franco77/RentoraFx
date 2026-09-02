<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_login_and_manage_own_properties(): void
    {
        [$organization, $owner] = $this->owner();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'ValidPassword!123',
            'organization_id' => $organization->id,
        ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'user']);

        $token = $login->json('access_token');
        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.id', $owner->id);

        $this->withToken($token)->postJson('/api/v1/properties', [
            'code' => 'MAD-001',
            'name' => 'Apartamento Centro',
            'type' => 'apartment',
            'status' => 'available',
            'address_line' => 'Calle Mayor 1',
            'city' => 'Madrid',
            'country' => 'ES',
            'bedrooms' => 2,
            'bathrooms' => 1,
            'features' => ['ascensor'],
        ])->assertCreated()->assertJsonPath('data.owner_id', $owner->id);

        $this->assertDatabaseHas('properties', ['organization_id' => $organization->id, 'code' => 'MAD-001']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'action' => 'property.created']);
    }

    public function test_owner_cannot_see_another_owners_property(): void
    {
        [$organization, $owner] = $this->owner();
        $otherOwner = User::factory()->create(['organization_id' => $organization->id]);
        Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $otherOwner->id,
            'code' => 'MAD-PRIVATE',
            'name' => 'Privada',
            'type' => 'house',
            'status' => 'available',
            'address_line' => 'Calle Privada 2',
            'city' => 'Madrid',
            'country' => 'ES',
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'ValidPassword!123',
            'organization_id' => $organization->id,
        ])->json('access_token');

        $this->withToken($token)->getJson('/api/v1/properties')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_owner_can_update_and_soft_delete_a_property(): void
    {
        [$organization, $owner] = $this->owner();
        $property = Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'code' => 'MAD-EDIT',
            'name' => 'Propiedad original',
            'type' => 'apartment',
            'status' => 'available',
            'address_line' => 'Calle Original 1',
            'city' => 'Madrid',
            'country' => 'ES',
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'ValidPassword!123',
            'organization_id' => $organization->id,
        ])->json('access_token');

        $this->withToken($token)->putJson("/api/v1/properties/{$property->id}", [
            'code' => 'MAD-EDIT',
            'name' => 'Propiedad actualizada',
            'type' => 'apartment',
            'status' => 'maintenance',
            'address_line' => 'Calle Actualizada 2',
            'city' => 'Madrid',
            'country' => 'ES',
            'bedrooms' => 3,
            'bathrooms' => 2,
            'features' => ['ascensor', 'terraza'],
        ])->assertOk()
            ->assertJsonPath('data.name', 'Propiedad actualizada')
            ->assertJsonPath('data.status', 'maintenance');

        $this->withToken($token)->deleteJson("/api/v1/properties/{$property->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('properties', ['id' => $property->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $property->id, 'action' => 'property.updated']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $property->id, 'action' => 'property.deleted']);
    }

    public function test_tenant_can_update_own_contact_profile(): void
    {
        [$organization, $owner] = $this->owner();
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'email' => 'tenant@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'tenant',
        ]);
        $tenantToken = $this->postJson('/api/v1/auth/login', [
            'email' => $tenant->email,
            'password' => 'ValidPassword!123',
            'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');

        $this->withToken($tenantToken)->patchJson('/api/v1/auth/me/profile', [
            'name' => 'Inquilino Actualizado',
            'phone' => '+34 600 456 789',
            'preferred_channel' => 'whatsapp',
            'emergency_contact' => ['name' => 'Ana Emergencia', 'phone' => '+34 600 987 654'],
        ])->assertOk()
            ->assertJsonPath('data.name', 'Inquilino Actualizado')
            ->assertJsonPath('data.tenant_profile.preferred_channel', 'whatsapp')
            ->assertJsonPath('data.tenant_profile.emergency_contact.name', 'Ana Emergencia');

        $this->assertDatabaseHas('users', ['id' => $tenant->id, 'phone' => '+34 600 456 789']);
        $this->assertDatabaseHas('tenant_profiles', ['user_id' => $tenant->id, 'preferred_channel' => 'whatsapp']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $tenant->id, 'action' => 'tenant.profile_updated']);

        $this->withToken($tenantToken)->patchJson('/api/v1/auth/me/password', [
            'current_password' => 'ValidPassword!123',
            'password' => 'UnaNuevaClave!456',
            'password_confirmation' => 'UnaNuevaClave!456',
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $tenant->id, 'action' => 'auth.password_changed']);
        $this->postJson('/api/v1/auth/login', [
            'email' => $tenant->email, 'password' => 'UnaNuevaClave!456', 'organization_id' => $organization->id,
        ])->assertOk();

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'ValidPassword!123',
            'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');
        $this->withToken($ownerToken)->patchJson('/api/v1/auth/me/profile', [
            'name' => 'No permitido',
            'preferred_channel' => 'email',
        ])->assertForbidden();
    }

    private function owner(): array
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

        return [$organization, $owner];
    }
}
