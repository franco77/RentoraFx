<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentCheckoutSession;
use App\Services\PaymentGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, PaymentGatewayService $gateways): JsonResponse
    {
        abort_unless(in_array($gateway, ['stripe', 'mercado_pago'], true), 404);
        $payload = $request->json()->all();
        $checkoutId = $gateway === 'stripe'
            ? data_get($payload, 'data.object.metadata.checkout_session_id')
            : $request->query('checkout_session');
        $checkout = filled($checkoutId) ? PaymentCheckoutSession::query()->with('invoice.organization')->find($checkoutId) : null;
        if (! $checkout || $checkout->gateway !== $gateway) {
            return response()->json(['message' => 'Sesión de pago desconocida.'], 404);
        }
        $config = $gateways->configForOrganization($checkout->invoice->organization, $gateway);
        $eventId = $gateway === 'stripe'
            ? (string) (data_get($payload, 'id') ?: Str::uuid())
            : (string) (data_get($payload, 'data.id') ?: Str::uuid());
        $valid = $gateway === 'stripe'
            ? $this->validStripeSignature($request, $config['webhook_secret'] ?? null)
            : $this->validMercadoPagoSignature($request, $config['webhook_secret'] ?? null, $eventId);

        // Un aviso sin firma válida no deja rastro que pueda bloquear al auténtico.
        if (! $valid) {
            Log::warning('Webhook de pago con firma inválida.', ['gateway' => $gateway, 'event_id' => $eventId]);

            return response()->json(['message' => 'Firma de webhook inválida.'], 401);
        }
        if ($gateway === 'mercado_pago' && data_get($payload, 'type') !== 'payment') {
            return response()->json(['received' => true]);
        }

        DB::table('payment_webhooks')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'provider' => $gateway, 'event_id' => $eventId,
            'signature_valid' => true, 'payload' => json_encode($payload), 'created_at' => now(),
        ]);
        // Solo se descartan los avisos ya procesados: Mercado Pago repite el mismo
        // identificador cuando un pago pasa de pendiente a aprobado.
        if (DB::table('payment_webhooks')->where('provider', $gateway)->where('event_id', $eventId)->whereNotNull('processed_at')->exists()) {
            return response()->json(['received' => true]);
        }

        if ($gateway === 'stripe' && in_array(data_get($payload, 'type'), ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true) && data_get($payload, 'data.object.payment_status') === 'paid') {
            abort_unless((int) data_get($payload, 'data.object.amount_total') === PaymentGatewayService::stripeAmount($checkout), 422, 'El importe del webhook no coincide con el recibo.');
            $gateways->complete($checkout, (string) (data_get($payload, 'data.object.payment_intent') ?: data_get($payload, 'data.object.id')));
        }
        if ($gateway === 'mercado_pago') {
            $paymentId = (string) data_get($payload, 'data.id');
            $response = Http::acceptJson()->withToken($config['access_token'])->get("https://api.mercadopago.com/v1/payments/{$paymentId}");
            abort_unless($response->successful(), 502, 'No se pudo consultar el pago en Mercado Pago.');
            if ($response->json('status') !== 'approved') {
                return response()->json(['received' => true, 'status' => 'waiting_approval']);
            }
            abort_unless($response->json('external_reference') === $checkout->id && (int) round(((float) $response->json('transaction_amount')) * 100) === $checkout->amount_minor, 422, 'El pago de Mercado Pago no coincide con el recibo.');
            $gateways->complete($checkout, $paymentId);
        }
        DB::table('payment_webhooks')->where('provider', $gateway)->where('event_id', $eventId)->update(['processed_at' => now()]);

        return response()->json(['received' => true]);
    }

    private function validStripeSignature(Request $request, ?string $secret): bool
    {
        if (blank($secret) || blank($header = $request->header('Stripe-Signature'))) {
            return false;
        }
        parse_str(str_replace(',', '&', $header), $signature);
        $timestamp = $signature['t'] ?? null;
        $signatures = array_filter(explode(',', $header), fn (string $part) => str_starts_with($part, 'v1='));
        if (! $timestamp || abs(time() - (int) $timestamp) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', "{$timestamp}.".$request->getContent(), $secret);
        foreach ($signatures as $entry) {
            if (hash_equals($expected, substr($entry, 3))) {
                return true;
            }
        }

        return false;
    }

    private function validMercadoPagoSignature(Request $request, ?string $secret, string $paymentId): bool
    {
        if (blank($secret) || blank($header = $request->header('x-signature'))) {
            return false;
        }
        $parts = collect(explode(',', $header))->mapWithKeys(function (string $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);

            return [$key => $value];
        });
        $timestamp = $parts->get('ts');
        $signature = $parts->get('v1');
        if (blank($timestamp) || blank($signature)) {
            return false;
        }
        $manifest = "id:{$paymentId};request-id:".$request->header('x-request-id').";ts:{$timestamp};";

        return hash_equals(hash_hmac('sha256', $manifest, $secret), $signature);
    }
}
