<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\PaymentCheckoutSession;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PaymentGatewayService
{
    public function createCheckout(Invoice $invoice, User $user, string $gateway): PaymentCheckoutSession
    {
        $config = $this->configForOrganization($invoice->organization, $gateway);
        if (! ($config['enabled'] ?? false)) {
            throw new HttpException(422, 'La pasarela seleccionada no está activa para esta organización.');
        }
        if ($invoice->balance_minor < 1 || ! in_array($invoice->status, ['pending', 'overdue'], true)) {
            throw new HttpException(422, 'El recibo ya no admite pagos en línea.');
        }

        $checkout = PaymentCheckoutSession::create([
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'initiated_by' => $user->id,
            'gateway' => $gateway,
            'amount_minor' => $invoice->balance_minor,
            'currency' => $invoice->currency,
            'status' => 'pending',
            'metadata' => ['invoice_code' => $invoice->code],
            'expires_at' => now()->addHour(),
        ]);

        try {
            $provider = $gateway === 'stripe'
                ? $this->createStripeCheckout($checkout, $invoice, $user, $config)
                : $this->createMercadoPagoCheckout($checkout, $invoice, $user, $config);
        } catch (ConnectionException) {
            $checkout->update(['status' => 'failed']);
            throw new HttpException(502, 'No fue posible conectar con la pasarela. Inténtalo de nuevo.');
        }

        $checkout->update([
            'provider_reference' => $provider['reference'],
            'checkout_url' => $provider['url'],
            'expires_at' => $provider['expires_at'] ?? $checkout->expires_at,
        ]);

        return $checkout->fresh();
    }

    public function configForOrganization(Organization $organization, string $gateway): array
    {
        $payments = SystemSetting::query()
            ->where('organization_id', $organization->id)
            ->where('key', 'payments')
            ->value('value') ?? [];
        $gatewayConfig = is_array(data_get($payments, "gateways.{$gateway}"))
            ? data_get($payments, "gateways.{$gateway}")
            : [];
        $secretField = $gateway === 'stripe' ? 'secret_key' : 'access_token';
        if (filled($gatewayConfig[$secretField] ?? null)) {
            try {
                $gatewayConfig[$secretField] = Crypt::decryptString($gatewayConfig[$secretField]);
            } catch (\Throwable) {
                throw new HttpException(422, 'No se pudo leer la credencial de la pasarela. Guárdala nuevamente en Ajustes.');
            }
        }
        if (filled($gatewayConfig['webhook_secret'] ?? null)) {
            try {
                $gatewayConfig['webhook_secret'] = Crypt::decryptString($gatewayConfig['webhook_secret']);
            } catch (\Throwable) {
                $gatewayConfig['webhook_secret'] = null;
            }
        }

        return $gatewayConfig;
    }

    public function complete(PaymentCheckoutSession $checkout, string $providerReference): Payment
    {
        return DB::transaction(function () use ($checkout, $providerReference) {
            $session = PaymentCheckoutSession::query()->lockForUpdate()->findOrFail($checkout->id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($session->invoice_id);
            $existing = Payment::query()->where('provider', $session->gateway)->where('provider_reference', $providerReference)->first();
            if ($existing) {
                if ($session->status !== 'completed') {
                    $session->update(['status' => 'completed', 'completed_at' => now()]);
                }
                return $existing;
            }
            if ($session->status === 'completed') {
                throw new HttpException(409, 'La sesión de pago ya fue procesada.');
            }
            if ($invoice->balance_minor !== $session->amount_minor) {
                $session->update(['status' => 'failed']);
                throw new HttpException(422, 'El saldo del recibo cambió antes de confirmar el pago.');
            }

            $payment = Payment::create([
                'organization_id' => $session->organization_id,
                'invoice_id' => $invoice->id,
                'amount_minor' => $session->amount_minor,
                'currency' => $session->currency,
                'paid_at' => now(),
                'method' => 'card',
                'provider' => $session->gateway,
                'provider_reference' => $providerReference,
                'status' => 'succeeded',
                'notes' => "Pago en línea confirmado por {$session->gateway}.",
            ]);
            $invoice->update(['balance_minor' => 0, 'status' => 'paid']);
            $session->update(['status' => 'completed', 'completed_at' => now()]);

            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $session->organization_id,
                'actor_id' => $session->initiated_by,
                'action' => 'payment.online_confirmed',
                'entity_type' => 'payment',
                'entity_id' => $payment->id,
                'after_data' => json_encode(['invoice_id' => $invoice->id, 'gateway' => $session->gateway, 'provider_reference' => $providerReference]),
                'correlation_id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);

            return $payment;
        });
    }

    private function createStripeCheckout(PaymentCheckoutSession $checkout, Invoice $invoice, User $user, array $config): array
    {
        if (blank($config['secret_key'] ?? null)) {
            throw new HttpException(422, 'Configura la clave secreta de Stripe antes de iniciar cobros.');
        }
        $response = Http::asForm()->withBasicAuth($config['secret_key'], '')
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => $this->returnUrl('success', $checkout->id, '{CHECKOUT_SESSION_ID}'),
                'cancel_url' => $this->returnUrl('cancel', $checkout->id),
                'client_reference_id' => $checkout->id,
                'customer_email' => $user->email,
                'line_items[0][price_data][currency]' => strtolower($invoice->currency),
                'line_items[0][price_data][product_data][name]' => "Renta {$invoice->code}",
                'line_items[0][price_data][unit_amount]' => $checkout->amount_minor,
                'line_items[0][quantity]' => 1,
                'metadata[checkout_session_id]' => $checkout->id,
                'metadata[invoice_id]' => $invoice->id,
            ]);
        if ($response->failed() || blank($response->json('url')) || blank($response->json('id'))) {
            $checkout->update(['status' => 'failed']);
            throw new HttpException(422, 'Stripe rechazó la creación del checkout. Revisa las credenciales y la moneda configurada.');
        }

        return ['reference' => $response->json('id'), 'url' => $response->json('url')];
    }

    private function createMercadoPagoCheckout(PaymentCheckoutSession $checkout, Invoice $invoice, User $user, array $config): array
    {
        if (blank($config['access_token'] ?? null)) {
            throw new HttpException(422, 'Configura el access token de Mercado Pago antes de iniciar cobros.');
        }
        $response = Http::acceptJson()->withToken($config['access_token'])
            ->post('https://api.mercadopago.com/checkout/preferences', [
                'items' => [[
                    'title' => "Renta {$invoice->code}", 'quantity' => 1,
                    'unit_price' => round($checkout->amount_minor / 100, 2), 'currency_id' => $invoice->currency,
                ]],
                'payer' => ['email' => $user->email],
                'external_reference' => $checkout->id,
                'notification_url' => $this->webhookUrl('mercado_pago', $checkout->id),
                'back_urls' => [
                    'success' => $this->returnUrl('success', $checkout->id),
                    'failure' => $this->returnUrl('failure', $checkout->id),
                    'pending' => $this->returnUrl('pending', $checkout->id),
                ],
                'auto_return' => 'approved',
            ]);
        $url = Str::startsWith((string) ($config['access_token'] ?? ''), 'TEST-')
            ? $response->json('sandbox_init_point')
            : $response->json('init_point');
        if ($response->failed() || blank($url) || blank($response->json('id'))) {
            $checkout->update(['status' => 'failed']);
            throw new HttpException(422, 'Mercado Pago rechazó la creación del checkout. Revisa las credenciales y la moneda configurada.');
        }

        return ['reference' => $response->json('id'), 'url' => $url];
    }

    private function returnUrl(string $state, string $checkoutId, ?string $providerSession = null): string
    {
        $base = rtrim((string) env('FRONTEND_URL', config('app.url')), '/');
        return "{$base}/?checkout={$state}&payment_session_id={$checkoutId}".($providerSession ? "&session_id={$providerSession}" : '');
    }

    private function webhookUrl(string $gateway, string $checkoutId): string
    {
        return rtrim((string) config('app.url'), '/')."/api/v1/payments/webhooks/{$gateway}?checkout_session={$checkoutId}";
    }
}
