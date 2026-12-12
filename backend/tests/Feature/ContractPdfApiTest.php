<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Services\ContractPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractPdfApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_can_download_only_own_contract_pdf(): void
    {
        [$organization, $tenant, $lease] = $this->setupLease();
        $otherTenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'password' => 'ValidPassword!123',
        ]);

        $response = $this->withToken($this->token($organization, $tenant))
            ->get("/api/v1/contracts/{$lease->id}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertGreaterThan(5000, strlen($content));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lease.pdf_downloaded',
            'entity_id' => $lease->id,
            'actor_id' => $tenant->id,
        ]);

        $this->withToken($this->token($organization, $otherTenant))
            ->getJson("/api/v1/contracts/{$lease->id}/pdf")
            ->assertNotFound();
    }

    public function test_basic_contract_stays_compact(): void
    {
        [$organization, , $lease] = $this->setupLease();

        foreach (['compact' => 1, 'professional' => 2] as $format => $pages) {
            $pdf = app(ContractPdfService::class)->render($lease, $organization, ['documents' => ['contract_format' => $format]]);

            $this->assertSame($pages, $pdf->getDomPDF()->getCanvas()->get_page_count(), $format);
        }
    }

    private function setupLease(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Patrimonial',
            'country' => 'ES',
            'currency' => 'EUR',
            'locale' => 'es-ES',
            'timezone' => 'Europe/Madrid',
            'phone' => '+34 910 000 000',
            'address' => 'Calle Gran Vía 10, Madrid',
        ]);
        $owner = User::factory()->create([
            'organization_id' => $organization->id,
            'email' => 'owner-pdf@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'owner',
        ]);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'email' => 'tenant-pdf@rentora.test',
            'password' => 'ValidPassword!123',
            'role' => 'tenant',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'code' => 'MAD-PDF-001',
            'name' => 'Apartamento Gran Vía',
            'type' => 'apartment',
            'status' => 'rented',
            'address_line' => 'Calle Gran Vía 25, 3º B',
            'city' => 'Madrid',
            'region' => 'Madrid',
            'postal_code' => '28013',
            'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'code' => 'CTR-PDF-001',
            'start_date' => '2026-09-01',
            'end_date' => '2027-08-31',
            'monthly_rent_minor' => 125000,
            'deposit_minor' => 125000,
            'billing_day' => 5,
            'tax_rate' => 0,
            'currency' => 'EUR',
            'terms' => ['notice_days' => 30, 'conditions' => 'No se permite fumar en el interior de la vivienda.'],
            'status' => 'active',
        ]);

        return [$organization, $tenant, $lease];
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
