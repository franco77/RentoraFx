<?php

namespace App\Services;

use App\Models\HandoverItem;
use App\Models\HandoverPhoto;
use App\Models\HandoverReport;
use App\Support\PdfLayout;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Facades\Storage;

class HandoverPdf
{
    public function __construct(private readonly FiscalIdentity $identity) {}

    public function render(HandoverReport $report, array $settings = []): DomPdfWrapper
    {
        $report->loadMissing(['items', 'photos', 'lease.organization', 'lease.property.owner', 'lease.tenant.tenantProfile']);
        $lease = $report->lease;
        $isExit = $report->type === 'check_out';
        $disk = Storage::disk('local');
        $items = $report->items->keyBy('id');
        $photos = $report->photos
            ->filter(fn (HandoverPhoto $photo) => $disk->exists($photo->thumbnail_key))->values()
            ->map(function (HandoverPhoto $photo, int $index) use ($disk, $items) {
                $item = $items->get($photo->handover_item_id);

                return [
                    'number' => $index + 1,
                    'item_id' => $photo->handover_item_id,
                    'label' => $item ? "{$item->area}, {$item->name}" : 'General',
                    'data' => 'data:image/jpeg;base64,'.base64_encode($disk->get($photo->thumbnail_key)),
                    // Cabe en una celda de 4 por fila sin deformarse: las verticales se limitan por la altura.
                    'fit' => $photo->height > $photo->width ? 'height: 110pt' : 'width: 118pt',
                ];
            });

        return PdfLayout::render('pdf.handover', [
            'report' => $report,
            'lease' => $lease,
            'organization' => $lease->organization,
            'isExit' => $isExit,
            'title' => $isExit ? 'Acta de salida e inventario' : 'Acta de entrega e inventario',
            'landlord' => $this->identity->landlord($lease),
            'customer' => $this->identity->person($lease->tenant),
            'idLabel' => data_get($settings, 'tax.id_label') ?: 'Identificación fiscal',
            'conditions' => HandoverItem::CONDITIONS,
            'areas' => $report->items->groupBy('area'),
            'photos' => $photos,
            'generatedAt' => now($lease->organization->timezone)->format('d/m/Y H:i'),
            'respondedAt' => $report->responded_at?->setTimezone($lease->organization->timezone)->format('d/m/Y H:i'),
        ], $settings);
    }
}
