<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Services\LeaseInvoiceGenerator;
use App\Services\RentalBillingProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingRulesTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    public function test_a_twelve_month_lease_starting_mid_month_bills_exactly_twelve_rents(): void
    {
        $this->rental(['start_date' => '2026-01-15', 'end_date' => '2027-01-14']);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease, '2027-06-01');

        $this->assertSame(1200000, (int) Invoice::sum('total_minor'));
        $this->assertSame(54839, $this->totalFor('2026-01-01')); // 17 de 31 días
        $this->assertSame(100000, $this->totalFor('2026-02-01'));
        $this->assertSame(45161, $this->totalFor('2027-01-01')); // 14 de 31 días
    }

    public function test_renewal_does_not_bill_the_shared_month_twice(): void
    {
        $this->travelTo('2026-01-20 10:00:00');
        $this->rental(['start_date' => '2025-01-15', 'end_date' => '2026-01-14']);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease);
        $renewal = $this->as($this->owner)->postJson("/api/v1/contracts/{$this->lease->id}/renewal-draft")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/contracts/{$renewal}/activate-renewal")->assertOk();

        $this->assertSame(100000, $this->totalFor('2026-01-01'));
    }

    public function test_late_fee_is_applied_once_when_the_invoice_becomes_overdue(): void
    {
        $this->travelTo('2026-06-01 10:00:00');
        $this->rental(['late_fee_type' => 'percentage', 'late_fee_value' => 10]);
        $invoice = $this->invoice();
        $processor = app(RentalBillingProcessor::class);

        $this->travelTo('2026-06-05 10:00:00');
        $this->assertSame(0, $processor->process()['late_fees']);
        $this->travelTo('2026-06-06 10:00:00');
        $this->assertSame(1, $processor->process()['late_fees']);
        $this->travelTo('2026-06-07 10:00:00');
        $this->assertSame(0, $processor->process()['late_fees']);

        $invoice->refresh();
        $this->assertSame([10000, 110000, 110000, 'overdue'], [$invoice->late_fee_minor, $invoice->total_minor, $invoice->balance_minor, $invoice->status]);
    }

    public function test_fixed_late_fee_uses_the_amount_shown_in_the_contract(): void
    {
        $this->travelTo('2026-06-01 10:00:00');
        $this->rental(['late_fee_type' => 'fixed', 'late_fee_value' => 25.5]);
        $invoice = $this->invoice();
        $this->travelTo('2026-06-10 10:00:00');
        app(RentalBillingProcessor::class)->process();

        $this->assertSame(102550, $invoice->refresh()->total_minor);
    }

    public function test_backdated_invoices_do_not_get_a_late_fee(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental(['late_fee_type' => 'percentage', 'late_fee_value' => 10]);
        app(RentalBillingProcessor::class)->process();

        $this->assertSame(6, Invoice::where('status', 'overdue')->count());
        $this->assertSame(0, (int) Invoice::sum('late_fee_minor'));
    }

    public function test_invoices_expire_on_the_organization_calendar_day(): void
    {
        $this->travelTo('2026-06-01 10:00:00');
        $this->rental();
        $this->organization->update(['timezone' => 'America/Mexico_City']);
        $invoice = $this->invoice();
        $this->travelTo('2026-06-06 01:10:00'); // En México todavía es día 5.
        app(RentalBillingProcessor::class)->process();

        $this->assertSame('pending', $invoice->refresh()->status);
    }

    public function test_managers_can_add_and_remove_charges_but_never_the_rent(): void
    {
        $this->travelTo('2026-06-02 10:00:00');
        $this->rental();
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease);
        $invoice = Invoice::whereDate('period', '2026-06-01')->firstOrFail();
        $url = "/api/v1/invoices/{$invoice->id}/charges";

        $this->as($this->tenant)->postJson($url, ['type' => 'utilities', 'description' => 'Agua', 'amount_minor' => 3000])->assertForbidden();
        $line = $this->as($this->owner)->postJson($url, ['type' => 'utilities', 'description' => 'Agua', 'amount_minor' => 3000, 'tax_rate' => 10])
            ->assertCreated()->assertJsonPath('data.total_minor', 103300)->assertJsonPath('data.balance_minor', 103300)
            ->json('data.lines.1.id');
        $this->get("/api/v1/invoices/{$invoice->id}/receipt.pdf")->assertOk();

        $rent = $invoice->lines()->where('type', 'rent')->firstOrFail();
        $this->deleteJson("{$url}/{$rent->id}")->assertUnprocessable();
        $this->deleteJson("{$url}/{$line}")->assertOk()->assertJsonPath('data.total_minor', 100000)->assertJsonPath('data.tax_minor', 0);

        $stranger = $this->user('owner');
        $this->as($stranger)->postJson($url, ['type' => 'other', 'description' => 'X', 'amount_minor' => 1])->assertNotFound();
    }

    private function totalFor(string $period): int
    {
        return (int) Invoice::whereDate('period', $period)->sum('total_minor');
    }
}
