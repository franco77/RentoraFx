<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerStatementTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    private const URL = '/api/v1/reports/owner-statement';

    public function test_statement_discounts_fee_and_expenses_and_respects_the_local_month(): void
    {
        $this->rental();
        $this->property->update(['management_fee_percent' => 8]);
        $invoice = $this->invoice();
        $this->payment($invoice->id, 100000, '2026-06-10 10:00:00');
        // 30 de junio a las 22:30 UTC ya es 1 de julio en Madrid.
        $this->payment($invoice->id, 7000, '2026-06-30 22:30:00');
        $this->payment($invoice->id, 5000, '2026-06-11 10:00:00', ['status' => 'pending']);
        $this->expense(20000, '2026-06-30');
        $this->expense(9999, '2026-07-01');

        $this->as($this->owner)->getJson(self::URL.'?month=2026-06')->assertOk()
            ->assertJsonPath('data.totals', ['income_minor' => 100000, 'fee_minor' => 8000, 'expenses_minor' => 20000, 'net_minor' => 72000])
            ->assertJsonCount(2, 'data.properties.0.movements');
        $this->getJson(self::URL.'?month=2026-07')->assertOk()->assertJsonPath('data.totals.income_minor', 7000)
            ->assertJsonPath('data.properties.0.movements.0.date', '2026-07-01');
    }

    public function test_a_payment_reversed_later_is_discounted_in_the_month_of_the_reversal(): void
    {
        $this->rental();
        $invoice = $this->invoice();
        $this->payment($invoice->id, 100000, '2026-06-10 10:00:00', ['status' => 'voided', 'reversed_at' => '2026-07-03 10:00:00']);
        $this->payment($invoice->id, 30000, '2026-06-10 10:00:00', ['status' => 'voided', 'reversed_at' => '2026-06-12 10:00:00']);

        $this->as($this->owner)->getJson(self::URL.'?month=2026-06')->assertJsonPath('data.totals.income_minor', 100000);
        $this->getJson(self::URL.'?month=2026-07')->assertJsonPath('data.totals.income_minor', -100000);
    }

    public function test_access_and_pdf(): void
    {
        $this->rental();
        $other = $this->user('owner');
        $admin = $this->user('admin');
        $this->payment($this->invoice()->id, 100000, '2026-06-10 10:00:00');

        $this->as($this->tenant)->getJson(self::URL.'?month=2026-06')->assertForbidden();
        $this->as($other)->getJson(self::URL."?month=2026-06&owner_id={$this->owner->id}")->assertOk()
            ->assertJsonPath('data.owner.id', $other->id)->assertJsonPath('data.totals.income_minor', 0);
        $this->as($admin)->getJson(self::URL.'?month=2026-06')->assertUnprocessable();
        $this->getJson(self::URL."?month=2026-06&owner_id={$this->tenant->id}")->assertNotFound();
        $pdf = $this->get(self::URL.".pdf?month=2026-06&owner_id={$this->owner->id}")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_only_admins_set_the_management_fee_and_tenants_do_not_see_private_data(): void
    {
        $this->rental();
        $this->property->update(['market_value_minor' => 999]);
        $previousTenant = $this->user('tenant');
        $this->lease($this->property, $previousTenant, 'CTR-000', ['status' => 'terminated']);
        $url = "/api/v1/properties/{$this->property->id}";
        $data = [...$this->property->only(['code', 'name', 'type', 'status', 'address_line', 'city', 'country']), 'management_fee_percent' => 12.5];

        $this->as($this->owner)->putJson($url, $data)->assertOk();
        $this->assertEquals(0, $this->property->refresh()->management_fee_percent);
        $this->as($this->user('admin'))->putJson($url, $data)->assertOk();
        $this->assertEquals(12.5, $this->property->refresh()->management_fee_percent);

        $this->as($this->tenant)->getJson($url)->assertOk()->assertJsonCount(1, 'data.leases')
            ->assertJsonMissingPath('data.management_fee_percent')->assertJsonMissingPath('data.market_value_minor');
    }

    private function payment(string $invoiceId, int $amount, string $paidAt, array $attributes = []): Payment
    {
        return Payment::create([
            'organization_id' => $this->organization->id, 'invoice_id' => $invoiceId, 'amount_minor' => $amount, 'currency' => 'EUR',
            'paid_at' => $paidAt, 'method' => 'cash', 'status' => 'succeeded', ...$attributes,
        ]);
    }

    private function expense(int $amount, string $date): void
    {
        Expense::create([
            'organization_id' => $this->organization->id, 'property_id' => $this->property->id, 'category' => 'maintenance',
            'description' => 'Reparación', 'amount_minor' => $amount, 'tax_minor' => 0, 'currency' => 'EUR', 'incurred_at' => $date,
        ]);
    }
}
