<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentCheckoutSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PaymentReversalService
{
    public function __construct(
        private readonly InvoiceLedger $ledger,
        private readonly PaymentGatewayService $gateways,
    ) {}

    /**
     * Anula un pago manual o reembolsa uno hecho en línea. El pago no se borra:
     * queda registrado con su motivo y el saldo del recibo vuelve a estar pendiente.
     */
    public function reverse(Payment $payment, User $actor, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $actor, $reason) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== 'succeeded') {
                throw new HttpException(422, 'Este pago ya fue anulado o reembolsado.');
            }

            $online = $this->wasPaidOnline($payment);
            $reference = $online ? $this->gateways->refund($payment, $invoice->organization) : null;
            $payment->update([
                'status' => $online ? 'refunded' : 'voided',
                'reversed_at' => now(),
                'reversed_by' => $actor->id,
                'reversal_reason' => $reason,
                'reversal_reference' => $reference,
            ]);
            $this->ledger->refreshBalance($invoice);

            return $payment;
        });
    }

    private function wasPaidOnline(Payment $payment): bool
    {
        return in_array($payment->provider, ['stripe', 'mercado_pago'], true)
            && filled($payment->provider_reference)
            && PaymentCheckoutSession::query()
                ->where('invoice_id', $payment->invoice_id)
                ->where('gateway', $payment->provider)
                ->where('status', 'completed')
                ->exists();
    }
}
