<?php

namespace App\Services\ElectronicInvoicing;

use App\Models\ElectronicDocument;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\PublicUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Entrega los documentos al proveedor autorizado de cada país, que los firma y los
 * presenta. El contrato es el mismo para todos: docs/ELECTRONIC_INVOICING.md.
 */
class DocumentSender
{
    /** Minutos de espera tras cada intento fallido; al agotarse hay que reintentar a mano. */
    private const BACKOFF = [5, 15, 60, 240, 720, 1440];

    private const FINAL = ['accepted', 'rejected'];

    public function __construct(private readonly InvoicingSettings $settings) {}

    /** @return array{sent: int, failed: int} */
    public function sendDue(int $limit = 50): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        $ids = ElectronicDocument::query()->where('status', 'queued')->where('next_attempt_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('related_document_id')->orWhereHas('related', fn ($related) => $related->whereIn('status', ['accepted', 'issued'])))
            ->orderBy('created_at')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $document = $this->send($id);
            if ($document) {
                $result[in_array($document->status, ['sent', 'accepted'], true) ? 'sent' : 'failed']++;
            }
        }

        return $result;
    }

    /** Devuelve null si no toca enviarlo o si otro proceso ya lo está haciendo. */
    public function send(string $id): ?ElectronicDocument
    {
        $document = ElectronicDocument::query()->with('related')->find($id);
        // Una nota de crédito espera a que se acepte la factura que rectifica.
        if (! $document || ($document->related && ! in_array($document->related->status, ['accepted', 'issued'], true))) {
            return null;
        }
        // La reserva evita envíos dobles y caduca sola si el proceso se interrumpe.
        $claimed = ElectronicDocument::query()->whereKey($id)->where('status', 'queued')->where('next_attempt_at', '<=', now())
            ->update(['attempts' => DB::raw('attempts + 1'), 'next_attempt_at' => now()->addMinutes(10)]);
        if (! $claimed) {
            return null;
        }
        $document->refresh();
        $settings = $this->settings->get($document->organization_id);
        if (! $this->settings->isConnected($settings)) {
            return $this->resolve($document, $document->revision, 'failed', ['message' => 'La conexión con el proveedor está desactivada.']);
        }
        $connection = PublicUrl::connection($settings['endpoint']);
        if ($connection === null) {
            return $this->resolve($document, $document->revision, 'failed', ['message' => 'La dirección del proveedor no es válida o no es pública.']);
        }

        $body = json_encode([
            'id' => $document->id,
            'revision' => $document->revision,
            'format' => $document->format,
            'document' => [...$document->payload, 'references' => $document->related
                ? [...$document->payload['references'], 'official_id' => $document->related->official_id, 'provider_reference' => $document->related->provider_reference]
                : null],
            'xml' => base64_encode($document->xml),
            'xml_sha256' => $document->xml_hash,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        try {
            $response = Http::acceptJson()->withOptions($connection)->connectTimeout(5)->timeout(20)
                ->withHeaders(array_filter([
                    'Authorization' => $settings['token'] ? "Bearer {$settings['token']}" : null,
                    'Idempotency-Key' => "{$document->id}-{$document->revision}",
                    'X-Rentora-Signature' => self::signature($body, $settings['secret'], time()),
                ]))
                ->withBody($body, 'application/json')->post($settings['endpoint']);
        } catch (ConnectionException) {
            return $this->postpone($document, 'No se pudo conectar con el proveedor.');
        }

        return $this->interpret($document, $response);
    }

    public static function signature(string $body, string $secret, int $timestamp): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    public static function isSigned(string $body, string $header, string $secret): bool
    {
        if (! preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', $header, $parts) || abs(time() - (int) $parts[1]) > 300) {
            return false;
        }

        return hash_equals(self::signature($body, $secret, (int) $parts[1]), $header);
    }

    /**
     * Anota la respuesta del proveedor, venga de donde venga. Una respuesta
     * definitiva no se cambia, y la de una versión anterior se ignora.
     *
     * @param  array{reference?: mixed, official_id?: mixed, verification_url?: mixed, message?: mixed}  $data
     */
    public function resolve(ElectronicDocument $document, int $revision, string $status, array $data): ElectronicDocument
    {
        return DB::transaction(function () use ($document, $revision, $status, $data) {
            Invoice::query()->lockForUpdate()->findOrFail($document->invoice_id);
            $record = ElectronicDocument::query()->lockForUpdate()->findOrFail($document->id);
            if ($record->revision !== $revision || in_array($record->status, self::FINAL, true) || ($status === 'failed' && $record->status === 'sent')) {
                return $record;
            }
            $text = fn (string $key, int $length) => is_scalar($data[$key] ?? null) && filled($data[$key]) ? mb_substr((string) $data[$key], 0, $length) : null;
            $url = $text('verification_url', 1001);
            $record->update([
                'status' => $status,
                'sent_at' => $status === 'failed' ? $record->sent_at : ($record->sent_at ?? now()),
                'resolved_at' => in_array($status, self::FINAL, true) ? now() : null,
                'next_attempt_at' => null,
                'provider_reference' => $text('reference', 160) ?? $record->provider_reference,
                'official_id' => $text('official_id', 200) ?? $record->official_id,
                'verification_url' => $url && strlen($url) <= 1000 && preg_match('#^https?://#i', $url) ? $url : $record->verification_url,
                'message' => $text('message', 1000),
            ]);
            $credited = $record->creditNotes()->exists() || InvoiceLine::query()->where('invoice_id', $record->invoice_id)->where('type', 'credit')->exists();
            if ($status === 'rejected' && $record->type === 'invoice' && ! $credited) {
                // Una factura rechazada no llegó a existir: sus conceptos se pueden volver a modificar.
                InvoiceLine::query()->where('electronic_document_id', $record->id)->update(['electronic_document_id' => null]);
            }

            return $record;
        });
    }

    private function interpret(ElectronicDocument $document, Response $response): ElectronicDocument
    {
        $data = is_array($response->json()) ? $response->json() : [];
        $code = $response->status();
        if ($response->successful()) {
            $status = in_array($data['status'] ?? null, self::FINAL, true) ? $data['status'] : 'sent';

            return $this->resolve($document, $document->revision, $status, $data);
        }
        if ($code === 400 || $code === 422) {
            return $this->resolve($document, $document->revision, 'rejected', ['message' => 'El proveedor no admite el documento.', ...$data]);
        }
        if ($code >= 500 || in_array($code, [408, 409, 425, 429], true)) {
            return $this->postpone($document, "El proveedor no está disponible (código {$code}).");
        }

        return $this->resolve($document, $document->revision, 'failed', ['message' => "El proveedor rechazó la conexión (código {$code}). Revisa la dirección y la clave."]);
    }

    private function postpone(ElectronicDocument $document, string $message): ElectronicDocument
    {
        $delay = self::BACKOFF[$document->attempts - 1] ?? null;
        if ($delay === null) {
            return $this->resolve($document, $document->revision, 'failed', ['message' => $message]);
        }
        // Solo si nadie ha anotado un resultado mientras tanto.
        ElectronicDocument::query()->whereKey($document->id)->where('status', 'queued')->where('revision', $document->revision)
            ->update(['next_attempt_at' => now()->addMinutes($delay), 'message' => $message]);

        return $document->refresh();
    }
}
