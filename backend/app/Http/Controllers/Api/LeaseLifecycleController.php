<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Services\AuditTrail;
use App\Services\EventNotifier;
use App\Services\LeaseTerminationService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Finalización de contratos y revisiones de renta. */
class LeaseLifecycleController extends Controller
{
    public function __construct(
        private readonly LeaseTerminationService $terminations,
        private readonly EventNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    /** Calcula la liquidación sin guardar nada: ejecuta el cierre y lo revierte. */
    public function previewTermination(Request $request, string $lease): JsonResponse
    {
        $data = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']]);
        DB::beginTransaction();
        try {
            $settlement = $this->terminations->terminate($this->lockedLease($request, $lease), Carbon::parse($data['last_day']), null);
        } finally {
            DB::rollBack();
        }

        return response()->json(['data' => $settlement]);
    }

    public function terminate(Request $request, string $lease): JsonResponse
    {
        $data = $request->validate([
            'last_day' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $settlement = DB::transaction(function () use ($request, $lease, $data) {
            $record = $this->lockedLease($request, $lease);
            $settlement = $this->terminations->terminate($record, Carbon::parse($data['last_day']), $data['reason']);
            $this->audit->record($request, 'lease.terminated', 'lease', $record->id, [...$settlement, 'reason' => $data['reason']]);
            $this->notifier->notify([$record->tenant], $record->property, 'lease_terminated', 'Fin de tu contrato',
                "El contrato {$record->code} de {$record->property->name} finaliza el {$record->end_date->format('d/m/Y')}.", $request->user());

            return $settlement;
        });

        return response()->json(['data' => $settlement]);
    }

    public function storeAdjustment(Request $request, string $lease): JsonResponse
    {
        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'percentage' => ['nullable', 'required_without:new_rent_minor', 'numeric', 'between:-50,100'],
            'new_rent_minor' => ['nullable', 'required_without:percentage', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $adjustment = DB::transaction(function () use ($request, $lease, $data) {
            $record = $this->lockedLease($request, $lease);
            $from = Carbon::parse($data['effective_from'])->startOfDay();
            abort_unless($record->status === 'active', 422, 'Solo se puede actualizar la renta de contratos activos.');
            abort_unless($from->day === 1, 422, 'La nueva renta debe empezar el día 1 de un mes.');
            abort_if($from->lte($record->start_date) || $from->gt($record->end_date), 422, 'La fecha debe estar dentro de la vigencia del contrato.');
            $latest = $record->rentAdjustments()->latest('effective_from')->first();
            abort_if($latest && $from->lte($latest->effective_from), 422, 'Ya existe una actualización igual o posterior a esa fecha.');
            $this->ensureNotBilled($record, $from);

            $previous = $record->rentFor($from);
            $new = isset($data['percentage'])
                ? Money::round($previous * (1 + (float) $data['percentage'] / 100), $record->currency)
                : (int) $data['new_rent_minor'];
            abort_if($new < 1 || $new === $previous, 422, 'La nueva renta debe ser distinta de la actual.');
            $adjustment = $record->rentAdjustments()->create([
                'organization_id' => $record->organization_id,
                'effective_from' => $from,
                'previous_rent_minor' => $previous,
                'new_rent_minor' => $new,
                'percentage' => $data['percentage'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $record->syncCurrentRent();
            $this->audit->record($request, 'lease.rent_adjusted', 'lease', $record->id, $adjustment->only(['effective_from', 'previous_rent_minor', 'new_rent_minor', 'percentage']));
            $this->notifier->notify([$record->tenant], $record->property, 'rent_adjusted', 'Actualización de tu renta',
                "Desde el {$from->format('d/m/Y')}, la renta mensual de {$record->property->name} pasa de "
                .EventNotifier::money($previous, $record->currency).' a '.EventNotifier::money($new, $record->currency).'.', $request->user());

            return $adjustment;
        });

        return response()->json(['data' => $adjustment], 201);
    }

    public function destroyAdjustment(Request $request, string $lease, string $adjustment): JsonResponse
    {
        DB::transaction(function () use ($request, $lease, $adjustment) {
            $record = $this->lockedLease($request, $lease);
            $entry = $record->rentAdjustments()->findOrFail($adjustment);
            abort_if($record->rentAdjustments()->whereDate('effective_from', '>', $entry->effective_from)->exists(), 422, 'Quita antes la actualización posterior.');
            $this->ensureNotBilled($record, $entry->effective_from);
            $entry->delete();
            $record->syncCurrentRent($entry);
            $this->audit->record($request, 'lease.rent_adjustment_removed', 'lease', $record->id, $entry->only(['effective_from', 'new_rent_minor']));
        });

        return response()->json(null, 204);
    }

    private function ensureNotBilled(Lease $lease, Carbon $from): void
    {
        abort_if(
            $lease->invoices()->whereDate('period', '>=', $from)->where('status', '!=', 'cancelled')->exists(),
            422,
            'Ya hay recibos emitidos desde esa fecha. Elige un mes sin recibos.',
        );
    }

    private function lockedLease(Request $request, string $lease): Lease
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar contratos.');

        return Lease::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn ($query) => $query->whereHas('property', fn ($property) => $property->where('owner_id', $user->id)))
            ->lockForUpdate()
            ->findOrFail($lease);
    }
}
