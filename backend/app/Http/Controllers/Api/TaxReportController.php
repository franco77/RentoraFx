<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditTrail;
use App\Services\TaxReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxReportController extends Controller
{
    public function __construct(private readonly TaxReportService $report) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->report->summary($request->user(), ...$this->filters($request))]);
    }

    public function download(Request $request, AuditTrail $audit): StreamedResponse
    {
        $filters = $this->filters($request);
        $rows = $this->report->book($request->user(), ...$filters);
        $audit->record($request, 'report.tax_book_exported', 'organization', $request->user()->organization_id, $filters);

        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            $write = fn (array $row) => fputcsv($stream, array_map($this->cell(...), $row), ';', '"', '');
            $amount = fn (int $minor) => number_format($minor / 100, 2, ',', '');
            $write(['Número', 'Fecha', 'Emisor', 'Id. fiscal emisor', 'Cliente', 'Id. fiscal cliente', 'Base', 'Impuestos', 'Retenciones', 'Recargos', 'Total', 'Moneda', 'Documento', 'Rectifica a']);
            foreach ($rows as $row) {
                $write([
                    $row['code'], $row['issued_at'], $row['issuer']['name'], $row['issuer']['tax_id'], $row['customer']['name'], $row['customer']['tax_id'],
                    $amount($row['base_minor']), $amount($row['added_minor']), $amount(-$row['withheld_minor']),
                    $amount($row['late_fee_minor']), $amount($row['total_minor']), $row['currency'], $row['kind'], $row['rectifies'],
                ]);
            }
            fclose($stream);
        }, "impuestos-{$filters['from']}-a-{$filters['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Excel ejecutaría como fórmula un nombre que empiece por estos signos. */
    private function cell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+@\t\r]|^-(?![\d.,]+$)/', $value) ? "'{$value}" : $value;
    }

    /** @return array{from: string, to: string, ownerId: ?string} */
    private function filters(Request $request): array
    {
        $user = $request->user();
        abort_if($user->role === 'tenant', 403, 'No tienes permisos para consultar los impuestos.');
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'owner_id' => ['nullable', 'uuid'],
        ]);

        return ['from' => $data['from'], 'to' => $data['to'], 'ownerId' => $user->role === 'owner' ? $user->id : ($data['owner_id'] ?? null)];
    }
}
