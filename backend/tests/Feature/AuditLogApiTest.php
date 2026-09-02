<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_only_sees_sanitized_audit_entries_from_own_organization(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $otherOrganization = Organization::create([
            'name' => 'Other Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'owner',
            'password' => 'ValidPassword!123',
        ]);

        $this->insertLog($organization->id, $owner->id, 'property.updated', 'property');
        $this->insertLog($otherOrganization->id, null, 'settings.updated', 'organization');

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email, 'password' => 'ValidPassword!123',
        ])->assertOk()->json('access_token');

        $this->withToken($token)->getJson('/api/v1/audit-logs?per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'property.updated')
            ->assertJsonPath('data.0.actor.id', $owner->id)
            ->assertJsonPath('data.0.changed_fields.0', 'name')
            ->assertJsonMissingPath('data.0.before_data')
            ->assertJsonMissingPath('data.0.after_data');
    }

    public function test_tenant_cannot_read_audit_logs(): void
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'tenant',
            'password' => 'ValidPassword!123',
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $tenant->email, 'password' => 'ValidPassword!123',
        ])->assertOk()->json('access_token');

        $this->withToken($token)->getJson('/api/v1/audit-logs')->assertForbidden();
    }

    private function insertLog(string $organizationId, ?string $actorId, string $action, string $entityType): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) Str::uuid(),
            'ip_address' => '127.0.0.1',
            'before_data' => json_encode(['name' => 'Antes']),
            'after_data' => json_encode(['name' => 'Después']),
            'created_at' => now(),
        ]);
    }
}
