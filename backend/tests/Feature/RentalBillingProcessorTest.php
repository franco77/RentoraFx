<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Services\RentalBillingProcessor;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RentalBillingProcessorTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_daily_processor_generates_missing_rents_marks_overdue_and_is_idempotent(): void
    {
        Carbon::setTestNow('2026-08-15 10:00:00');
        $organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR',
            'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'owner']);
        $tenant = User::factory()->create(['organization_id' => $organization->id, 'role' => 'tenant']);
        $property = Property::create([
            'organization_id' => $organization->id, 'owner_id' => $owner->id,
            'code' => 'MAD-001', 'name' => 'Piso Centro', 'type' => 'apartment', 'status' => 'rented',
            'address_line' => 'Calle Mayor 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);
        $lease = Lease::create([
            'organization_id' => $organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id,
            'code' => 'CTR-001', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
            'monthly_rent_minor' => 100000, 'deposit_minor' => 100000, 'billing_day' => 5,
            'late_fee_type' => 'none', 'late_fee_value' => 0, 'tax_rate' => 0, 'currency' => 'EUR', 'status' => 'active',
        ]);
        DB::table('invoices')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'lease_id' => $lease->id,
            'code' => 'REC-202607-TEST', 'period' => '2026-07-01', 'issued_at' => '2026-07-01', 'due_at' => '2026-07-05',
            'subtotal_minor' => 100000, 'tax_minor' => 0, 'late_fee_minor' => 0, 'total_minor' => 100000, 'balance_minor' => 100000,
            'currency' => 'EUR', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $result = app(RentalBillingProcessor::class)->process('2026-08-15');

        $this->assertSame(['leases' => 1, 'generated' => 1, 'overdue' => 1, 'late_fees' => 0, 'closed' => 0, 'electronic_documents' => 0, 'reminders' => 0, 'lease_expiries' => 0], $result);
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseHas('invoices', ['lease_id' => $lease->id, 'period' => '2026-07-01', 'status' => 'overdue']);
        $this->assertSame('overdue', $lease->invoices()->whereDate('period', '2026-08-01')->value('status'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.rents_generated', 'entity_id' => $lease->id, 'actor_id' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.invoices_overdue', 'organization_id' => $organization->id, 'actor_id' => null]);

        $this->assertSame(['leases' => 1, 'generated' => 0, 'overdue' => 0, 'late_fees' => 0, 'closed' => 0, 'electronic_documents' => 0, 'reminders' => 0, 'lease_expiries' => 0], app(RentalBillingProcessor::class)->process('2026-08-15'));
        $this->assertDatabaseCount('invoices', 2);
    }

    public function test_billing_command_accepts_an_explicit_processing_date(): void
    {
        $this->artisan('rentora:process-rents', ['--date' => '2026-08-15'])
            ->expectsOutputToContain('Contratos procesados: 0')
            ->assertExitCode(0);

        $this->assertDatabaseHas('automation_runs', [
            'task' => 'rent_processing',
            'status' => 'completed',
        ]);
    }
}
