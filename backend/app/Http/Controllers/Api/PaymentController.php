<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\EventNotifier;
use App\Services\InvoiceLedger;
use App\Services\PaymentReversalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function __construct(private readonly InvoiceLedger $ledger, private readonly EventNotifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['succeeded', 'pending', 'failed', 'refunded', 'voided'])],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $this->visibleQuery($request->user())->with($this->relations());
        $query->when($request->status, fn (Builder $query, string $status) => $query->where('status', $status));
        $query->when($request->search, function (Builder $query, string $search) {
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn (Builder $nested) => $nested
                ->where('provider_reference', $operator, "%{$search}%")
                ->orWhereHas('invoice', fn (Builder $invoice) => $invoice->where('code', $operator, "%{$search}%")
                    ->orWhereHas('lease.tenant', fn (Builder $tenant) => $tenant->where('name', $operator, "%{$search}%"))));
        });

        return response()->json($this->mapPaginator($query->latest('paid_at')->paginate($request->integer('per_page', 15))));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'owner'], true), 403, 'No tienes permisos para registrar pagos manuales.');
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'card', 'direct_debit', 'other'])],
            'paid_at' => ['nullable', 'date'],
            'provider' => ['nullable', 'string', 'max:40'],
            'provider_reference' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_unless(in_array($data['method'], $this->allowedMethods($request->user()), true), 422, 'El método de pago seleccionado no está habilitado en la configuración de la organización.');
        $idempotencyKey = $data['idempotency_key'] ?? $request->header('Idempotency-Key');
        if ($idempotencyKey) {
            $existing = Payment::query()
                ->where('organization_id', $request->user()->organization_id)
                ->where('idempotency_key', $idempotencyKey)
                ->with($this->relations())
                ->first();
            if ($existing) {
                return response()->json(['data' => $this->payload($existing), 'idempotent' => true]);
            }
        }

        $payment = DB::transaction(function () use ($request, $data, $idempotencyKey) {
            $invoice = $this->visibleInvoiceQuery($request->user())
                ->lockForUpdate()
                ->findOrFail($data['invoice_id']);
            if (! in_array($invoice->status, ['pending', 'overdue'], true) || $invoice->balance_minor < 1) {
                abort(422, 'El recibo ya no admite nuevos pagos.');
            }
            if ($data['amount_minor'] > $invoice->balance_minor) {
                abort(422, 'El importe supera el saldo pendiente del recibo.');
            }

            $payment = Payment::create([
                'organization_id' => $request->user()->organization_id,
                'invoice_id' => $invoice->id,
                'amount_minor' => $data['amount_minor'],
                'currency' => $invoice->currency,
                'paid_at' => isset($data['paid_at']) ? $request->user()->organization->momentFrom($data['paid_at']) : now(),
                'method' => $data['method'],
                'provider' => $data['provider'] ?? null,
                'provider_reference' => $data['provider_reference'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'status' => 'succeeded',
                'notes' => $data['notes'] ?? null,
            ]);

            $this->ledger->refreshBalance($invoice);
            $this->audit($request, $payment, $invoice, $invoice->balance_minor);
            $this->notifyTenant($payment, $invoice, 'payment_received', 'Pago recibido', 'Registramos tu pago de %s del recibo %s.', $request->user());

            return $payment;
        });

        return response()->json(['data' => $this->payload($payment->load($this->relations()))], 201);
    }

    /** Anula un pago manual mal registrado o reembolsa uno cobrado en línea. */
    public function reverse(Request $request, string $payment, PaymentReversalService $reversals): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'owner'], true), 403, 'No tienes permisos para anular pagos.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $record = $reversals->reverse($this->visibleQuery($request->user())->findOrFail($payment), $request->user(), $data['reason']);
        $record->load($this->relations());
        $this->audit($request, $record, $record->invoice, $record->invoice->balance_minor, "payment.{$record->status}");
        $record->status === 'refunded'
            ? $this->notifyTenant($record, $record->invoice, 'payment_refunded', 'Pago reembolsado', 'Reembolsamos tu pago de %s del recibo %s.', $request->user())
            : $this->notifyTenant($record, $record->invoice, 'payment_voided', 'Pago anulado', 'Se anuló el registro de tu pago de %s del recibo %s.', $request->user());

        return response()->json(['data' => $this->payload($record)]);
    }

    private function notifyTenant(Payment $payment, Invoice $invoice, string $event, string $subject, string $body, User $actor): void
    {
        $lease = $invoice->lease()->with(['tenant', 'property'])->firstOrFail();
        $this->notifier->notify([$lease->tenant], $lease->property, $event, $subject,
            sprintf($body, EventNotifier::money((int) $payment->amount_minor, $payment->currency), $invoice->code), $actor);
    }

    private function visibleQuery(User $user): Builder
    {
        return Payment::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('invoice.lease.property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereHas('invoice.lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id)));
    }

    private function visibleInvoiceQuery(User $user): Builder
    {
        return Invoice::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereHas('lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id)));
    }

    private function relations(): array
    {
        return [
            'invoice:id,lease_id,code,due_at,total_minor,balance_minor,currency,status',
            'invoice.lease:id,property_id,tenant_id,code',
            'invoice.lease.property:id,name,code',
            'invoice.lease.tenant:id,name,email',
            'documents:id,payment_id,name',
        ];
    }

    private function allowedMethods(User $user): array
    {
        $methods = SystemSetting::query()
            ->where('organization_id', $user->organization_id)
            ->where('key', 'payments')
            ->value('value')['methods'] ?? null;
        $allowed = array_values(array_intersect(
            is_array($methods) ? $methods : [],
            ['cash', 'bank_transfer', 'card', 'direct_debit'],
        ));

        return $allowed ?: ['cash', 'bank_transfer', 'card', 'direct_debit'];
    }

    private function payload(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'paid_at' => $payment->paid_at,
            'method' => $payment->method,
            'provider' => $payment->provider,
            'provider_reference' => $payment->provider_reference,
            'status' => $payment->status,
            'notes' => request()->user()?->role === 'tenant' ? null : $payment->notes,
            'reversed_at' => $payment->reversed_at,
            'reversal_reason' => $payment->reversal_reason,
            'documents' => $payment->documents,
            'invoice' => $payment->invoice,
        ];
    }

    private function mapPaginator(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'data' => collect($paginator->items())->map(fn (Payment $payment) => $this->payload($payment))->values(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function audit(Request $request, Payment $payment, Invoice $invoice, int $remainingBalance, string $action = 'payment.created'): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'payment',
            'entity_id' => $payment->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'after_data' => json_encode([
                'payment' => $payment->toArray(),
                'invoice_id' => $invoice->id,
                'remaining_balance_minor' => $remainingBalance,
            ]),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
