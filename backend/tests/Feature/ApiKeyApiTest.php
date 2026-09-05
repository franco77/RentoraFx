<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiKeyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_create_use_and_revoke_a_read_only_api_key(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $admin = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'admin', 'password' => 'ValidPassword!123',
        ]);
        $jwt = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');

        $created = $this->withToken($jwt)->postJson('/api/v1/api-keys', [
            'name' => 'Aplicación móvil', 'scope' => 'read',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Aplicación móvil')
            ->assertJsonPath('data.scope', 'read')
            ->json('data');
        $token = $created['token'];
        $this->assertStringStartsWith('rnt_live_', $token);
        $this->assertDatabaseMissing('api_keys', ['token_hash' => $token]);

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/properties')->assertOk();
        $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/v1/properties', [
            'code' => 'API-001', 'name' => 'No debe crearse', 'type' => 'apartment', 'status' => 'available',
            'address_line' => 'Calle API 1', 'city' => 'Madrid', 'country' => 'ES',
        ])->assertForbidden()->assertJsonPath('message', 'Esta clave API solo permite lectura.');

        $this->withToken($jwt)->deleteJson('/api/v1/api-keys/'.$created['id'])->assertOk();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/properties')->assertUnauthorized();
    }

    public function test_only_administrators_can_manage_api_keys(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'owner', 'password' => 'ValidPassword!123',
        ]);
        $jwt = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');

        $this->withToken($jwt)->postJson('/api/v1/api-keys', ['name' => 'No permitido', 'scope' => 'read'])
            ->assertForbidden();
    }
}
