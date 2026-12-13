<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\EventNotifier;
use App\Services\OwnerStatementService;
use App\Support\PdfLayout;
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

        $organization = $request->user()->organization;
        $settings = SystemSetting::query()->where('organization_id', $organization->id)->get()->pluck('value', 'key')->all();

        return PdfLayout::render('pdf.owner-statement', [
            'statement' => $statement,
            'organization' => $organization,
            'period' => CarbonImmutable::parse("{$statement['month']}-01")->locale('es')->translatedFormat('F \d\e Y'),
            'money' => fn (int $minor) => EventNotifier::money($minor, $statement['currency']),
            'methods' => ['cash' => 'efectivo', 'bank_transfer' => 'transferencia', 'card' => 'tarjeta', 'direct_debit' => 'domiciliación'],
            'generatedAt' => now($organization->timezone)->format('d/m/Y H:i'),
        ], $settings)->download("liquidacion-{$statement['month']}.pdf");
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
