<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_and_full_payments_update_receivable_and_are_idempotent(): void
    {
        [$organization, $owner, $invoice] = $this->setupInvoice();
        $token = $this->token($organization, $owner);
        $firstPayload = [
            'invoice_id' => $invoice->id,
            'amount_minor' => 30000,
            'method' => 'bank_transfer',
            'provider_reference' => 'TRX-001',
            'idempotency_key' => 'payment-test-001',
        ];

        $this->withToken($token)->postJson('/api/v1/payments', $firstPayload)
            ->assertCreated()
            ->assertJsonPath('data.amount_minor', 30000)
            ->assertJsonPath('data.invoice.balance_minor', 91000)
            ->assertJsonPath('data.status', 'succeeded');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'balance_minor' => 91000, 'status' => 'overdue']);

        $this->withToken($token)->postJson('/api/v1/payments', $firstPayload)
            ->assertOk()
            ->assertJsonPath('idempotent', true);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'balance_minor' => 91000]);

        $this->withToken($token)->postJson('/api/v1/payments', [
            'invoice_id' => $invoice->id,
            'amount_minor' => 91000,
            'method' => 'cash',
            'idempotency_key' => 'payment-test-002',
        ])->assertCreated()
            ->assertJsonPath('data.invoice.balance_minor', 0)
            ->assertJsonPath('data.invoice.status', 'paid');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'balance_minor' => 0, 'status' => 'paid']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.created']);
    }

    public function test_payment_cannot_exceed_the_open_balance(): void
    {
        [$organization, $owner, $invoice] = $this->setupInvoice();

        $this->withToken($this->token($organization, $owner))->postJson('/api/v1/payments', [
            'invoice_id' => $invoice->id,
            'amount_minor' => 121001,
            'method' => 'card',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'El importe supera el saldo pendiente del recibo.');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payment_method_must_be_enabled_in_organization_settings(): void
    {
        [$organization, $owner, $invoice] = $this->setupInvoice();
        SystemSetting::create([
            'organization_id' => $organization->id,
            'key' => 'payments',
            'value' => ['methods' => ['bank_transfer'], 'automatic_payments' => false, 'due_reminders' => true],
        ]);
        $token = $this->token($organization, $owner);

        $this->withToken($token)->postJson('/api/v1/payments', [
            'invoice_id' => $invoice->id, 'amount_minor' => 1000, 'method' => 'card',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'El método de pago seleccionado no está habilitado en la configuración de la organización.');

        $this->withToken($token)->postJson('/api/v1/payments', [
            'invoice_id' => $invoice->id, 'amount_minor' => 1000, 'method' => 'bank_transfer',
        ])->assertCreated();
    }

    private function setupInvoice(): array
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
        $lease = Lease::create([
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
        $invoice = Invoice::create([
            'organization_id' => $organization->id,
            'lease_id' => $lease->id,
            'code' => 'REC-001',
            'period' => now()->startOfMonth(),
            'issued_at' => now()->startOfMonth(),
            'due_at' => now()->subDay(),
            'subtotal_minor' => 100000,
            'tax_minor' => 21000,
            'late_fee_minor' => 0,
            'total_minor' => 121000,
            'balance_minor' => 121000,
            'currency' => 'EUR',
            'status' => 'overdue',
        ]);

        return [$organization, $owner, $invoice];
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
