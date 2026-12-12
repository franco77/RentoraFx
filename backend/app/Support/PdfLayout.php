<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Str;

/** Aspecto común de contratos, recibos y liquidaciones. Los estilos están en pdf/partials/styles. */
class PdfLayout
{
    /** Margen lateral de la página, en puntos. Lo usan la hoja de estilos y el número de página. */
    public const MARGIN = 46;

    public static function render(string $view, array $data, array $settings): DomPdfWrapper
    {
        $pdf = Pdf::loadView($view, [...$data, ...self::branding($settings), 'pageMargin' => self::MARGIN])->setPaper('a4');
        $pdf->render();

        $domPdf = $pdf->getDomPDF();
        $canvas = $domPdf->getCanvas();
        $font = $domPdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $pages = $canvas->get_page_count();
        $width = $domPdf->getFontMetrics()->getTextWidth("Página {$pages} de {$pages}", $font, 6.5);
        $canvas->page_text($canvas->get_width() - self::MARGIN - $width, $canvas->get_height() - 41, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 6.5, [0.36, 0.4, 0.48]);

        return $pdf;
    }

    /** @return array{accent: string, logoDataUrl: ?string, footerText: string} */
    private static function branding(array $settings): array
    {
        $accent = data_get($settings, 'appearance.accent');
        $logo = data_get($settings, 'appearance.logo_data_url');
        $validLogo = is_string($logo) && strlen($logo) <= 3 * 1024 * 1024 && preg_match('#^data:image/(png|jpe?g|webp);base64,#', $logo);

        return [
            'accent' => is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? $accent : '#3874ff',
            'logoDataUrl' => $validLogo ? $logo : null,
            'footerText' => Str::limit((string) data_get($settings, 'documents.footer_text', 'Documento generado por Rentora'), 160, ''),
        ];
    }
}
