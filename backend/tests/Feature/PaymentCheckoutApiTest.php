<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\PaymentCheckoutSession;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentCheckoutApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_can_start_a_stripe_checkout_for_own_open_invoice(): void
    {
        [$organization, $tenant, $invoice] = $this->invoiceForTenant();
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'payments',
            'value' => ['methods' => ['card'], 'gateways' => ['stripe' => [
                'enabled' => true, 'publishable_key' => 'pk_test_example', 'secret_key' => Crypt::encryptString('sk_test_example'), 'webhook_secret' => Crypt::encryptString('whsec_example'),
            ]]],
        ]);
        Http::fake([
            'api.stripe.com/*' => Http::response(['id' => 'cs_test_rentora', 'url' => 'https://checkout.stripe.test/session'], 200),
        ]);

        $this->withToken($this->token($organization, $tenant))->postJson('/api/v1/payments/checkout', [
            'invoice_id' => $invoice->id, 'gateway' => 'stripe',
        ])->assertCreated()
            ->assertJsonPath('data.gateway', 'stripe')
            ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.test/session');

        $this->assertDatabaseHas('payment_checkout_sessions', [
            'invoice_id' => $invoice->id, 'gateway' => 'stripe', 'provider_reference' => 'cs_test_rentora', 'status' => 'pending',
        ]);
    }

    public function test_tenant_cannot_start_a_checkout_for_another_tenants_invoice(): void
    {
        [$organization, $tenant, $invoice] = $this->invoiceForTenant();
        $otherTenant = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'tenant', 'password' => 'ValidPassword!123',
        ]);

        $this->withToken($this->token($organization, $otherTenant))->postJson('/api/v1/payments/checkout', [
            'invoice_id' => $invoice->id, 'gateway' => 'stripe',
        ])->assertNotFound();
        $this->assertDatabaseCount('payment_checkout_sessions', 0);
    }

    public function test_signed_stripe_webhook_marks_the_invoice_paid_only_once(): void
    {
        [$organization, $tenant, $invoice] = $this->invoiceForTenant();
        $webhookSecret = 'whsec_rentora_test';
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'payments',
            'value' => ['methods' => ['card'], 'gateways' => ['stripe' => [
                'enabled' => true, 'publishable_key' => 'pk_test_example', 'secret_key' => Crypt::encryptString('sk_test_example'), 'webhook_secret' => Crypt::encryptString($webhookSecret),
            ]]],
        ]);
        $checkout = PaymentCheckoutSession::create([
            'organization_id' => $organization->id, 'invoice_id' => $invoice->id, 'initiated_by' => $tenant->id,
            'gateway' => 'stripe', 'provider_reference' => 'cs_test_rentora', 'checkout_url' => 'https://checkout.stripe.test/session',
            'amount_minor' => 100000, 'currency' => 'EUR', 'status' => 'pending',
        ]);
        $payload = json_encode([
            'id' => 'evt_rentora_paid', 'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_rentora', 'payment_intent' => 'pi_rentora_paid', 'payment_status' => 'paid', 'amount_total' => 100000,
                'metadata' => ['checkout_session_id' => $checkout->id],
            ]],
        ]);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $webhookSecret);

        $this->call('POST', '/api/v1/payments/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload)->assertOk();
        $this->call('POST', '/api/v1/payments/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload)->assertOk();

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid', 'balance_minor' => 0]);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payment_checkout_sessions', ['id' => $checkout->id, 'status' => 'completed']);
    }

    private function invoiceForTenant(): array
    {
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'owner']);
        $tenant = User::factory()->create([
            'organization_id' => $organization->id, 'role' => 'tenant', 'password' => 'ValidPassword!123',
        ]);
        $property = Property::create([
            'organization_id' => $organization->id, 'owner_id' => $owner->id, 'code' => 'MAD-001', 'name' => 'Piso Centro',
            'type' => 'apartment', 'status' => 'rented', 'address_line' => 'Calle Mayor 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'code' => 'CTR-001', 'start_date' => now()->startOfMonth(), 'end_date' => now()->addYear(), 'monthly_rent_minor' => 100000,
            'currency' => 'EUR', 'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'organization_id' => $organization->id, 'lease_id' => $lease->id, 'code' => 'REC-001', 'period' => now()->startOfMonth(),
            'issued_at' => now()->startOfMonth(), 'due_at' => now()->addWeek(), 'subtotal_minor' => 100000, 'tax_minor' => 0,
            'late_fee_minor' => 0, 'total_minor' => 100000, 'balance_minor' => 100000, 'currency' => 'EUR', 'status' => 'pending',
        ]);

        return [$organization, $tenant, $invoice];
    }

    private function token(Organization $organization, User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id,
        ])->assertOk()->json('access_token');
    }
}
