<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OwnerPayoutTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-08-15 12:00:00');
        $this->rental();
        $this->admin = $this->user('admin');
        $this->property->update(['management_fee_percent' => 10]);
        // Junio y julio: 1.000 € cobrados, 900 € netos cada mes.
        $this->payment('2026-06-10 10:00:00');
        $this->payment('2026-07-10 10:00:00');
    }

    public function test_balance_is_carried_over_from_the_first_paid_month(): void
    {
        // Sin pagos, lo de junio no aparece en julio: pudo liquidarse fuera de Rentora.
        $this->as($this->admin)->getJson($this->statementUrl('2026-07'))->assertOk()
            ->assertJsonPath('data.settlement', ['previous_minor' => 0, 'paid_minor' => 0, 'settled_later_minor' => 0, 'pending_minor' => 90000]);

        $this->pay('2026-06', 90001)->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, '900'));
        $this->pay('2026-06', 60000)->assertCreated()->assertJsonPath('data.settlement.pending_minor', 30000)->assertJsonPath('data.payouts.0.amount_minor', 60000);
        $this->getJson($this->statementUrl('2026-07'))->assertJsonPath('data.settlement.previous_minor', 30000)->assertJsonPath('data.settlement.pending_minor', 120000);

        $this->assertDatabaseHas('notifications', ['user_id' => $this->owner->id, 'channel' => 'email']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'owner_payout.created', 'actor_id' => $this->admin->id]);
        $this->assertStringStartsWith('%PDF', $this->get($this->statementUrl('2026-07', '.pdf'))->assertOk()->getContent());
    }

    public function test_a_balance_included_in_a_later_payout_cannot_be_paid_twice(): void
    {
        $this->as($this->admin);
        $this->pay('2026-06', 60000)->assertCreated();
        $this->pay('2026-07', 120000)->assertCreated()->assertJsonPath('data.settlement.pending_minor', 0);

        $this->getJson($this->statementUrl('2026-06'))->assertJsonPath('data.settlement.settled_later_minor', 30000)->assertJsonPath('data.settlement.pending_minor', 0);
        $this->pay('2026-06', 30000)->assertUnprocessable();
    }

    public function test_the_fee_of_a_paid_statement_does_not_change(): void
    {
        $this->as($this->admin);
        $this->pay('2026-06', 90000)->assertCreated();
        $this->property->update(['management_fee_percent' => 20]);

        $this->getJson($this->statementUrl('2026-06'))->assertJsonPath('data.totals.fee_minor', 10000)->assertJsonPath('data.settlement.pending_minor', 0);
        $this->getJson($this->statementUrl('2026-07'))->assertJsonPath('data.totals.fee_minor', 20000)->assertJsonPath('data.settlement.previous_minor', 0);

        // Un mes con cobros de las dos comisiones: cada uno aplica la suya.
        $this->payment('2026-06-20 10:00:00');
        $this->getJson($this->statementUrl('2026-06'))->assertJsonPath('data.totals.fee_minor', 30000)->assertJsonPath('data.properties.0.fee_percent', null);
    }

    public function test_voiding_a_payout_restores_the_balance_and_the_fee(): void
    {
        $this->as($this->admin);
        $id = $this->pay('2026-06', 90000)->json('data.payouts.0.id');
        $this->property->update(['management_fee_percent' => 20]);

        $this->deleteJson("/api/v1/owner-payouts/{$id}")->assertOk()
            ->assertJsonPath('data.settlement.pending_minor', 80000)->assertJsonPath('data.payouts.0.id', $id);
        $this->assertNotNull($this->getJson($this->statementUrl('2026-06'))->json('data.payouts.0.voided_at'));
        $this->deleteJson("/api/v1/owner-payouts/{$id}")->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['action' => 'owner_payout.voided']);
    }

    public function test_an_expense_recorded_later_becomes_a_debt_of_the_owner(): void
    {
        $this->as($this->admin);
        $this->pay('2026-06', 90000)->assertCreated();
        Expense::create([
            'organization_id' => $this->organization->id, 'property_id' => $this->property->id, 'category' => 'maintenance',
            'description' => 'Reparación', 'amount_minor' => 5000, 'tax_minor' => 0, 'currency' => 'EUR', 'incurred_at' => '2026-06-30',
        ]);

        $this->getJson($this->statementUrl('2026-06'))->assertJsonPath('data.settlement.pending_minor', -5000);
        $this->getJson($this->statementUrl('2026-07'))->assertJsonPath('data.settlement.previous_minor', -5000)->assertJsonPath('data.settlement.pending_minor', 85000);
    }

    public function test_only_administrators_of_the_organization_manage_payouts(): void
    {
        $id = $this->as($this->admin)->pay('2026-06', 100)->json('data.payouts.0.id');
        foreach ([$this->owner, $this->tenant] as $user) {
            $this->as($user)->pay('2026-06', 100)->assertForbidden();
            $this->deleteJson("/api/v1/owner-payouts/{$id}")->assertForbidden();
        }
        $this->as($this->owner)->getJson($this->statementUrl('2026-06'))->assertOk()->assertJsonPath('data.settlement.paid_minor', 100);

        $this->as($this->admin)->pay('2026-06', 100, ['owner_id' => $this->tenant->id])->assertNotFound();
        $this->pay('2026-09', 100)->assertUnprocessable();
        $this->pay('2026-06', 100, ['paid_at' => '2026-08-16'])->assertUnprocessable();

        $owner = $this->owner;
        $this->rental();
        $this->as($this->user('admin'))->pay('2026-06', 100, ['owner_id' => $owner->id])->assertNotFound();
        $this->deleteJson("/api/v1/owner-payouts/{$id}")->assertNotFound();
    }

    private function statementUrl(string $month, string $extension = ''): string
    {
        return "/api/v1/reports/owner-statement{$extension}?month={$month}&owner_id={$this->owner->id}";
    }

    private function pay(string $month, int $amount, array $data = []): TestResponse
    {
        return $this->postJson('/api/v1/owner-payouts', [
            'month' => $month, 'owner_id' => $this->owner->id, 'amount_minor' => $amount, 'paid_at' => '2026-08-10', 'method' => 'bank_transfer', ...$data,
        ]);
    }

    private function payment(string $paidAt): void
    {
        $invoice = $this->invoice(['code' => 'REC-'.substr($paidAt, 0, 10), 'period' => substr($paidAt, 0, 10)]);
        Payment::create([
            'organization_id' => $this->organization->id, 'invoice_id' => $invoice->id, 'amount_minor' => 100000, 'currency' => 'EUR',
            'paid_at' => $paidAt, 'method' => 'cash', 'status' => 'succeeded',
        ]);
    }
}
