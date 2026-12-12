<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Services\LeaseInvoiceGenerator;
use App\Services\RentalBillingProcessor;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaseLifecycleTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    public function test_preview_returns_the_settlement_without_saving_anything(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental();
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease, '2026-08-31');

        $this->as($this->owner)->postJson($this->url('terminate/preview'), ['last_day' => '2026-06-15'])->assertOk()
            ->assertJsonPath('data.pending_minor', 550000)->assertJsonPath('data.cancelled_invoices', 2);

        $this->assertSame(['active', '2026-12-31'], [$this->lease->refresh()->status, $this->lease->end_date->toDateString()]);
        $this->assertSame(8, Invoice::where('balance_minor', 100000)->count());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_termination_prorates_the_last_month_and_reports_the_credit(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental(['tax_rate' => 10]);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease, '2026-07-31');
        $june = $this->invoiceOf('2026-06-01');
        $this->as($this->owner)->postJson('/api/v1/payments', ['invoice_id' => $june->id, 'amount_minor' => 110000, 'method' => 'cash'])->assertCreated();

        $this->postJson($this->url('terminate'), ['last_day' => '2026-06-15', 'reason' => 'Traslado'])->assertOk()
            ->assertJsonPath('data.status', 'terminated')->assertJsonPath('data.credit_minor', 55000);

        $this->assertSame([50000, 5000, 55000, 0, 'paid'], array_values($june->refresh()->only(['subtotal_minor', 'tax_minor', 'total_minor', 'balance_minor', 'status'])));
        $this->assertSame(['cancelled', 0], [$this->invoiceOf('2026-07-01')->status, $this->invoiceOf('2026-07-01')->balance_minor]);
        $this->assertSame('available', $this->property->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lease.terminated', 'entity_id' => $this->lease->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->tenant->id, 'channel' => 'email']);
        $this->postJson($this->url('terminate'), ['last_day' => '2026-06-15', 'reason' => 'Otra vez'])->assertUnprocessable();
        $this->as($this->tenant)->getJson($this->url())->assertOk()->assertJsonPath('data.termination_reason', null);
    }

    public function test_charges_survive_on_an_invoice_without_rent(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental();
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease, '2026-07-31');
        $july = $this->invoiceOf('2026-07-01');
        $this->as($this->owner)->postJson("/api/v1/invoices/{$july->id}/charges", ['type' => 'repair', 'description' => 'Pintura', 'amount_minor' => 8000])->assertCreated();

        $this->postJson($this->url('terminate'), ['last_day' => '2026-06-20', 'reason' => 'Traslado'])->assertOk();

        $this->assertSame([8000, 'pending'], [$july->refresh()->balance_minor, $july->status]);
    }

    public function test_future_termination_is_closed_by_the_daily_process_and_can_be_moved(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental();
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease, '2026-08-31');
        $this->as($this->owner)->postJson($this->url('terminate'), ['last_day' => '2026-07-10', 'reason' => 'Traslado'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame('cancelled', $this->invoiceOf('2026-08-01')->status);

        // Se retrasa la salida: el recibo cancelado vuelve a cobrarse.
        $this->postJson($this->url('terminate'), ['last_day' => '2026-08-31', 'reason' => 'Se retrasa'])->assertOk();
        $this->assertSame([100000, 100000], [$this->invoiceOf('2026-07-01')->balance_minor, $this->invoiceOf('2026-08-01')->balance_minor]);

        $this->travelTo('2026-08-31 10:00:00');
        $this->assertSame(0, app(RentalBillingProcessor::class)->process()['closed']);
        $this->travelTo('2026-10-02 10:00:00');
        $this->assertSame(1, app(RentalBillingProcessor::class)->process()['closed']);
        $this->assertSame(['terminated', 'available'], [$this->lease->refresh()->status, $this->property->refresh()->status]);
        $this->assertSame(8, $this->lease->invoices()->count());
    }

    public function test_a_lease_that_only_expired_is_not_closed_automatically(): void
    {
        $this->travelTo('2027-02-01 10:00:00');
        $this->rental();
        app(RentalBillingProcessor::class)->process();
        $this->assertSame('active', $this->lease->refresh()->status);
    }

    public function test_termination_permissions_and_dates(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental();
        $data = ['last_day' => '2026-06-30', 'reason' => 'Traslado'];
        $this->as($this->tenant)->postJson($this->url('terminate'), $data)->assertForbidden();
        $this->as($this->user('owner'))->postJson($this->url('terminate'), $data)->assertNotFound();
        $this->as($this->owner)->postJson($this->url('terminate'), [...$data, 'last_day' => '2027-01-01'])->assertUnprocessable();
        $this->postJson($this->url('terminate'), [...$data, 'last_day' => '2025-12-31'])->assertUnprocessable();
    }

    public function test_rent_adjustment_applies_from_its_month(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental();
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease);
        $this->as($this->owner)->postJson($this->url('rent-adjustments'), ['effective_from' => '2026-06-01', 'percentage' => 3])->assertUnprocessable();
        $this->postJson($this->url('rent-adjustments'), ['effective_from' => '2026-07-15', 'percentage' => 3])->assertUnprocessable();
        $this->postJson($this->url('rent-adjustments'), ['effective_from' => '2026-08-01', 'percentage' => 3.5])->assertCreated()->assertJsonPath('data.new_rent_minor', 103500);
        $this->postJson($this->url('rent-adjustments'), ['effective_from' => '2026-07-01', 'percentage' => 2])->assertUnprocessable();
        $this->assertSame(100000, (int) $this->lease->refresh()->monthly_rent_minor);

        $this->travelTo('2026-08-01 10:00:00');
        app(RentalBillingProcessor::class)->process();

        $this->assertSame(103500, (int) $this->lease->refresh()->monthly_rent_minor);
        $this->assertSame([100000, 103500], [$this->invoiceOf('2026-07-01')->total_minor, $this->invoiceOf('2026-08-01')->total_minor]);
        $this->assertSame(100000, $this->lease->rentFor(Carbon::parse('2026-01-01')));
        $this->postJson($this->url('renewal-draft'))->assertCreated()->assertJsonPath('data.monthly_rent_minor', 103500);
    }

    public function test_an_unbilled_adjustment_can_be_removed(): void
    {
        $this->travelTo('2026-06-20 10:00:00');
        $this->rental();
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease);
        $id = $this->as($this->owner)->postJson($this->url('rent-adjustments'), ['effective_from' => '2026-07-01', 'new_rent_minor' => 120000])->assertCreated()->json('data.id');
        $this->as($this->tenant)->deleteJson($this->url("rent-adjustments/{$id}"))->assertForbidden();
        $this->as($this->owner)->deleteJson($this->url("rent-adjustments/{$id}"))->assertNoContent();
        $this->assertSame(100000, $this->lease->rentFor(Carbon::parse('2026-07-01')));

        $id = $this->postJson($this->url('rent-adjustments'), ['effective_from' => '2026-07-01', 'new_rent_minor' => 120000])->json('data.id');
        $this->travelTo('2026-07-01 10:00:00');
        app(RentalBillingProcessor::class)->process();
        $this->as($this->owner)->deleteJson($this->url("rent-adjustments/{$id}"))->assertUnprocessable();
    }

    public function test_a_property_with_an_active_lease_cannot_be_deleted(): void
    {
        $this->rental();
        $this->as($this->owner)->deleteJson("/api/v1/properties/{$this->property->id}")->assertUnprocessable();
    }

    private function url(string $path = ''): string
    {
        return rtrim("/api/v1/contracts/{$this->lease->id}/{$path}", '/');
    }

    private function invoiceOf(string $period): Invoice
    {
        return $this->lease->invoices()->whereDate('period', $period)->firstOrFail();
    }
}
