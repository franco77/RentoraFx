<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OwnerPayout;
use App\Models\Property;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\EventNotifier;
use App\Services\OwnerStatementService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Pagos de la liquidación. Solo los registra el administrador: el propietario es quien cobra. */
class OwnerPayoutController extends Controller
{
    public function __construct(
        private readonly OwnerStatementService $statements,
        private readonly EventNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $admin = $this->admin($request);
        $today = $admin->organization->localToday();
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.$today->format('Y-m')],
            'owner_id' => ['required', 'uuid'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'card', 'direct_debit', 'other'])],
            'reference' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $month = CarbonImmutable::parse("{$data['month']}-01");

        $statement = DB::transaction(function () use ($request, $admin, $data, $month) {
            $owner = $this->owner($admin, $data['owner_id']);
            $statement = $this->statements->build($owner, $month);
            $pending = $statement['settlement']['pending_minor'];
            abort_if($pending <= 0, 422, 'Esta liquidación no tiene nada pendiente de pagar.');
            abort_if($data['amount_minor'] > $pending, 422, 'El importe supera lo pendiente de pagar: '.Money::format($pending, $statement['currency']).'.');

            $payout = OwnerPayout::create([
                ...$data,
                'month' => $month->toDateString(),
                'organization_id' => $admin->organization_id,
                'currency' => $statement['currency'],
                'created_by' => $admin->id,
            ]);
            $this->statements->freezeFees($owner);
            $this->audit->record($request, 'owner_payout.created', 'owner_payout', $payout->id, $payout->only(['owner_id', 'month', 'amount_minor', 'currency', 'paid_at']));

            $property = Property::withTrashed()->where('owner_id', $owner->id)->first();
            if ($property) {
                $period = $month->locale('es')->translatedFormat('F \d\e Y');
                $this->notifier->notify([$owner], $property, 'owner_payout', "Pago de tu liquidación de {$period}",
                    'Se ha registrado un pago de '.Money::format($payout->amount_minor, $payout->currency)." por tu liquidación de {$period}, con fecha {$payout->paid_at->format('d/m/Y')}. Puedes ver el detalle en Reportes.", $admin);
            }

            return $this->statements->build($owner, $month);
        });

        return response()->json(['data' => $statement], 201);
    }

    /** No se borra: queda anulado y el importe vuelve a estar pendiente. */
    public function destroy(Request $request, string $payout): JsonResponse
    {
        $admin = $this->admin($request);
        $statement = DB::transaction(function () use ($request, $admin, $payout) {
            $record = OwnerPayout::query()->where('organization_id', $admin->organization_id)->findOrFail($payout);
            $owner = $this->owner($admin, $record->owner_id);
            $record->refresh();
            abort_if($record->voided_at !== null, 422, 'Este pago ya está anulado.');
            $record->update(['voided_at' => now(), 'voided_by' => $admin->id]);
            $this->statements->freezeFees($owner);
            $this->audit->record($request, 'owner_payout.voided', 'owner_payout', $record->id, $record->only(['owner_id', 'month', 'amount_minor', 'currency']));

            return $this->statements->build($owner, CarbonImmutable::parse($record->month));
        });

        return response()->json(['data' => $statement]);
    }

    private function admin(Request $request): User
    {
        abort_unless($request->user()->role === 'admin', 403, 'Solo un administrador puede registrar pagos a propietarios.');

        return $request->user();
    }

    /** Bloquea al propietario: dos pagos a la vez no superan lo pendiente. */
    private function owner(User $admin, string $id): User
    {
        return User::query()->where('organization_id', $admin->organization_id)->where('role', '!=', 'tenant')->lockForUpdate()->findOrFail($id);
    }
}
