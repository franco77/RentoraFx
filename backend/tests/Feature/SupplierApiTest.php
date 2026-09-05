<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Property;
use App\Models\Supplier;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_manage_suppliers_and_link_one_to_an_expense(): void
    {
        [$organization, $manager, $property] = $this->setupData();
        $token = $this->token($organization, $manager);
        $supplierId = $this->withToken($token)->postJson('/api/v1/suppliers', [
            'name' => 'Clima Centro', 'category' => 'Mantenimiento', 'contact_name' => 'Ana Ruiz',
            'email' => 'ana@climacentro.test', 'phone' => '+34 600 100 200', 'tax_id' => 'B12345678',
            'notes' => 'Atención en menos de 24 horas', 'active' => true,
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Clima Centro')
            ->assertJsonPath('data.active', true)
            ->json('data.id');

        $this->withToken($token)->getJson('/api/v1/suppliers')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'ana@climacentro.test');

        $this->withToken($token)->postJson('/api/v1/expenses', [
            'property_id' => $property->id, 'supplier_id' => $supplierId,
            'category' => 'maintenance', 'description' => 'Mantenimiento de caldera',
            'amount_minor' => 24500, 'incurred_at' => '2026-09-03', 'deductible' => true,
        ])->assertCreated()
            ->assertJsonPath('data.vendor', 'Clima Centro')
            ->assertJsonPath('data.supplier.id', $supplierId);

        $this->withToken($token)->putJson("/api/v1/suppliers/{$supplierId}", [
            'name' => 'Clima Centro', 'category' => 'Reparaciones', 'contact_name' => 'Ana Ruiz',
            'email' => 'ana@climacentro.test', 'phone' => '+34 600 100 200', 'tax_id' => 'B12345678',
            'notes' => null, 'active' => false,
        ])->assertOk()->assertJsonPath('data.active', false);

        $this->assertDatabaseHas('audit_logs', ['action' => 'supplier.created', 'entity_id' => $supplierId]);
        $this->assertDatabaseHas('expenses', ['supplier_id' => $supplierId, 'vendor' => 'Clima Centro']);
    }

    public function test_manager_can_assign_an_active_supplier_to_a_maintenance_ticket(): void
    {
        [$organization, $manager, $property] = $this->setupData();
        $supplier = Supplier::create(['organization_id' => $organization->id, 'name' => 'Electricidad Norte', 'phone' => '+34 600 555 444', 'email' => 'servicio@electricidad.test', 'active' => true]);
        $tenant = User::factory()->create(['organization_id' => $organization->id, 'role' => 'tenant']);
        $ticket = Ticket::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'code' => 'TK-SUP-001', 'type' => 'maintenance', 'subject' => 'Revisión eléctrica',
            'description' => 'Revisar cuadro eléctrico', 'priority' => 'medium', 'status' => 'open',
        ]);

        $this->withToken($this->token($organization, $manager))->patchJson("/api/v1/tickets/{$ticket->id}", [
            'type' => 'maintenance', 'status' => 'in_progress', 'priority' => 'high', 'supplier_id' => $supplier->id,
        ])->assertOk()
            ->assertJsonPath('data.supplier.id', $supplier->id)
            ->assertJsonPath('data.provider_name', 'Electricidad Norte')
            ->assertJsonPath('data.provider_phone', '+34 600 555 444');

        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'supplier_id' => $supplier->id, 'provider_name' => 'Electricidad Norte']);
    }

    public function test_tenant_cannot_read_or_create_suppliers(): void
    {
        [$organization] = $this->setupData();
        $tenant = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'tenant', 'password' => 'ValidPassword!123',
        ]);
        $token = $this->token($organization, $tenant);

        $this->withToken($token)->getJson('/api/v1/suppliers')->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/suppliers', ['name' => 'No autorizado', 'active' => true])->assertForbidden();
    }

    public function test_supplier_is_scoped_to_its_organization(): void
    {
        [$organization, $manager] = $this->setupData();
        $otherOrganization = Organization::create([
            'name' => 'Otra organización', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $foreignSupplier = Supplier::create(['organization_id' => $otherOrganization->id, 'name' => 'Proveedor externo', 'active' => true]);

        $this->withToken($this->token($organization, $manager))
            ->getJson("/api/v1/suppliers/{$foreignSupplier->id}")
            ->assertNotFound();
    }

    private function setupData(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $manager = User::factory()->create([
            'organization_id' => $organization->id, 'email' => 'manager@rentora.test', 'role' => 'admin', 'password' => 'ValidPassword!123',
        ]);
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'owner']);
        $property = Property::create([
            'organization_id' => $organization->id, 'owner_id' => $owner->id, 'code' => 'MAD-SUP-001', 'name' => 'Piso de proveedores',
            'type' => 'apartment', 'status' => 'available', 'address_line' => 'Calle Mayor 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);

        return [$organization, $manager, $property];
    }

    private function token(Organization $organization, User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');
    }
}
