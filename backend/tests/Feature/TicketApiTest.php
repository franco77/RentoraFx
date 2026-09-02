<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_messages_and_internal_notes_follow_role_visibility(): void
    {
        [$organization, $owner, $tenant, $property] = $this->setupTicketData();
        $ownerToken = $this->token($organization, $owner);
        $tenantToken = $this->token($organization, $tenant);

        $ticketId = $this->withToken($ownerToken)->postJson('/api/v1/tickets', [
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'type' => 'maintenance',
            'subject' => 'Fuga en el fregadero',
            'description' => 'Hay una fuga de agua bajo el fregadero de la cocina.',
            'priority' => 'high',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'high')
            ->json('data.id');

        $this->withToken($tenantToken)->postJson("/api/v1/tickets/{$ticketId}/messages", [
            'body' => 'La fuga continúa después de cerrar la llave de paso.',
        ])->assertCreated()
            ->assertJsonPath('data.internal', false);

        $this->withToken($ownerToken)->postJson("/api/v1/tickets/{$ticketId}/messages", [
            'body' => 'Nota privada para el proveedor.',
            'internal' => true,
        ])->assertCreated()
            ->assertJsonPath('data.internal', true);

        $this->withToken($tenantToken)->getJson("/api/v1/tickets/{$ticketId}")
            ->assertOk()
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonMissing(['body' => 'Nota privada para el proveedor.']);

        $this->withToken($ownerToken)->patchJson("/api/v1/tickets/{$ticketId}", [
            'status' => 'in_progress',
            'priority' => 'urgent',
        ])->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.priority', 'urgent');

        $this->withToken($ownerToken)->patchJson("/api/v1/tickets/{$ticketId}", [
            'status' => 'closed',
            'priority' => 'urgent',
            'provider_name' => 'Fontanería Central',
            'provider_phone' => '+34 600 123 456',
            'provider_email' => 'avisos@fontaneriacentral.test',
            'budget_minor' => 15000,
            'actual_cost_minor' => 14250,
            'resolution_notes' => 'Se sustituyó la llave de paso y se comprobó la instalación.',
            'create_expense' => true,
        ])->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.provider_name', 'Fontanería Central')
            ->assertJsonPath('data.expense.amount_minor', 14250);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticketId,
            'budget_minor' => 15000,
            'actual_cost_minor' => 14250,
            'provider_name' => 'Fontanería Central',
        ]);
        $this->assertDatabaseHas('expenses', [
            'ticket_id' => $ticketId,
            'amount_minor' => 14250,
            'vendor' => 'Fontanería Central',
        ]);

        Storage::fake('local');
        $this->withToken($ownerToken)->post('/api/v1/documents', [
            'file' => UploadedFile::fake()->image('reparacion.jpg'),
            'type' => 'maintenance',
            'ticket_id' => $ticketId,
        ])->assertCreated()
            ->assertJsonPath('data.ticket.code', $this->withToken($ownerToken)->getJson("/api/v1/tickets/{$ticketId}")->json('data.code'));

        $this->withToken($tenantToken)->patchJson("/api/v1/tickets/{$ticketId}", [
            'status' => 'resolved',
            'priority' => 'low',
        ])->assertForbidden();

        $this->assertDatabaseHas('audit_logs', ['entity_id' => $ticketId, 'action' => 'ticket.message_created']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $ticketId, 'action' => 'ticket.updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.created_from_ticket']);
    }

    private function setupTicketData(): array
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
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'email' => 'tenant@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'tenant',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'code' => 'MAD-001',
            'name' => 'Piso Centro',
            'type' => 'apartment',
            'status' => 'rented',
            'address_line' => 'Calle Mayor 1',
            'city' => 'Madrid',
            'country' => 'ES',
        ]);
        Lease::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'code' => 'CTR-001',
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->addYear(),
            'monthly_rent_minor' => 100000,
            'currency' => 'EUR',
            'status' => 'active',
        ]);

        return [$organization, $owner, $tenant, $property];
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
