<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElectronicDocument;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\ElectronicInvoicing\DocumentIssuer;
use App\Services\ElectronicInvoicing\DocumentPdf;
use App\Services\ElectronicInvoicing\DocumentSender;
use App\Services\ElectronicInvoicing\InvoicingSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ElectronicDocumentController extends Controller
{
    public function __construct(
        private readonly DocumentIssuer $issuer,
        private readonly DocumentSender $sender,
        private readonly InvoicingSettings $settings,
        private readonly AuditTrail $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['issued', 'queued', 'sent', 'accepted', 'rejected', 'failed'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $canIssue = $this->settings->canIssue($user);
        $page = ElectronicDocument::query()->visibleTo($user)->select(ElectronicDocument::SUMMARY)
            ->with(['invoice:id,lease_id,code', 'invoice.lease:id,tenant_id,code', 'invoice.lease.tenant' => fn ($query) => $query->withTrashed()->select(['id', 'name'])])
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest()->orderByDesc('code')->paginate($data['per_page'] ?? 15);

        return response()->json([
            'data' => $page->items(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'can_issue' => $canIssue,
            'pending_invoices' => $canIssue ? $this->issuer->pendingInvoices($user)->count() : 0,
        ]);
    }

    public function store(Request $request, string $invoice): JsonResponse
    {
        $user = $this->ensureIssuer($request);
        $document = DB::transaction(function () use ($request, $invoice, $user) {
            $record = Invoice::query()->where('organization_id', $user->organization_id)
                ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->where('owner_id', $user->id)))
                ->lockForUpdate()->findOrFail($invoice);
            $document = $this->issuer->issue($record);
            $this->record($request, 'electronic_document.issued', $document);

            return $document;
        });

        return $this->deliver($document, 201);
    }

    /** Emite de una vez lo pendiente. El envío al proveedor lo completa la tarea programada. */
    public function issuePending(Request $request): JsonResponse
    {
        $result = $this->issuer->issuePending($this->ensureIssuer($request));
        foreach (ElectronicDocument::query()->select(ElectronicDocument::SUMMARY)->whereKey($result['issued'])->get() as $document) {
            $this->record($request, 'electronic_document.issued', $document);
        }

        return response()->json(['data' => ['issued' => count($result['issued']), 'blocked' => $result['blocked']]]);
    }

    public function remaining(Request $request, string $document): JsonResponse
    {
        $this->ensureIssuer($request);
        $record = $this->find($request, $document);
        abort_unless($record->type === 'invoice', 422, 'Solo se pueden rectificar facturas.');

        return response()->json(['data' => array_values(array_map(
            fn (array $line) => collect($line)->only(['line_id', 'description', 'base_minor', 'total_minor'])->all(),
            $this->issuer->remaining($record),
        ))]);
    }

    /** Rectifica toda la factura, parte de ella, o la sustituye por otra con los datos actuales. */
    public function credit(Request $request, string $document): JsonResponse
    {
        $this->ensureIssuer($request);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['full', 'partial', 'replace'])],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
            'lines' => ['required_if:mode,partial', 'array', 'min:1', 'max:50'],
            'lines.*.line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.base_minor' => ['required', 'integer', 'min:1'],
        ]);
        $documents = DB::transaction(function () use ($request, $document, $data) {
            $record = $this->lock($request, $document);
            $documents = match ($data['mode']) {
                'replace' => $this->issuer->replace($record, $data['reason']),
                'full' => [$this->issuer->credit($record, null, $data['reason'])],
                'partial' => [$this->issuer->credit($record, array_column($data['lines'], 'base_minor', 'line_id'), $data['reason'])],
            };
            foreach ($documents as $created) {
                $this->record($request, 'electronic_document.issued', $created, ['mode' => $data['mode'], 'reason' => $data['reason'], 'rectifies' => $record->code]);
            }

            return $documents;
        });
        foreach ($documents as $created) {
            $response = $this->deliver($created, 201);
        }

        return $response;
    }

    /** Reenvía un documento que no llegó, o corrige y reenvía uno rechazado. */
    public function retry(Request $request, string $document): JsonResponse
    {
        $user = $this->ensureIssuer($request);
        $result = DB::transaction(function () use ($request, $document, $user) {
            $record = $this->lock($request, $document);
            if ($record->status === 'rejected') {
                $record = $record->type === 'invoice' ? $this->issuer->issue($record->invoice) : $this->issuer->correctCreditNote($record);
            } else {
                abort_unless(in_array($record->status, ['failed', 'queued', 'issued'], true), 422, 'Este documento ya se entregó al proveedor.');
                abort_unless($this->settings->isConnected($this->settings->get($user->organization_id)), 422, 'Conecta primero un proveedor en Configuración.');
                $sending = $record->status === 'queued' && $record->attempts > 0 && $record->message === null;
                abort_if($sending && $record->next_attempt_at?->isFuture(), 422, 'El documento se está enviando. Espera unos minutos.');
                $record->update(['status' => 'queued', 'attempts' => 0, 'next_attempt_at' => now(), 'message' => null]);
            }
            $this->record($request, 'electronic_document.retried', $record);

            return $record;
        });

        return $this->deliver($result);
    }

    /** Anota el resultado de un documento presentado a mano en el portal de la administración. */
    public function result(Request $request, string $document): JsonResponse
    {
        $this->ensureIssuer($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(['accepted', 'rejected'])],
            'official_id' => ['nullable', 'string', 'max:200'],
            'verification_url' => ['nullable', 'url:http,https', 'max:1000'],
            'message' => ['nullable', 'required_if:status,rejected', 'string', 'max:1000'],
        ]);
        $record = DB::transaction(function () use ($request, $document, $data) {
            $record = $this->lock($request, $document);
            abort_unless(in_array($record->status, ['issued', 'sent', 'failed'], true), 422, 'Este documento ya tiene un resultado o está pendiente de enviarse.');
            $record = $this->sender->resolve($record, $record->revision, $data['status'], $data);
            $this->record($request, "electronic_document.{$data['status']}", $record, ['manual' => true]);

            return $record;
        });

        return response()->json(['data' => $record]);
    }

    public function xml(Request $request, string $document): Response
    {
        $record = $this->find($request, $document);
        $this->record($request, 'electronic_document.downloaded', $record, ['file' => 'xml']);

        return response()->streamDownload(function () use ($record): void {
            echo $record->xml;
        }, Str::slug($record->code).'.xml', ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function pdf(Request $request, string $document, DocumentPdf $pdf): Response
    {
        $record = $this->find($request, $document);
        $this->record($request, 'electronic_document.downloaded', $record, ['file' => 'pdf']);

        return $pdf->render($record)->download(Str::slug($record->code).'.pdf');
    }

    /** Lo intenta enseguida para mostrar el resultado; si falla, sigue la tarea programada. */
    private function deliver(ElectronicDocument $document, int $status = 200): JsonResponse
    {
        if ($document->status === 'queued') {
            $this->sender->send($document->id);
            $document->refresh();
        }

        return response()->json(['data' => $document->withoutRelations()], $status);
    }

    private function find(Request $request, string $id): ElectronicDocument
    {
        return ElectronicDocument::query()->visibleTo($request->user())->findOrFail($id);
    }

    /** Bloquea primero el recibo, igual que el resto de operaciones que cambian importes. */
    private function lock(Request $request, string $id): ElectronicDocument
    {
        $invoice = Invoice::query()->lockForUpdate()->findOrFail($this->find($request, $id)->invoice_id);

        return $this->find($request, $id)->setRelation('invoice', $invoice);
    }

    private function ensureIssuer(Request $request): User
    {
        abort_unless($this->settings->canIssue($request->user()), 403, 'No tienes permisos para emitir facturas electrónicas.');

        return $request->user();
    }

    private function record(Request $request, string $action, ElectronicDocument $document, array $extra = []): void
    {
        $this->audit->record($request, $action, 'electronic_document', $document->id, [
            'code' => $document->code, 'type' => $document->type, 'status' => $document->status, 'total_minor' => $document->total_minor, 'currency' => $document->currency, ...$extra,
        ]);
    }
}
