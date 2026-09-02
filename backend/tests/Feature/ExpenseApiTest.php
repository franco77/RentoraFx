<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_only_expenses_from_own_properties(): void
    {
        [$organization, $owner, $property] = $this->setupData();
        $token = $this->token($organization, $owner);
        $payload = [
            'property_id' => $property->id,
            'category' => 'maintenance',
            'description' => 'Revisión anual de caldera',
            'amount_minor' => 24500,
            'tax_minor' => 4250,
            'incurred_at' => '2026-08-30',
            'vendor' => 'Clima Centro',
            'deductible' => true,
        ];

        $expenseId = $this->withToken($token)->postJson('/api/v1/expenses', $payload)
            ->assertCreated()
            ->assertJsonPath('data.property.id', $property->id)
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.deductible', true)
            ->json('data.id');

        $this->withToken($token)->getJson('/api/v1/expenses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount_minor', 24500);

        $this->withToken($token)->putJson("/api/v1/expenses/{$expenseId}", [
            ...$payload,
            'description' => 'Revisión y reparación de caldera',
            'amount_minor' => 31200,
        ])->assertOk()
            ->assertJsonPath('data.description', 'Revisión y reparación de caldera')
            ->assertJsonPath('data.amount_minor', 31200);

        $this->withToken($token)->deleteJson("/api/v1/expenses/{$expenseId}")
            ->assertNoContent();

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.deleted', 'entity_id' => $expenseId]);
    }

    public function test_tenant_cannot_create_expenses(): void
    {
        [$organization, , $property] = $this->setupData();
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'password' => 'ValidPassword!123',
        ]);

        $this->withToken($this->token($organization, $tenant))->postJson('/api/v1/expenses', [
            'property_id' => $property->id,
            'category' => 'maintenance',
            'description' => 'Intento no autorizado',
            'amount_minor' => 1000,
            'incurred_at' => '2026-08-30',
            'deductible' => true,
        ])->assertForbidden();
    }

    private function setupData(): array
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
            'code' => 'MAD-EXP-001',
            'name' => 'Piso con gastos',
            'type' => 'apartment',
            'status' => 'available',
            'address_line' => 'Calle Mayor 1',
            'city' => 'Madrid',
            'country' => 'ES',
        ]);

        return [$organization, $owner, $property];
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
