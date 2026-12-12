<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_live_cashflow_alerts_and_activity(): void
    {
        $organization = Organization::create(['name' => 'Rentora Dashboard', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid']);
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'owner', 'password' => 'ValidPassword!123']);
        $tenant = User::factory()->create(['organization_id' => $organization->id, 'role' => 'tenant']);
        $property = Property::create(['organization_id' => $organization->id, 'owner_id' => $owner->id, 'code' => 'DASH-001', 'name' => 'Piso de pruebas', 'type' => 'apartment', 'status' => 'rented', 'address_line' => 'Calle Dashboard 1', 'city' => 'Madrid', 'country' => 'ES']);
        $lease = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id, 'code' => 'CTR-DASH-001',
            'start_date' => now()->subMonths(2)->toDateString(), 'end_date' => now()->addDays(12)->toDateString(), 'monthly_rent_minor' => 125000,
            'deposit_minor' => 0, 'billing_day' => 1, 'late_fee_type' => 'none', 'late_fee_value' => 0, 'tax_rate' => 0, 'currency' => 'EUR', 'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'organization_id' => $organization->id, 'lease_id' => $lease->id, 'code' => 'FAC-DASH-001', 'period' => now()->startOfMonth()->toDateString(), 'issued_at' => now()->subDays(10)->toDateString(),
            'due_at' => now()->subDays(3)->toDateString(), 'subtotal_minor' => 125000, 'tax_minor' => 0, 'late_fee_minor' => 0, 'total_minor' => 125000, 'balance_minor' => 125000, 'currency' => 'EUR', 'status' => 'overdue',
        ]);
        Payment::create(['organization_id' => $organization->id, 'invoice_id' => $invoice->id, 'amount_minor' => 80000, 'currency' => 'EUR', 'paid_at' => now()->subDays(2), 'method' => 'bank_transfer', 'status' => 'succeeded']);
        Expense::create(['organization_id' => $organization->id, 'property_id' => $property->id, 'category' => 'maintenance', 'description' => 'Reparación real', 'amount_minor' => 25000, 'tax_minor' => 0, 'currency' => 'EUR', 'incurred_at' => now()->subDay()->toDateString()]);
        Ticket::create(['organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id, 'code' => 'TCK-DASH-001', 'type' => 'maintenance', 'subject' => 'Fuga de agua', 'description' => 'Revisión urgente', 'priority' => 'high', 'status' => 'open']);

        $token = $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'ValidPassword!123', 'organization_id' => $organization->id])->assertOk()->json('access_token');

        $this->withToken($token)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.finance.income_minor', 80000)
            ->assertJsonPath('data.finance.expenses_minor', 25000)
            ->assertJsonPath('data.finance.net_minor', 55000)
            ->assertJsonCount(6, 'data.cashflow')
            ->assertJsonPath('data.alerts.0.type', 'overdue_payment')
            ->assertJsonPath('data.activity.0.type', 'ticket');
    }
}
