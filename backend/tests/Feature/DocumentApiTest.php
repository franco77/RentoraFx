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

class DocumentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_upload_and_tenant_can_only_access_own_contract_documents(): void
    {
        Storage::fake('local');
        [$organization, $owner, $tenant, $lease] = $this->setupLease();
        $otherTenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'password' => 'ValidPassword!123',
        ]);

        $document = $this->withToken($this->token($organization, $owner))
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->create('contrato-firmado.pdf', 40, 'application/pdf'),
                'type' => 'contract',
                'lease_id' => $lease->id,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.lease.id', $lease->id)
            ->assertJsonPath('data.tenant.id', $tenant->id)
            ->json('data');

        $this->withToken($this->token($organization, $tenant))
            ->getJson('/api/v1/documents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'contrato-firmado.pdf');

        $this->withToken($this->token($organization, $tenant))
            ->get("/api/v1/documents/{$document['id']}/download")
            ->assertOk()
            ->assertDownload('contrato-firmado.pdf');

        $this->withToken($this->token($organization, $otherTenant))
            ->getJson("/api/v1/documents/{$document['id']}/download")
            ->assertNotFound();

        $this->withToken($this->token($organization, $tenant))
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->create('no-autorizado.pdf', 10, 'application/pdf'),
                'type' => 'contract',
                'lease_id' => $lease->id,
            ], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->withToken($this->token($organization, $owner))
            ->deleteJson("/api/v1/documents/{$document['id']}")
            ->assertNoContent();

        $this->assertDatabaseMissing('documents', ['id' => $document['id']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.deleted', 'entity_id' => $document['id']]);
    }

    private function setupLease(): array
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
            'email' => 'owner-docs@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'owner',
        ]);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'email' => 'tenant-docs@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'tenant',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'code' => 'MAD-DOC-001',
            'name' => 'Piso Documentado',
            'type' => 'apartment',
            'status' => 'rented',
            'address_line' => 'Calle Mayor 1',
            'city' => 'Madrid',
            'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'code' => 'CTR-DOC-001',
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->addYear(),
            'monthly_rent_minor' => 100000,
            'currency' => 'EUR',
            'status' => 'active',
        ]);

        return [$organization, $owner, $tenant, $lease];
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
