<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepositApiTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    public function test_deposit_lifecycle_never_exceeds_the_available_amount(): void
    {
        $this->rental();
        $this->as($this->owner);
        $this->move('received', 250000)->assertUnprocessable();
        $received = $this->move('received', 200000)->assertCreated()->assertJsonPath('data.held_minor', 200000)->json('data.movements.0.id');
        $this->move('deduction', 5000)->assertUnprocessable()->assertJsonValidationErrors('notes');
        $deduction = $this->move('deduction', 30000, 'Pintura')->assertCreated()->json('data.movements.1.id');
        $this->move('returned', 180000)->assertUnprocessable();
        $this->move('returned', 170000)->assertCreated()->assertJsonPath('data.held_minor', 0)->assertJsonPath('data.returned_minor', 170000);

        $this->deleteJson($this->url()."/{$received}")->assertUnprocessable();
        $this->deleteJson($this->url()."/{$deduction}")->assertOk()->assertJsonPath('data.held_minor', 30000);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deposit.voided', 'actor_id' => $this->owner->id]);
    }

    public function test_tenant_can_read_but_not_change_the_deposit_and_other_owners_cannot_see_it(): void
    {
        $this->rental();
        $this->as($this->tenant)->getJson($this->url())->assertOk()->assertJsonPath('data.pending_minor', 200000);
        $this->move('received', 1000)->assertForbidden();
        $this->as($this->user('owner'))->getJson($this->url())->assertNotFound();
    }

    public function test_held_deposit_moves_to_the_renewed_lease(): void
    {
        $this->travelTo('2026-12-31 10:00:00');
        $this->rental();
        $this->as($this->owner);
        $this->move('received', 200000)->assertCreated();
        $renewal = $this->postJson("/api/v1/contracts/{$this->lease->id}/renewal-draft")->assertCreated()->json('data.id');
        $this->travelTo('2027-01-02 10:00:00');
        $this->as($this->owner)->postJson("/api/v1/contracts/{$renewal}/activate-renewal")->assertOk();

        $this->getJson($this->url())->assertJsonPath('data.held_minor', 0);
        $this->getJson("/api/v1/contracts/{$renewal}/deposit")->assertJsonPath('data.held_minor', 200000)->assertJsonPath('data.pending_minor', 0);
    }

    private function url(): string
    {
        return "/api/v1/contracts/{$this->lease->id}/deposit";
    }

    private function move(string $type, int $amount, ?string $notes = null)
    {
        return $this->postJson($this->url(), ['type' => $type, 'amount_minor' => $amount, 'occurred_at' => now()->toDateString(), 'notes' => $notes]);
    }
}
