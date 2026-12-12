<?php

namespace App\Services\ElectronicInvoicing;

use App\Models\ElectronicDocument;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Organization;
use App\Models\User;
use App\Services\FiscalIdentity;
use App\Services\InvoiceLedger;
use App\Services\InvoiceNumbering;
use App\Support\Money;
use App\Support\Taxes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Emite facturas y notas de crédito. Cada concepto de un recibo pertenece como
 * mucho a un documento; desde entonces solo se corrige con una nota de crédito.
 * Los métodos que reciben el recibo exigen una transacción con él bloqueado.
 */
class DocumentIssuer
{
    public function __construct(
        private readonly InvoicingSettings $settings,
        private readonly InvoiceNumbering $numbering,
        private readonly FiscalIdentity $identity,
        private readonly InvoiceLedger $ledger,
    ) {}

    /** Documenta los conceptos que aún no están en ninguna factura, o corrige la rechazada. */
    public function issue(Invoice $invoice): ElectronicDocument
    {
        $settings = $this->settings->get($invoice->organization_id);
        abort_unless($settings['enabled'], 422, 'Activa primero la factura electrónica en Configuración.');
        $rejected = $invoice->electronicDocuments()->where('type', 'invoice')->where('status', 'rejected')->latest()->first();
        $keepsLines = $rejected && InvoiceLine::query()->where('electronic_document_id', $rejected->id)->exists();
        $lines = $this->pendingLines($invoice)->get();
        if ($keepsLines) {
            // Ya hay notas de crédito: los importes no pueden cambiar.
            $content = $rejected->payload['lines'];
        } else {
            abort_if($lines->isEmpty(), 422, 'Este recibo no tiene conceptos pendientes de facturar.');
            abort_if($invoice->status === 'cancelled', 422, 'El recibo está anulado.');
            $content = $lines->map(fn (InvoiceLine $line) => $this->lineContent($invoice, $line, $settings))->all();
        }

        $codeIsFree = ! ElectronicDocument::query()->where('organization_id', $invoice->organization_id)->where('code', $invoice->code)->exists();
        $document = $this->write($rejected, $invoice, $settings, [
            'type' => 'invoice',
            'code' => $rejected?->code ?? ($codeIsFree ? $invoice->code : null),
            'lines' => $content,
        ]);
        if (! $keepsLines) {
            InvoiceLine::query()->whereKey($lines->modelKeys())->update(['electronic_document_id' => $document->id]);
        }

        return $document;
    }

    /**
     * Rectifica una factura. $amounts indica la base por concepto; si falta, se
     * rectifica todo lo que quede. Con $keepDebt el recibo no cambia, porque otra
     * factura sustituye a esta.
     *
     * @param  array<string, int>|null  $amounts
     */
    public function credit(ElectronicDocument $document, ?array $amounts, string $reason, bool $keepDebt = false, ?array $metadata = null): ElectronicDocument
    {
        abort_unless($document->type === 'invoice', 422, 'Solo se pueden rectificar facturas.');
        abort_if($document->status === 'rejected', 422, 'Esta factura fue rechazada: corrígela y vuelve a enviarla.');
        $lines = [];
        foreach ($this->remaining($document) as $id => $line) {
            $base = $amounts === null ? $line['base_minor'] : (int) ($amounts[$id] ?? 0);
            abort_if($base > $line['base_minor'], 422, "De «{$line['description']}» solo quedan por rectificar ".Money::format($line['base_minor'], $document->currency).'.');
            if ($base > 0) {
                // Al agotar un concepto se usan los importes restantes, sin diferencias de redondeo.
                $lines[] = $base === $line['base_minor'] ? $line : $this->portion($line, $base, $document->currency);
            }
        }
        abort_if($lines === [], 422, 'Esta factura ya está rectificada por completo.');

        $invoice = $document->invoice;
        $settings = $this->settings->get($document->organization_id);
        $note = $this->write(null, $invoice, $settings, [
            'type' => 'credit_note', 'code' => null, 'lines' => $lines, 'related' => $document, 'reason' => $reason,
        ]);
        if (! $keepDebt) {
            foreach ($lines as $line) {
                $this->ledger->addCredit($invoice, $note->id, $line, $metadata);
            }
            $this->ledger->closeIfEmpty($invoice);
        }

        return $note;
    }

    /** Anula una factura con datos equivocados y emite otra con los actuales, por el mismo importe. */
    public function replace(ElectronicDocument $document, string $reason): array
    {
        $settings = $this->settings->get($document->organization_id);
        abort_unless($settings['enabled'], 422, 'Activa primero la factura electrónica en Configuración.');
        $note = $this->credit($document, null, $reason, true);
        $replacement = $this->write(null, $document->invoice, $settings, ['type' => 'invoice', 'code' => null, 'lines' => $note->payload['lines']]);
        InvoiceLine::query()->where('electronic_document_id', $document->id)->update(['electronic_document_id' => $replacement->id]);

        return [$note, $replacement];
    }

    /** Vuelve a preparar una nota de crédito rechazada con los datos actuales del emisor y del cliente. */
    public function correctCreditNote(ElectronicDocument $note): ElectronicDocument
    {
        return $this->write($note, $note->invoice, $this->settings->get($note->organization_id), [
            'type' => 'credit_note', 'code' => $note->code, 'lines' => $note->payload['lines'], 'related' => $note->related, 'reason' => $note->reason,
        ]);
    }

    /** Importe que queda sin rectificar en cada concepto de una factura. */
    public function remaining(ElectronicDocument $document): array
    {
        $lines = collect($document->payload['lines'])->keyBy('line_id')->all();
        foreach ($document->creditNotes()->get() as $note) {
            foreach ($note->payload['lines'] as $credited) {
                $line = &$lines[$credited['line_id']];
                $line['base_minor'] -= $credited['base_minor'];
                $line['total_minor'] -= $credited['total_minor'];
                foreach ($credited['taxes'] as $index => $tax) {
                    $line['taxes'][$index]['amount_minor'] -= $tax['amount_minor'];
                }
                unset($line);
            }
        }

        return array_filter($lines, fn (array $line) => $line['base_minor'] > 0);
    }

    /** Recibos con conceptos sin factura, emitidos desde que se activó y sin rechazos por corregir. */
    public function pendingInvoices(User|Organization $scope): Builder
    {
        $organizationId = $scope instanceof User ? $scope->organization_id : $scope->id;
        $settings = $this->settings->get($organizationId);

        return Invoice::query()
            ->where('organization_id', $organizationId)
            ->when(! $settings['enabled'], fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->where('status', '!=', 'cancelled')
            ->whereDate('issued_at', '>=', $settings['enabled_on'] ?? today()->toDateString())
            ->whereHas('lines', fn (Builder $line) => $line->whereNull('electronic_document_id')->where('type', '!=', 'late_fee'))
            ->whereDoesntHave('electronicDocuments', fn (Builder $document) => $document->where('status', 'rejected'))
            ->when($scope instanceof User && $scope->role === 'owner', fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->withTrashed()->where('owner_id', $scope->id)))
            ->orderBy('issued_at')->orderBy('code');
    }

    /** @return array{issued: list<string>, blocked: list<array{invoice_id: string, code: string, reason: string}>} */
    public function issuePending(User|Organization $scope, int $limit = 100): array
    {
        $result = ['issued' => [], 'blocked' => []];
        foreach ($this->pendingInvoices($scope)->limit($limit)->get(['id', 'code']) as $pending) {
            try {
                $result['issued'][] = DB::transaction(fn () => $this->issue(Invoice::query()->lockForUpdate()->findOrFail($pending->id)))->id;
            } catch (ValidationException|HttpException $exception) {
                $reason = $exception instanceof ValidationException ? collect($exception->errors())->flatten()->join(' ') : $exception->getMessage();
                $result['blocked'][] = ['invoice_id' => $pending->id, 'code' => $pending->code, 'reason' => $reason];
            }
        }

        return $result;
    }

    private function pendingLines(Invoice $invoice)
    {
        return $invoice->lines()->whereNull('electronic_document_id')->where('type', '!=', 'late_fee');
    }

    private function lineContent(Invoice $invoice, InvoiceLine $line, array $settings): array
    {
        $taxes = $line->taxes ?? Taxes::line((int) $line->unit_amount_minor, Taxes::fromRate((float) $line->tax_rate, Taxes::defaultName($invoice->organization_id)), $invoice->currency)['taxes'];
        $exemption = null;
        if (! collect($taxes)->contains('kind', 'added')) {
            $exemption = data_get($line->metadata, 'exemption') ?? $invoice->lease->taxProfile?->exemption() ?? ['code' => 'E', 'reason' => null];
            $exemption['reason'] = $exemption['reason'] ?: $settings['exemption_reason'];
        }

        return [
            'line_id' => $line->id,
            'type' => $line->type,
            'description' => $line->description,
            'base_minor' => (int) $line->unit_amount_minor,
            'taxes' => array_values($taxes),
            'total_minor' => (int) $line->total_minor,
            'exemption' => $exemption,
        ];
    }

    private function portion(array $line, int $base, string $currency): array
    {
        $amounts = Taxes::line($base, $line['taxes'], $currency);

        return [...$line, 'base_minor' => $base, 'taxes' => $amounts['taxes'], 'total_minor' => $amounts['total_minor']];
    }

    /** @param array{type: string, code: ?string, lines: array, related?: ElectronicDocument, reason?: ?string} $data */
    private function write(?ElectronicDocument $document, Invoice $invoice, array $settings, array $data): ElectronicDocument
    {
        $lease = $invoice->lease()->with(['organization', 'taxProfile', 'property' => fn ($query) => $query->withTrashed(), 'property.owner', 'tenant' => fn ($query) => $query->withTrashed(), 'tenant.tenantProfile'])->firstOrFail();
        $related = $data['related'] ?? null;
        $today = $lease->organization->localToday();
        $taxes = collect($data['lines'])->flatMap(fn (array $line) => $line['taxes'])->all();
        $month = Carbon::parse($invoice->period)->startOfMonth();
        $from = $month->copy()->max($lease->start_date);
        $to = $month->copy()->endOfMonth()->min($lease->end_date)->max($from);
        $texts = $this->identity->documentTexts($invoice->organization_id);
        $payload = [
            'type' => $data['type'],
            'code' => $data['code'],
            'issued_at' => $today->toDateString(),
            'due_at' => $invoice->due_at->toDateString(),
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'currency' => $invoice->currency,
            // Una nota de crédito nombra a las mismas partes que la factura, salvo que se corrija tras un rechazo.
            ...($related && ! $document ? collect($related->payload)->only(['issuer', 'customer'])->all() : $this->identity->parties($lease)),
            'contract_code' => $lease->code,
            'property' => $lease->property->only(['name', 'address_line', 'city', 'region', 'postal_code', 'country']),
            'texts' => $related ? [...$texts, 'title' => 'Nota de crédito'] : $texts,
            'note' => data_get($invoice->fiscal_snapshot, 'legal_note'),
            'reason' => $data['reason'] ?? null,
            'references' => $related ? ['code' => $related->code, 'issued_at' => $related->issued_at->toDateString(), 'official_id' => $related->official_id] : null,
            'lines' => array_values($data['lines']),
            'totals' => [
                'subtotal_minor' => (int) collect($data['lines'])->sum('base_minor'),
                'tax_minor' => Taxes::sum($taxes, 'added'),
                'withheld_minor' => Taxes::sum($taxes, 'withheld'),
                'total_minor' => (int) collect($data['lines'])->sum('total_minor'),
            ],
        ];
        if (! $related) {
            $this->ensureComplete($payload, $settings, $texts['id_label'] ?: 'identificación fiscal');
        }
        $payload['code'] ??= $this->numbering->next($lease, $today, $related ? $settings['credit_series'] : null);

        $xml = UblDocument::render($payload, $settings['format']);
        $connected = $this->settings->isConnected($settings);
        $attributes = [
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'related_document_id' => $related?->id,
            'type' => $data['type'],
            'code' => $payload['code'],
            'issued_at' => $payload['issued_at'],
            'reason' => $payload['reason'],
            'currency' => $invoice->currency,
            ...$payload['totals'],
            'format' => $settings['format'],
            'payload' => $payload,
            'xml' => $xml,
            'xml_hash' => hash('sha256', $xml),
            'revision' => ($document?->revision ?? 0) + 1,
            'status' => $connected ? 'queued' : 'issued',
            'attempts' => 0,
            'next_attempt_at' => $connected ? now() : null,
            'sent_at' => null, 'resolved_at' => null, 'provider_reference' => null, 'official_id' => null, 'verification_url' => null, 'message' => null,
        ];
        $document ??= new ElectronicDocument;
        $document->fill($attributes)->save();

        return $document;
    }

    /** Lo que falta se explica antes de gastar un número. */
    private function ensureComplete(array $payload, array $settings, string $idLabel): void
    {
        ['issuer' => $issuer, 'customer' => $customer, 'lines' => $lines] = $payload;
        $european = $settings['format'] !== 'ubl';
        $codes = collect($lines)->pluck('exemption.code')->filter();
        $problems = array_filter([
            blank($issuer['tax_id']) ? "Falta {$idLabel} del emisor ({$issuer['name']})." : null,
            blank($issuer['address']) ? "Falta el domicilio fiscal del emisor ({$issuer['name']})." : null,
            blank($issuer['country']) || blank($customer['country']) ? 'Falta el país del emisor o del inquilino.' : null,
            blank($customer['tax_id']) && ($settings['require_customer_id'] || $codes->contains('AE')) ? "Falta {$idLabel} del inquilino ({$customer['name']})." : null,
            collect($lines)->contains(fn (array $line) => $line['base_minor'] <= 0) ? 'Todos los conceptos deben tener un importe mayor que cero.' : null,
        ]);
        if ($european) {
            $problems = [...$problems, ...array_filter([
                collect($lines)->contains(fn (array $line) => collect($line['taxes'])->where('kind', 'added')->count() > 1)
                    ? 'El formato europeo admite un solo impuesto por concepto. Usa el formato UBL general o separa los conceptos.' : null,
                collect($lines)->contains(fn (array $line) => ($line['exemption'] ?? null) && $line['exemption']['code'] !== 'Z' && blank($line['exemption']['reason']))
                    ? 'Falta el motivo de exención. Escríbelo como nota legal del perfil de impuestos o en los ajustes de factura electrónica.' : null,
                $codes->contains('O') && ($codes->unique()->count() > 1 || $codes->count() < count($lines))
                    ? 'El formato europeo no permite mezclar conceptos no sujetos con otros en la misma factura.' : null,
            ])];
        }
        if ($settings['format'] === 'peppol' && (blank($issuer['electronic_address']) || blank($customer['electronic_address']))) {
            $problems[] = 'Peppol exige la dirección electrónica del emisor y del inquilino.';
        }
        if ($problems !== []) {
            throw ValidationException::withMessages(['document' => array_values($problems)]);
        }
    }
}
