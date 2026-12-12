<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountProfileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_update_their_own_account_profile(): void
    {
        $organization = Organization::create(['name' => 'Rentora Perfil', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid']);
        $admin = User::factory()->create(['organization_id' => $organization->id, 'role' => 'admin', 'email' => 'admin@rentora.test', 'password' => 'ValidPassword!123']);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id])->assertOk()->json('access_token');

        $this->withToken($token)->patchJson('/api/v1/auth/me/account', [
            'name' => 'Administradora Rentora',
            'email' => 'perfil@rentora.test',
            'phone' => '+34 600 123 456',
            'avatar_data_url' => 'data:image/png;base64,dGVzdA==',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Administradora Rentora')
            ->assertJsonPath('data.email', 'perfil@rentora.test')
            ->assertJsonPath('data.phone', '+34 600 123 456')
            ->assertJsonPath('data.avatar_data_url', 'data:image/png;base64,dGVzdA==');

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'email' => 'perfil@rentora.test', 'avatar_data_url' => 'data:image/png;base64,dGVzdA==']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.profile_updated', 'entity_id' => $admin->id]);
    }
}
