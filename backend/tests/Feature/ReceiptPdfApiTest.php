<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ReceiptPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class ReceiptPdfApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_can_download_a_branded_receipt_only_for_an_own_invoice(): void
    {
        [$organization, $tenant, $invoice] = $this->setupInvoice();
        $otherTenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'password' => 'ValidPassword!123',
        ]);
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'appearance',
            'value' => ['accent' => '#2354d8'],
        ]);

        $response = $this->withToken($this->token($organization, $tenant))
            ->get("/api/v1/invoices/{$invoice->id}/receipt.pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertGreaterThan(5000, strlen($content));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'invoice.receipt_downloaded',
            'entity_id' => $invoice->id,
            'actor_id' => $tenant->id,
        ]);

        $this->withToken($this->token($organization, $otherTenant))
            ->getJson("/api/v1/invoices/{$invoice->id}/receipt.pdf")
            ->assertNotFound();
    }

    public function test_receipt_explains_cancelled_and_overpaid_invoices(): void
    {
        [$organization, , $invoice] = $this->setupInvoice();
        $html = '';
        View::creator('pdf.receipt', function ($view) use (&$html) {
            $html = view()->file(resource_path('views/pdf/receipt.blade.php'), $view->getData())->render();
        });
        $render = fn () => app(ReceiptPdfService::class)->render($invoice->fresh(), $organization);

        $render();
        $this->assertStringContainsString('El plazo de pago venció el 05/09/2026. Queda un saldo de 1.512,50 EUR.', $html);
        $this->assertStringNotContainsString('a devolver', $html);

        $invoice->update(['status' => 'cancelled', 'subtotal_minor' => 0, 'tax_minor' => 0, 'total_minor' => 0, 'balance_minor' => 0]);
        $render();
        $this->assertStringContainsString('Este recibo está anulado', $html);
        $this->assertStringNotContainsString('completamente pagado', $html);

        // Pagado entero y rebajado después con una nota de crédito.
        $invoice->update(['status' => 'paid', 'total_minor' => 100000]);
        Payment::create(['organization_id' => $organization->id, 'invoice_id' => $invoice->id, 'amount_minor' => 151250, 'currency' => 'EUR', 'method' => 'cash', 'status' => 'succeeded', 'paid_at' => '2026-09-03 10:00:00']);
        $render();
        $this->assertMatchesRegularExpression('/Pagado de más, a devolver.*512,50 EUR/', $html);
    }

    private function setupInvoice(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Patrimonial',
            'country' => 'ES',
            'currency' => 'EUR',
            'locale' => 'es-ES',
            'timezone' => 'Europe/Madrid',
            'phone' => '+34 910 000 000',
            'address' => 'Calle Gran Via 10, Madrid',
        ]);
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'owner']);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'tenant',
            'password' => 'ValidPassword!123',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'code' => 'MAD-REC-001',
            'name' => 'Apartamento Centro',
            'type' => 'apartment',
            'status' => 'rented',
            'address_line' => 'Calle Mayor 12',
            'city' => 'Madrid',
            'region' => 'Madrid',
            'postal_code' => '28013',
            'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'code' => 'CTR-REC-001',
            'start_date' => '2026-09-01',
            'end_date' => '2027-08-31',
            'monthly_rent_minor' => 125000,
            'deposit_minor' => 125000,
            'billing_day' => 5,
            'tax_rate' => 21,
            'currency' => 'EUR',
            'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'organization_id' => $organization->id,
            'lease_id' => $lease->id,
            'code' => 'REC-202609-TEST001',
            'period' => '2026-09-01',
            'issued_at' => '2026-09-01',
            'due_at' => '2026-09-05',
            'subtotal_minor' => 125000,
            'tax_minor' => 26250,
            'late_fee_minor' => 0,
            'total_minor' => 151250,
            'balance_minor' => 151250,
            'currency' => 'EUR',
            'status' => 'overdue',
            'fiscal_snapshot' => ['tax_rate' => 21],
        ]);

        return [$organization, $tenant, $invoice];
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
