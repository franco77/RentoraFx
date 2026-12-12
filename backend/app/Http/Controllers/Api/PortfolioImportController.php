<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditTrail;
use App\Services\Import\PortfolioImporter;
use App\Services\Import\PortfolioWorkbook;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PortfolioImportController extends Controller
{
    public function template(Request $request, PortfolioWorkbook $workbook): BinaryFileResponse
    {
        $this->ensureManager($request);
        $path = (string) tempnam(sys_get_temp_dir(), 'rentora');
        $workbook->writeTemplate($path, $request->user()->role === 'admin');

        return response()->download($path, 'plantilla-rentora.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Sin «confirm» solo revisa el archivo. Al confirmar lo vuelve a validar entero. */
    public function store(Request $request, PortfolioImporter $importer, AuditTrail $audit): JsonResponse
    {
        $this->ensureManager($request);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx'],
            'confirm' => ['nullable', 'boolean'],
        ]);
        set_time_limit(120);

        try {
            $report = $importer->run($data['file']->getRealPath(), $request->user(), $request->boolean('confirm'));
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Otra persona ha creado un registro con el mismo código o correo. Revisa el archivo otra vez.');
        }
        if ($report['committed']) {
            $audit->record($request, 'portfolio.imported', 'organization', $request->user()->organization_id, collect($report['sheets'])->pluck('new', 'key')->all());
        }

        return response()->json(['data' => $report], $report['committed'] ? 201 : 200);
    }

    private function ensureManager(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['admin', 'owner'], true), 403, 'No tienes permisos para importar datos.');
    }
}
