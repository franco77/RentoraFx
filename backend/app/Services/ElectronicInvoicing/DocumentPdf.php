<?php

namespace App\Services\ElectronicInvoicing;

use App\Models\ElectronicDocument;
use App\Models\SystemSetting;
use App\Support\Money;
use App\Support\PdfLayout;
use App\Support\Taxes;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Collection;

/** Versión legible de una factura o nota de crédito, hecha solo con lo que se guardó al emitirla. El logo y el color son los actuales. */
class DocumentPdf
{
    public function render(ElectronicDocument $record): DomPdfWrapper
    {
        $document = $record->payload;
        $money = fn (int $minor) => Money::format($minor, $record->currency);
        $appearance = SystemSetting::query()->where('organization_id', $record->organization_id)->where('key', 'appearance')->first()?->value;
        $isCredit = $record->type === 'credit_note';

        return PdfLayout::render('pdf.electronic-document', [
            'record' => $record,
            'document' => $document,
            'title' => $document['texts']['title'] ?? null ?: ($isCredit ? 'Nota de crédito' : 'Factura'),
            'idLabel' => $document['texts']['id_label'] ?? null ?: 'Identificación fiscal',
            'lines' => array_map(fn (array $line) => ['description' => $line['description'], 'amount' => $money($line['base_minor'])], $document['lines']),
            'subtotal' => $money($record->subtotal_minor),
            'taxes' => collect($document['lines'])->flatMap(fn (array $line) => $line['taxes'])
                ->groupBy(fn (array $tax) => "{$tax['kind']}|{$tax['name']}|{$tax['rate']}")
                ->map(fn (Collection $group) => [
                    'label' => $group[0]['name'].' ('.Taxes::rate($group[0]['rate']).' %)'.($group[0]['kind'] === 'withheld' ? ', retención' : ''),
                    'amount' => $money(($group[0]['kind'] === 'withheld' ? -1 : 1) * (int) $group->sum('amount_minor')),
                ])->values()->all(),
            'total' => $money($record->total_minor),
            'totalLabel' => $isCredit ? 'Total a favor del cliente' : 'Total a pagar',
            'notes' => collect($document['lines'])->pluck('exemption.reason')->push($document['note'], $document['texts']['legal_text'] ?? null)->filter()->unique()->values()->all(),
            'statusLabel' => match ($record->status) {
                'accepted' => 'Aceptada por la administración o su proveedor',
                'rejected' => 'Rechazada: documento sin validez',
                'issued' => null,
                default => 'Pendiente de aceptación',
            },
            'statusClass' => match ($record->status) {
                'accepted' => 'paid',
                'rejected' => 'overdue',
                default => 'muted',
            },
            'qr' => $record->verification_url ? $this->qr($record->verification_url) : null,
            'date' => fn (string $value) => date('d/m/Y', strtotime($value)),
        ], ['appearance' => $appearance]);
    }

    private function qr(string $url): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(140, 1), new SvgImageBackEnd)))->writeString($url));
    }
}
