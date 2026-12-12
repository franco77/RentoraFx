<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditTrail;
use App\Services\ElectronicInvoicing\InvoicingSettings;
use App\Support\PublicUrl;
use App\Support\RentalRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Formato, numeración y proveedor de la factura electrónica de la organización. */
class ElectronicInvoicingController extends Controller
{
    public function __construct(private readonly InvoicingSettings $settings, private readonly AuditTrail $audit) {}

    public function show(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        return response()->json(['data' => $this->payload($request)]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);
        $request->merge(['credit_series' => mb_strtoupper(trim((string) $request->input('credit_series')))]);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'format' => ['required', Rule::in(InvoicingSettings::FORMATS)],
            'delivery' => ['required', Rule::in(['manual', 'api'])],
            'endpoint' => ['nullable', 'required_if:delivery,api', 'url:http,https', 'max:500'],
            'token' => ['nullable', 'string', 'max:2000'],
            'auto_issue' => ['required', 'boolean'],
            'credit_series' => ['required', 'string', 'max:12', 'regex:/^[A-Z0-9]+$/'],
            'exemption_reason' => ['nullable', 'string', 'max:300'],
            'require_customer_id' => ['required', 'boolean'],
            'electronic_address' => RentalRules::fiscalAddress()['electronic_address'],
        ]);
        $user = $request->user();
        $current = $this->settings->get($user->organization_id);
        if ($data['delivery'] === 'api' && PublicUrl::connection($data['endpoint']) === null) {
            throw ValidationException::withMessages(['endpoint' => 'Usa una dirección https pública que se pueda resolver.']);
        }
        // Una clave guardada no se envía nunca a otro proveedor sin volver a escribirla.
        $sameHost = parse_url((string) $current['endpoint'], PHP_URL_HOST) === parse_url((string) ($data['endpoint'] ?? ''), PHP_URL_HOST);
        if (blank($data['token'] ?? null)) {
            unset($data['token']);
            if (! $sameHost) {
                $data['token'] = null;
            }
        }
        if ($data['enabled'] && ! $current['enabled']) {
            $data['enabled_on'] = $user->organization->localToday()->toDateString();
        }

        DB::transaction(function () use ($request, $user, $data) {
            $user->organization->update(['electronic_address' => $data['electronic_address'] ?? null]);
            $this->settings->save($user->organization_id, $data);
            $this->audit->record($request, 'electronic_invoicing.updated', 'organization', $user->organization_id, [...$data, ...(isset($data['token']) ? ['token' => '[REDACTED]'] : [])]);
        });

        return response()->json(['data' => $this->payload($request)]);
    }

    /** Crea la clave con la que se firman los envíos y las respuestas. Solo se muestra una vez. */
    public function rotateSecret(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);
        $secret = 'rnt_einv_'.Str::random(48);
        $this->settings->save($request->user()->organization_id, ['secret' => $secret]);
        $this->audit->record($request, 'electronic_invoicing.secret_rotated', 'organization', $request->user()->organization_id);

        return response()->json(['data' => ['secret' => $secret]], 201);
    }

    private function payload(Request $request): array
    {
        $organization = $request->user()->organization;
        $settings = $this->settings->get($organization->id);

        return [
            ...collect($settings)->except(['token', 'secret'])->all(),
            'token_configured' => filled($settings['token']),
            'secret_configured' => filled($settings['secret']),
            'connected' => $this->settings->isConnected($settings),
            'electronic_address' => $organization->electronic_address,
            'callback_url' => url("/api/v1/electronic-invoicing/callbacks/{$organization->id}"),
        ];
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403, 'Solo un administrador puede configurar la factura electrónica.');
    }
}
