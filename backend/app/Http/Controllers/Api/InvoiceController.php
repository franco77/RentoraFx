<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\SystemSetting;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\InvoiceLedger;
use App\Services\LeaseInvoiceGenerator;
use App\Services\ReceiptPdfService;
use App\Support\Taxes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly ReceiptPdfService $receiptPdf,
        private readonly InvoiceLedger $ledger,
    ) {}

    public function downloadReceipt(Request $request, string $invoice): Response
    {
        $record = $this->visibleQuery($request->user())
            ->with(['organization', 'lease.property.owner', 'lease.tenant', 'lines', 'payments', 'electronicDocuments' => fn ($query) => $query->visibleTo($request->user())->whereIn('status', ['issued', 'accepted'])->orderBy('created_at')])
            ->findOrFail($invoice);

        $settings = SystemSetting::query()
            ->where('organization_id', $request->user()->organization_id)
            ->get()
            ->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value])
            ->all();

        $pdf = $this->receiptPdf->render($record, $record->organization, $settings);
        $this->audit($request, $record, 'invoice.receipt_downloaded', ['code' => $record->code]);

        return $pdf->download('recibo-'.Str::slug($record->code).'.pdf');
    }

    public function storeCharge(Request $request, string $invoice): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $request->validate([
            'type' => ['required', Rule::in(InvoiceLedger::CHARGE_TYPES)],
            'description' => ['required', 'string', 'max:220'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_profile_id' => ['nullable', 'uuid', Rule::exists('tax_profiles', 'id')->where('organization_id', $request->user()->organization_id)],
        ]);
        $profile = isset($data['tax_profile_id']) ? TaxProfile::findOrFail($data['tax_profile_id']) : null;
        $taxes = $profile
            ? $profile->components
            : Taxes::fromRate((float) ($data['tax_rate'] ?? 0), Taxes::defaultName($request->user()->organization_id));

        return $this->changeCharges($request, $invoice, 'invoice.charge_added', fn (Invoice $record) => $this->ledger
            ->addLine($record, $data['type'], $data['description'], $data['amount_minor'], $taxes, LeaseInvoiceGenerator::exemption($profile)), 201);
    }

    /** Quita un cargo añadido o condona el recargo por mora. La renta no se puede quitar. */
    public function destroyCharge(Request $request, string $invoice, string $line): JsonResponse
    {
        $this->ensureManager($request->user());

        return $this->changeCharges($request, $invoice, 'invoice.charge_removed', function (Invoice $record) use ($line) {
            $charge = $record->lines()->findOrFail($line);
            abort_if($charge->type === 'rent', 422, 'La renta del contrato no se puede quitar del recibo.');
            abort_if($charge->electronic_document_id, 422, 'Este concepto ya está en una factura electrónica. Emite una nota de crédito para rectificarlo.');
            abort_if($this->ledger->paidMinor($record) > $record->total_minor - $charge->total_minor, 422, 'Este cargo ya está pagado. Anula antes el pago que lo cubre.');
            $this->ledger->removeLine($record, $charge);

            return $charge;
        });
    }

    private function changeCharges(Request $request, string $invoice, string $action, callable $change, int $status = 200): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $invoice, $action, $change) {
            $record = $this->visibleQuery($request->user())->lockForUpdate()->findOrFail($invoice);
            abort_unless(in_array($record->status, ['pending', 'overdue'], true), 422, 'Solo se pueden modificar los cargos de recibos pendientes o atrasados.');
            $line = $change($record);
            $this->audit($request, $record, $action, [
                'code' => $record->code, 'type' => $line->type, 'description' => $line->description,
                'amount_minor' => $line->total_minor, 'total_minor' => $record->total_minor,
            ]);

            return $record;
        });

        return response()->json(['data' => $record->load('lines')->only([
            'id', 'code', 'subtotal_minor', 'tax_minor', 'withheld_minor', 'late_fee_minor', 'total_minor', 'balance_minor', 'currency', 'status', 'lines',
        ])], $status);
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para modificar recibos.');
    }

    private function visibleQuery(User $user): Builder
    {
        return Invoice::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereHas('lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id)));
    }

    private function audit(Request $request, Invoice $invoice, string $action, array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $invoice->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'invoice',
            'entity_id' => $invoice->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => null,
            'after_data' => json_encode($after),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
