<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\TaxProfile;
use App\Services\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Combinaciones de impuestos y retenciones que cada organización define para sus contratos. */
class TaxProfileController extends Controller
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_if($request->user()->role === 'tenant', 403, 'No tienes permisos para consultar los impuestos.');

        return response()->json(['data' => TaxProfile::query()
            ->where('organization_id', $request->user()->organization_id)
            ->orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->save($request, new TaxProfile(['organization_id' => $request->user()->organization_id]))], 201);
    }

    /** Los cambios se aplican a los recibos futuros: los emitidos guardan sus impuestos. */
    public function update(Request $request, string $profile): JsonResponse
    {
        return response()->json(['data' => $this->save($request, $this->find($request, $profile))]);
    }

    /** Un perfil en uso se archiva para que sus contratos sigan facturando igual. */
    public function destroy(Request $request, string $profile): JsonResponse
    {
        $this->ensureAdmin($request);
        $record = $this->find($request, $profile);
        DB::transaction(function () use ($request, $record) {
            if (Lease::query()->where('tax_profile_id', $record->id)->exists()) {
                $record->update(['is_active' => false, 'is_default' => false]);
            } else {
                $record->delete();
            }
            $this->audit->record($request, 'tax_profile.deleted', 'tax_profile', $record->id, ['name' => $record->name, 'archived' => $record->exists]);
        });

        return response()->json(null, 204);
    }

    private function save(Request $request, TaxProfile $record): TaxProfile
    {
        $this->ensureAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('tax_profiles', 'name')->where('organization_id', $record->organization_id)->ignore($record->id)],
            'components' => ['present', 'array', 'max:6'],
            'components.*.name' => ['required', 'string', 'max:40'],
            'components.*.rate' => ['required', 'numeric', 'gt:0', 'max:100', 'decimal:0,4'],
            'components.*.kind' => ['required', Rule::in(['added', 'withheld'])],
            'legal_note' => ['nullable', 'string', 'max:500'],
            'exemption_code' => ['nullable', Rule::in(['E', 'Z', 'O', 'AE'])],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $data['components'] = array_map(fn (array $tax) => ['name' => $tax['name'], 'rate' => (float) $tax['rate'], 'kind' => $tax['kind']], array_values($data['components']));
        if (collect($data['components'])->where('kind', 'withheld')->sum('rate') > 100) {
            throw ValidationException::withMessages(['components' => 'Las retenciones no pueden superar el 100 % del importe.']);
        }
        if (! ($data['is_active'] ?? $record->is_active ?? true)) {
            $data['is_default'] = false;
        }

        return DB::transaction(function () use ($request, $record, $data) {
            if ($data['is_default'] ?? false) {
                TaxProfile::query()->where('organization_id', $record->organization_id)->update(['is_default' => false]);
                $record->is_default = false;
                $record->syncOriginalAttribute('is_default');
            }
            $record->fill($data)->save();
            $this->audit->record($request, 'tax_profile.saved', 'tax_profile', $record->id, $data);

            return $record->fresh();
        });
    }

    private function find(Request $request, string $id): TaxProfile
    {
        return TaxProfile::query()->where('organization_id', $request->user()->organization_id)->findOrFail($id);
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403, 'Solo un administrador puede modificar la configuración fiscal.');
    }
}
