<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentCheckoutSession;
use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentReversalTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    public function test_voiding_a_manual_payment_restores_the_balance_and_keeps_the_record(): void
    {
        $this->travelTo('2026-06-02 10:00:00');
        $this->rental();
        $invoice = $this->invoice();
        $payment = $this->as($this->owner)->postJson('/api/v1/payments', ['invoice_id' => $invoice->id, 'amount_minor' => 100000, 'method' => 'cash'])
            ->assertCreated()->json('data.id');
        $this->assertSame('paid', $invoice->refresh()->status);

        $url = "/api/v1/payments/{$payment}/reverse";
        $this->postJson($url, [])->assertUnprocessable()->assertJsonPath('errors.reason.0', 'El campo motivo es obligatorio.');
        $this->postJson($url, ['reason' => 'Importe equivocado'])->assertOk()->assertJsonPath('data.status', 'voided');
        $this->postJson($url, ['reason' => 'Otra vez'])->assertUnprocessable();

        $this->assertSame([100000, 'pending'], [$invoice->refresh()->balance_minor, $invoice->status]);
        $this->assertDatabaseHas('payments', ['id' => $payment, 'reversed_by' => $this->owner->id, 'reversal_reason' => 'Importe equivocado']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.voided', 'entity_id' => $payment]);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.finance.income_minor', 0);
    }

    public function test_only_managers_of_the_property_can_reverse_a_payment(): void
    {
        $this->rental();
        $payment = $this->payment($this->invoice());

        $this->as($this->tenant)->postJson("/api/v1/payments/{$payment->id}/reverse", ['reason' => 'Quiero mi dinero'])->assertForbidden();
        $this->as($this->user('owner'))->postJson("/api/v1/payments/{$payment->id}/reverse", ['reason' => 'No es mío'])->assertNotFound();
        $this->assertSame('succeeded', $payment->refresh()->status);
    }

    public function test_online_payments_are_refunded_through_the_gateway(): void
    {
        $this->rental();
        $payment = $this->onlinePayment('stripe', 'pi_123');
        Http::fake(['api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded'])]);

        $this->as($this->owner)->postJson("/api/v1/payments/{$payment->id}/reverse", ['reason' => 'Cobro duplicado'])
            ->assertOk()->assertJsonPath('data.status', 'refunded');

        Http::assertSent(fn (Request $request) => $request['payment_intent'] === 'pi_123' && $request->hasHeader('Idempotency-Key', "rentora-refund-{$payment->id}"));
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'reversal_reference' => 're_1']);
    }

    public function test_mercado_pago_payments_are_refunded_through_its_api(): void
    {
        $this->rental();
        $payment = $this->onlinePayment('mercado_pago', '777');
        Http::fake(['api.mercadopago.com/v1/payments/777/refunds' => Http::response(['id' => 99, 'status' => 'approved'], 201)]);

        $this->as($this->owner)->postJson("/api/v1/payments/{$payment->id}/reverse", ['reason' => 'Cobro duplicado'])
            ->assertOk()->assertJsonPath('data.status', 'refunded');
    }

    public function test_a_rejected_refund_leaves_the_payment_untouched(): void
    {
        $this->rental();
        $payment = $this->onlinePayment('stripe', 'pi_123');
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'no']], 400)]);

        $this->as($this->owner)->postJson("/api/v1/payments/{$payment->id}/reverse", ['reason' => 'Cobro duplicado'])->assertUnprocessable();
        $this->assertSame(['succeeded', 0], [$payment->refresh()->status, $payment->invoice->balance_minor]);
    }

    public function test_mercado_pago_payment_is_recorded_when_it_goes_from_pending_to_approved(): void
    {
        $this->rental();
        $invoice = $this->invoice();
        $checkout = $this->checkout($invoice, 'mercado_pago');
        $status = 'in_process';
        Http::fake(function () use (&$status, $checkout) {
            return Http::response(['status' => $status, 'external_reference' => $checkout->id, 'transaction_amount' => 1000]);
        });

        $this->mercadoPagoWebhook($checkout, 'firma-falsa')->assertUnauthorized();
        $this->mercadoPagoWebhook($checkout)->assertOk();
        $this->assertDatabaseCount('payments', 0);
        $status = 'approved';
        $this->mercadoPagoWebhook($checkout)->assertOk();
        $this->mercadoPagoWebhook($checkout)->assertOk();

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('paid', $invoice->refresh()->status);
    }

    public function test_money_already_charged_is_recorded_even_if_the_balance_changed(): void
    {
        $this->rental();
        $invoice = $this->invoice();
        $checkout = $this->checkout($invoice, 'mercado_pago');
        $this->as($this->owner)->postJson('/api/v1/payments', ['invoice_id' => $invoice->id, 'amount_minor' => 40000, 'method' => 'cash'])->assertCreated();
        Http::fake(fn () => Http::response(['status' => 'approved', 'external_reference' => $checkout->id, 'transaction_amount' => 1000]));

        $this->mercadoPagoWebhook($checkout)->assertOk();

        $online = Payment::where('provider', 'mercado_pago')->firstOrFail();
        $this->assertStringContainsString('Supera el saldo pendiente en 400,00 EUR', $online->notes);
        $this->assertSame([0, 'paid'], [$invoice->refresh()->balance_minor, $invoice->status]);
    }

    private function onlinePayment(string $gateway, string $reference): Payment
    {
        $invoice = $this->invoice(['balance_minor' => 0, 'status' => 'paid']);
        $this->checkout($invoice, $gateway, 'completed');

        return $this->payment($invoice, ['method' => 'card', 'provider' => $gateway, 'provider_reference' => $reference]);
    }

    private function payment(Invoice $invoice, array $attributes = []): Payment
    {
        return Payment::create([
            'organization_id' => $this->organization->id, 'invoice_id' => $invoice->id, 'amount_minor' => 100000, 'currency' => 'EUR',
            'paid_at' => now(), 'method' => 'cash', 'status' => 'succeeded', ...$attributes,
        ]);
    }

    private function checkout(Invoice $invoice, string $gateway, string $status = 'pending'): PaymentCheckoutSession
    {
        SystemSetting::create(['organization_id' => $this->organization->id, 'key' => 'payments', 'value' => ['gateways' => [$gateway => [
            'enabled' => true, 'secret_key' => Crypt::encryptString('clave'), 'access_token' => Crypt::encryptString('clave'), 'webhook_secret' => Crypt::encryptString('secreto'),
        ]]]]);

        return PaymentCheckoutSession::create([
            'organization_id' => $this->organization->id, 'invoice_id' => $invoice->id, 'gateway' => $gateway,
            'amount_minor' => 100000, 'currency' => 'EUR', 'status' => $status,
        ]);
    }

    private function mercadoPagoWebhook(PaymentCheckoutSession $checkout, ?string $signature = null)
    {
        $timestamp = time();
        $signature ??= hash_hmac('sha256', "id:777;request-id:req;ts:{$timestamp};", 'secreto');

        return $this->postJson("/api/v1/payments/webhooks/mercado_pago?checkout_session={$checkout->id}", ['type' => 'payment', 'data' => ['id' => '777']], [
            'x-signature' => "ts={$timestamp},v1={$signature}", 'x-request-id' => 'req',
        ]);
    }
}
