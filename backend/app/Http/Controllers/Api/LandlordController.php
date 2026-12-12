<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrail;
use App\Support\RentalRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Datos fiscales de quienes tienen propiedades, para emitir documentos en su nombre. */
class LandlordController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->query($request)->orderBy('name')->get()->map($this->payload(...))]);
    }

    public function update(Request $request, string $landlord, AuditTrail $audit): JsonResponse
    {
        $record = $this->query($request)->findOrFail($landlord);
        $request->merge(['invoice_series' => mb_strtoupper(trim((string) $request->input('invoice_series'))) ?: null]);
        $data = $request->validate([
            'legal_name' => ['nullable', 'string', 'max:160'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            ...RentalRules::fiscalAddress(),
            'invoice_series' => ['nullable', 'string', 'max:12', 'regex:/^[A-Z0-9]+$/', Rule::unique('users', 'invoice_series')->where('organization_id', $record->organization_id)->ignore($record->id)],
        ]);
        $record->update($data);
        $audit->record($request, 'landlord.fiscal_updated', 'user', $record->id, ['fields' => array_keys($record->getChanges())]);

        return response()->json(['data' => $this->payload($record->fresh())]);
    }

    private function query(Request $request): Builder
    {
        abort_unless($request->user()->role === 'admin', 403, 'Solo un administrador puede gestionar los datos fiscales de los propietarios.');

        return User::query()->where('organization_id', $request->user()->organization_id)
            ->where(fn (Builder $query) => $query->where('role', 'owner')->orWhereHas('ownedProperties'));
    }

    private function payload(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'legal_name', 'tax_id', 'billing_address', 'billing_country', 'electronic_address', 'invoice_series']);
    }
}
