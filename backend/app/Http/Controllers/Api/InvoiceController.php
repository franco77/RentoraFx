<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ReceiptPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function __construct(private readonly ReceiptPdfService $receiptPdf) {}

    public function downloadReceipt(Request $request, string $invoice): Response
    {
        $record = $this->visibleQuery($request->user())
            ->with(['organization', 'lease.property.owner', 'lease.tenant', 'payments'])
            ->findOrFail($invoice);

        $settings = SystemSetting::query()
            ->where('organization_id', $request->user()->organization_id)
            ->get()
            ->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value])
            ->all();

        $pdf = $this->receiptPdf->render($record, $record->organization, $settings);
        $this->audit($request, $record);

        return $pdf->download('recibo-'.Str::slug($record->code).'.pdf');
    }

    private function visibleQuery(User $user): Builder
    {
        return Invoice::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereHas('lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id)));
    }

    private function audit(Request $request, Invoice $invoice): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $invoice->organization_id,
            'actor_id' => $request->user()->id,
            'action' => 'invoice.receipt_downloaded',
            'entity_type' => 'invoice',
            'entity_id' => $invoice->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => null,
            'after_data' => json_encode(['code' => $invoice->code]),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
