<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_download_a_scoped_financial_csv_report(): void
    {
        [$organization, $owner, $tenant, $property] = $this->setupData();
        $response = $this->withToken($this->token($organization, $owner))
            ->get('/api/v1/reports/financial.csv?from=2026-08-01&to=2026-08-31');

        $response->assertOk()
            ->assertDownload('reporte-financiero-2026-08-01-a-2026-08-31.csv');
        $csv = $response->streamedContent();
        $this->assertStringContainsString('"Ingresos cobrados";125000;EUR', $csv);
        $this->assertStringContainsString('"Gastos registrados";24500;EUR', $csv);
        $this->assertStringContainsString("MAD-REP-001;\"{$property->name}\";125000;24500;100500;EUR", $csv);
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $organization->id, 'actor_id' => $owner->id, 'action' => 'report.financial_exported']);

        $supplier = Supplier::create(['organization_id' => $organization->id, 'name' => 'Clima Reportes', 'active' => true]);
        Expense::query()->where('organization_id', $organization->id)->where('category', 'maintenance')->update(['supplier_id' => $supplier->id, 'vendor' => 'Clima Reportes']);
        Expense::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'category' => 'repair',
            'description' => 'Reparación no incluida', 'amount_minor' => 9000, 'currency' => 'EUR', 'incurred_at' => '2026-08-12',
        ]);
        $filtered = $this->withToken($this->token($organization, $owner))
            ->get("/api/v1/reports/financial.csv?from=2026-08-01&to=2026-08-31&expense_category=maintenance&supplier_id={$supplier->id}");
        $filtered->assertOk();
        $filteredCsv = $filtered->streamedContent();
        $this->assertStringContainsString('"Gastos registrados";24500;EUR', $filteredCsv);
        $this->assertStringContainsString('Clima Reportes', $filteredCsv);
        $this->assertStringNotContainsString('Reparación no incluida', $filteredCsv);

        $this->withToken($this->token($organization, $tenant))
            ->get('/api/v1/reports/financial.csv')
            ->assertForbidden();
    }

    private function setupData(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Reportes', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'owner',
            'email' => 'owner-report@rentora.test', 'password' => 'ValidPassword!123',
        ]);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'tenant',
            'email' => 'tenant-report@rentora.test', 'password' => 'ValidPassword!123',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id, 'owner_id' => $owner->id,
            'code' => 'MAD-REP-001', 'name' => 'Piso de reportes', 'type' => 'apartment', 'status' => 'rented',
            'address_line' => 'Calle Mayor 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'code' => 'CTR-REP-001', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31',
            'monthly_rent_minor' => 125000, 'currency' => 'EUR', 'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'organization_id' => $organization->id, 'lease_id' => $lease->id,
            'code' => 'REC-REP-001', 'period' => '2026-08-01', 'issued_at' => '2026-08-01', 'due_at' => '2026-08-05',
            'subtotal_minor' => 125000, 'total_minor' => 125000, 'balance_minor' => 0,
            'currency' => 'EUR', 'status' => 'paid',
        ]);
        Payment::create([
            'organization_id' => $organization->id, 'invoice_id' => $invoice->id, 'amount_minor' => 125000,
            'currency' => 'EUR', 'paid_at' => '2026-08-05 09:00:00', 'method' => 'bank_transfer', 'status' => 'confirmed',
        ]);
        Expense::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'category' => 'maintenance',
            'description' => 'Revisión de caldera', 'amount_minor' => 24500, 'currency' => 'EUR', 'incurred_at' => '2026-08-10',
        ]);

        return [$organization, $owner, $tenant, $property];
    }

    private function token(Organization $organization, User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');
    }
}
