<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\EventNotifier;
use App\Services\OwnerStatementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OwnerStatementController extends Controller
{
    public function __construct(private readonly OwnerStatementService $statements) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->statement($request)]);
    }

    public function download(Request $request, AuditTrail $audit): Response
    {
        $statement = $this->statement($request);
        $audit->record($request, 'report.owner_statement_downloaded', 'user', $statement['owner']['id'], ['month' => $statement['month']]);

        return Pdf::loadView('pdf.owner-statement', [
            'statement' => $statement,
            'organization' => $request->user()->organization,
            'period' => CarbonImmutable::parse("{$statement['month']}-01")->locale('es')->translatedFormat('F Y'),
            'money' => fn (int $minor) => EventNotifier::money($minor, $statement['currency']),
        ])->setPaper('a4')->download("liquidacion-{$statement['month']}.pdf");
    }

    private function statement(Request $request): array
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para consultar liquidaciones.');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'owner_id' => [$user->role === 'admin' ? 'required' : 'nullable', 'uuid'],
        ]);
        $owner = $user->role === 'owner'
            ? $user
            : User::query()->where('organization_id', $user->organization_id)->where('role', '!=', 'tenant')->findOrFail($data['owner_id']);

        return $this->statements->build($owner, CarbonImmutable::parse("{$data['month']}-01"));
    }
}
