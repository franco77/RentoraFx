<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\AuditTrail;
use App\Services\DocumentStorage;
use App\Services\EventNotifier;
use App\Services\InvoiceLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pagos que comunica el inquilino (por ejemplo, una transferencia). Quedan
 * pendientes y no cambian el saldo hasta que el gestor los confirma.
 */
class PaymentReportController extends Controller
{
    public function __construct(
        private readonly InvoiceLedger $ledger,
        private readonly EventNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    public function store(Request $request, DocumentStorage $documents): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'tenant', 403, 'Solo el inquilino puede comunicar un pago.');
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'reference' => ['nullable', 'string', 'max:160'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        $payment = DB::transaction(function () use ($request, $user, $data, $documents) {
            $invoice = Invoice::query()
                ->where('organization_id', $user->organization_id)
                ->whereHas('lease', fn ($lease) => $lease->where('tenant_id', $user->id))
                ->lockForUpdate()
                ->findOrFail($data['invoice_id']);
            abort_unless(in_array($invoice->status, ['pending', 'overdue'], true), 422, 'Este recibo no tiene saldo pendiente.');
            abort_if($data['amount_minor'] > $invoice->balance_minor, 422, 'El importe supera el saldo pendiente del recibo.');
            abort_if($invoice->payments()->where('status', 'pending')->exists(), 422, 'Ya comunicaste un pago de este recibo. Espera a que lo revisen.');

            $payment = Payment::create([
                'organization_id' => $user->organization_id,
                'invoice_id' => $invoice->id,
                'amount_minor' => $data['amount_minor'],
                'currency' => $invoice->currency,
                'paid_at' => $user->organization->momentFrom($data['paid_at']),
                'method' => 'bank_transfer',
                'provider_reference' => $data['reference'] ?? null,
                'status' => 'pending',
            ]);
            $property = $invoice->lease->property;
            $this->audit->record($request, 'payment.reported', 'payment', $payment->id, ['invoice' => $invoice->code, 'amount_minor' => $payment->amount_minor]);
            $this->notifier->notify($this->notifier->managersOf($property), $property, 'payment_reported', 'Pago por confirmar',
                "{$user->name} comunicó un pago de ".EventNotifier::money($payment->amount_minor, $payment->currency)." del recibo {$invoice->code} ({$property->name}). Revísalo y confírmalo en Cobros y pagos.");
            // Al final: si algo falla antes, no queda ningún archivo huérfano.
            if ($request->hasFile('file')) {
                $documents->store($request->file('file'), $user, [
                    'type' => 'receipt', 'payment_id' => $payment->id, 'lease_id' => $invoice->lease_id,
                    'property_id' => $property->id, 'tenant_id' => $user->id,
                ]);
            }

            return $payment;
        });

        return response()->json(['data' => $payment->only(['id', 'amount_minor', 'currency', 'paid_at', 'status'])], 201);
    }

    public function confirm(Request $request, string $payment): JsonResponse
    {
        return $this->resolve($request, $payment, function (Payment $record, Invoice $invoice) use ($request) {
            abort_if($record->amount_minor > $invoice->balance_minor, 422, 'El importe supera el saldo actual del recibo. Recházalo y registra el importe correcto.');
            $record->update(['status' => 'succeeded']);
            $this->ledger->refreshBalance($invoice);
            $this->audit->record($request, 'payment.confirmed', 'payment', $record->id, ['invoice' => $invoice->code, 'amount_minor' => $record->amount_minor]);

            return ['Pago confirmado', 'Confirmamos tu pago de '.EventNotifier::money($record->amount_minor, $record->currency)." del recibo {$invoice->code}."];
        });
    }

    public function reject(Request $request, string $payment): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return $this->resolve($request, $payment, function (Payment $record, Invoice $invoice) use ($request, $data) {
            $record->update(['status' => 'failed', 'reversed_at' => now(), 'reversed_by' => $request->user()->id, 'reversal_reason' => $data['reason']]);
            $this->audit->record($request, 'payment.rejected', 'payment', $record->id, ['invoice' => $invoice->code, 'reason' => $data['reason']]);

            return ['No pudimos confirmar tu pago', "El pago que comunicaste del recibo {$invoice->code} no se confirmó. Motivo: {$data['reason']}"];
        });
    }

    private function resolve(Request $request, string $payment, callable $action): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para revisar pagos.');
        $record = DB::transaction(function () use ($user, $payment, $action) {
            $found = Payment::query()
                ->where('organization_id', $user->organization_id)
                ->when($user->role === 'owner', fn ($query) => $query->whereHas('invoice.lease.property', fn ($property) => $property->where('owner_id', $user->id)))
                ->findOrFail($payment);
            // Mismo orden de bloqueo que el resto de cobros: primero el recibo.
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($found->invoice_id);
            $record = Payment::query()->lockForUpdate()->findOrFail($found->id);
            abort_unless($record->status === 'pending', 422, 'Este pago ya fue revisado.');
            [$subject, $body] = $action($record, $invoice);
            $this->notifier->notify([$invoice->lease->tenant], $invoice->lease->property, 'payment_reviewed', $subject, $body, $user);

            return $record;
        });

        return response()->json(['data' => $record->only(['id', 'amount_minor', 'currency', 'status', 'reversal_reason'])]);
    }
}
