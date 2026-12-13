<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElectronicDocument;
use App\Models\Lease;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ContractPdfService;
use App\Services\DepositService;
use App\Services\LeaseInvoiceGenerator;
use App\Support\RentalRules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class LeaseController extends Controller
{
    public function __construct(
        private readonly LeaseInvoiceGenerator $invoiceGenerator,
        private readonly ContractPdfService $contractPdf,
        private readonly DepositService $deposits,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'active', 'terminated', 'expired'])],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $this->visibleQuery($request->user())->with($this->relations());
        $query->when($request->status, function (Builder $query, string $status) {
            if ($status === 'expired') {
                $query->where('status', 'active')->whereDate('end_date', '<', today());
            } else {
                $query->where('status', $status);
            }
        });
        $query->when($request->search, function (Builder $query, string $search) {
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn (Builder $nested) => $nested
                ->where('code', $operator, "%{$search}%")
                ->orWhereHas('property', fn (Builder $property) => $property->where('name', $operator, "%{$search}%"))
                ->orWhereHas('tenant', fn (Builder $tenant) => $tenant->where('name', $operator, "%{$search}%")));
        });

        return response()->json($this->mapPaginator($query->latest('start_date')->paginate($request->integer('per_page', 15))));
    }

    public function show(Request $request, string $lease): JsonResponse
    {
        $record = $this->loadLease($this->visibleQuery($request->user())->findOrFail($lease));

        return response()->json(['data' => $this->payload($record)]);
    }

    public function downloadPdf(Request $request, string $lease): Response
    {
        $record = $this->loadLease($this->visibleQuery($request->user())->findOrFail($lease));
        $settings = SystemSetting::query()
            ->where('organization_id', $request->user()->organization_id)
            ->get()
            ->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value])
            ->all();
        $pdf = $this->contractPdf->render($record, $request->user()->organization, $settings);
        $this->audit($request, 'lease.pdf_downloaded', $record, null, ['code' => $record->code]);

        return $pdf->download('contrato-'.Str::slug($record->code).'.pdf');
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $this->validated($request);
        $property = $this->visibleProperty($request->user(), $data['property_id']);
        $tenant = $this->tenant($request->user(), $data['tenant_id']);

        $lease = DB::transaction(function () use ($request, $data, $property, $tenant) {
            if ($data['status'] === 'active') {
                $this->ensurePropertyCanBeRented($property);
            }
            $lease = Lease::create([
                ...Arr::except($data, 'guarantors'),
                'organization_id' => $request->user()->organization_id,
                'tenant_id' => $tenant->id,
                'currency' => strtoupper($data['currency'] ?? $request->user()->organization->currency),
            ]);
            $this->syncGuarantors($lease, $data['guarantors'] ?? []);
            if ($lease->status === 'active') {
                $property->update(['status' => 'rented']);
                $this->invoiceGenerator->generateThrough($lease);
            }
            $this->audit($request, 'lease.created', $lease, null, $this->payload($this->loadLease($lease)));

            return $lease;
        });

        return response()->json(['data' => $this->payload($this->loadLease($lease))], 201);
    }

    public function update(Request $request, string $lease): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($lease);
        $data = $this->validated($request, $record);
        $before = $this->payload($this->loadLease($record));
        $property = $this->visibleProperty($request->user(), $data['property_id']);
        $tenant = $this->tenant($request->user(), $data['tenant_id']);

        if ($record->status === 'active' && ($record->property_id !== $property->id || $record->tenant_id !== $tenant->id)) {
            return response()->json(['message' => 'No puedes cambiar la propiedad o el inquilino de un contrato activo.'], 422);
        }
        if ($data['status'] !== $record->status && $data['status'] === 'terminated') {
            return response()->json(['message' => 'Usa la acción Finalizar contrato para cerrarlo y calcular su liquidación.'], 422);
        }
        if ($data['status'] !== $record->status && $record->status === 'terminated') {
            return response()->json(['message' => 'Un contrato finalizado no se puede reactivar. Crea una renovación.'], 422);
        }
        if ($data['status'] === 'draft' && $record->status === 'active' && $record->invoices()->exists()) {
            return response()->json(['message' => 'Un contrato con recibos no puede volver a borrador.'], 422);
        }
        $hasHistory = $record->invoices()->exists() || $record->terminated_on || $record->rentAdjustments()->exists();
        if ($hasHistory && $this->financialTermsChanged($record, $data)) {
            return response()->json(['message' => 'No puedes modificar fechas, renta, impuestos o día de cobro después de generar recibos.'], 422);
        }

        DB::transaction(function () use ($request, $record, $data, $property, $tenant, $before) {
            $wasActive = $record->status === 'active';
            if ($data['status'] === 'active' && ! $wasActive) {
                $this->ensurePropertyCanBeRented($property, $record->id);
            }
            $record->update([
                ...Arr::except($data, 'guarantors'),
                'tenant_id' => $tenant->id,
                'currency' => strtoupper($data['currency'] ?? $request->user()->organization->currency),
            ]);
            // Omitirlos conserva los que hay: puede haber integraciones que no conocen este campo.
            if (array_key_exists('guarantors', $data)) {
                $this->syncGuarantors($record, $data['guarantors']);
            }
            $record->refresh();

            if ($record->status === 'active') {
                $property->update(['status' => 'rented']);
                $this->invoiceGenerator->generateThrough($record);
            } elseif ($wasActive) {
                $this->makePropertyAvailableWhenApplicable($property, $record->id);
            }
            $this->audit($request, 'lease.updated', $record, $before, $this->payload($this->loadLease($record)));
        });

        return response()->json(['data' => $this->payload($this->loadLease($record->fresh()))]);
    }

    public function destroy(Request $request, string $lease): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($lease);
        if ($record->status !== 'draft' || $record->invoices()->exists()) {
            return response()->json(['message' => 'Solo se pueden eliminar contratos en borrador sin recibos generados.'], 422);
        }
        if ($record->handoverReports()->exists()) {
            return response()->json(['message' => 'Elimina antes el acta de entrega de este contrato.'], 422);
        }
        $before = $this->payload($this->loadLease($record));

        DB::transaction(function () use ($request, $record, $before) {
            $record->delete();
            $this->audit($request, 'lease.deleted', $record, $before, null);
        });

        return response()->json(null, 204);
    }

    public function generateRents(Request $request, string $lease): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($lease);
        if ($record->status !== 'active') {
            return response()->json(['message' => 'Solo se pueden generar rentas para contratos activos.'], 422);
        }
        $request->validate(['through' => ['nullable', 'date', 'after_or_equal:'.$record->start_date, 'before_or_equal:'.$record->end_date]]);

        $generated = DB::transaction(function () use ($request, $record) {
            $count = $this->invoiceGenerator->generateThrough($record, $request->input('through'));
            $this->audit($request, 'lease.rents_generated', $record, null, ['generated' => $count, 'through' => $request->input('through') ?? now()->toDateString()]);

            return $count;
        });

        return response()->json([
            'message' => $generated ? "Se generaron {$generated} recibos." : 'No hay recibos nuevos por generar.',
            'data' => $this->payload($this->loadLease($record->fresh())),
            'generated' => $generated,
        ]);
    }

    public function renewalDraft(Request $request, string $lease): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($lease);
        abort_if($record->status === 'draft', 422, 'Un contrato en borrador no se puede renovar.');

        [$renewal, $created] = DB::transaction(function () use ($request, $record) {
            $original = Lease::query()->lockForUpdate()->findOrFail($record->id);
            $existing = Lease::query()->where('previous_lease_id', $original->id)->first();
            if ($existing) {
                return [$existing, false];
            }

            $startDate = Carbon::parse($original->end_date)->addDay();
            $renewal = Lease::create([
                'organization_id' => $original->organization_id,
                'property_id' => $original->property_id,
                'tenant_id' => $original->tenant_id,
                'previous_lease_id' => $original->id,
                'code' => $this->nextRenewalCode($original),
                'start_date' => $startDate,
                'end_date' => $startDate->copy()->addYear()->subDay(),
                'monthly_rent_minor' => $original->rentFor($original->end_date),
                'deposit_minor' => $original->deposit_minor,
                'billing_day' => $original->billing_day,
                'late_fee_type' => $original->late_fee_type,
                'late_fee_value' => $original->late_fee_value,
                'tax_rate' => $original->tax_rate,
                'tax_profile_id' => $original->tax_profile_id,
                'contract_template_id' => $original->contract_template_id,
                'currency' => $original->currency,
                'terms' => $original->terms,
                'status' => 'draft',
            ]);
            $this->syncGuarantors($renewal, $original->guarantors->toArray());
            $this->audit($request, 'lease.renewal_draft_created', $renewal, null, [
                'previous_lease_id' => $original->id,
                'previous_code' => $original->code,
            ]);

            return [$renewal, true];
        });

        return response()->json([
            'data' => $this->payload($this->loadLease($renewal)),
            'idempotent' => ! $created,
        ], $created ? 201 : 200);
    }

    public function activateRenewal(Request $request, string $lease): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($lease);

        [$renewal, $generated] = DB::transaction(function () use ($request, $record) {
            $renewal = Lease::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless($renewal->status === 'draft' && $renewal->previous_lease_id, 422, 'Solo se puede activar un borrador de renovación.');
            abort_if(Carbon::parse($renewal->start_date)->isAfter(today()), 422, 'La renovación solo se puede activar a partir de su fecha de inicio.');

            $previous = Lease::query()->lockForUpdate()->findOrFail($renewal->previous_lease_id);
            abort_unless($previous->organization_id === $renewal->organization_id && $previous->property_id === $renewal->property_id, 422, 'La renovación no coincide con el contrato anterior.');
            $property = $this->visibleProperty($request->user(), $renewal->property_id);
            if ($previous->status === 'active') {
                $previous->update(['status' => 'terminated']);
                $this->audit($request, 'lease.renewal_replaced', $previous, null, ['renewal_lease_id' => $renewal->id]);
            }
            $this->ensurePropertyCanBeRented($property, $renewal->id);

            $renewal->update(['status' => 'active']);
            $this->deposits->transfer($previous, $renewal, $request->user());
            $property->update(['status' => 'rented']);
            $generated = $this->invoiceGenerator->generateThrough($renewal);
            $this->audit($request, 'lease.renewal_activated', $renewal, null, [
                'previous_lease_id' => $previous->id,
                'generated' => $generated,
            ]);

            return [$renewal, $generated];
        });

        return response()->json([
            'data' => $this->payload($this->loadLease($renewal->fresh())),
            'generated' => $generated,
        ]);
    }

    private function visibleQuery(User $user): Builder
    {
        $query = Lease::query()->where('organization_id', $user->organization_id);
        if ($user->role === 'owner') {
            $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id));
        } elseif ($user->role === 'tenant') {
            $query->where('tenant_id', $user->id);
        }

        return $query;
    }

    private function visibleProperty(User $user, string $propertyId): Property
    {
        $query = Property::query()->where('organization_id', $user->organization_id);
        if ($user->role === 'owner') {
            $query->where('owner_id', $user->id);
        }

        return $query->findOrFail($propertyId);
    }

    private function tenant(User $user, string $tenantId): User
    {
        return User::query()
            ->tenantsVisibleTo($user)
            ->where('status', 'active')
            ->findOrFail($tenantId);
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar contratos.');
    }

    private function ensurePropertyCanBeRented(Property $property, ?string $ignoreLeaseId = null): void
    {
        if ($property->status === 'maintenance') {
            abort(422, 'La propiedad está en mantenimiento y no se puede alquilar.');
        }
        $activeLease = Lease::query()->where('property_id', $property->id)->where('status', 'active');
        if ($ignoreLeaseId) {
            $activeLease->whereKeyNot($ignoreLeaseId);
        }
        abort_if($activeLease->exists(), 422, 'La propiedad ya tiene un contrato activo.');
    }

    private function makePropertyAvailableWhenApplicable(Property $property, string $leaseId): void
    {
        $hasAnotherActiveLease = Lease::query()
            ->where('property_id', $property->id)
            ->where('status', 'active')
            ->whereKeyNot($leaseId)
            ->exists();
        if (! $hasAnotherActiveLease && $property->status === 'rented') {
            $property->update(['status' => 'available']);
        }
    }

    private function validated(Request $request, ?Lease $lease = null): array
    {
        $code = Rule::unique('leases', 'code')->where('organization_id', $request->user()->organization_id);
        if ($lease) {
            $code->ignore($lease->id);
        }

        $data = $request->validate([
            ...RentalRules::lease(),
            'code' => ['required', 'string', 'max:40', $code],
            'property_id' => ['required', 'uuid'],
            'tenant_id' => ['required', 'uuid'],
            'currency' => ['nullable', 'string', 'size:3'],
            'terms' => ['nullable', 'array'],
            'guarantors' => ['sometimes', 'array', 'max:4'],
            'guarantors.*.name' => ['required', 'string', 'max:160'],
            'guarantors.*.document_number' => ['nullable', 'string', 'max:60'],
            'guarantors.*.email' => ['nullable', 'email', 'max:160'],
            'guarantors.*.phone' => ['nullable', 'string', 'max:40'],
            'guarantors.*.address' => ['nullable', 'string', 'max:255'],
            'tax_profile_id' => ['nullable', 'uuid', Rule::exists('tax_profiles', 'id')->where('organization_id', $request->user()->organization_id)],
            'contract_template_id' => ['nullable', 'uuid', Rule::exists('contract_templates', 'id')->where('organization_id', $request->user()->organization_id)],
        ]);
        // Activo, el texto del contrato ya está fijado.
        if ($lease && $lease->status !== 'draft') {
            unset($data['contract_template_id']);
        }
        // Son opcionales, pero la base no admite nulos. Al editar, omitirlos conserva su valor.
        foreach (['deposit_minor', 'late_fee_value', 'tax_rate'] as $field) {
            if (! $lease || array_key_exists($field, $data)) {
                $data[$field] ??= 0;
            }
        }

        return $data;
    }

    private function syncGuarantors(Lease $lease, array $guarantors): void
    {
        $lease->guarantors()->delete();
        foreach (array_values($guarantors) as $position => $guarantor) {
            $lease->guarantors()->create([...Arr::only($guarantor, ['name', 'document_number', 'email', 'phone', 'address']), 'position' => $position]);
        }
    }

    private function financialTermsChanged(Lease $lease, array $data): bool
    {
        foreach (['start_date', 'end_date'] as $field) {
            if ($lease->getAttribute($field)->toDateString() !== Carbon::parse($data[$field])->toDateString()) {
                return true;
            }
        }
        // Solo cuenta el mes, y omitirlo conserva el valor: hay integraciones que no conocen este campo.
        if (array_key_exists('billing_starts_on', $data)
            && $lease->billing_starts_on?->format('Y-m') !== ($data['billing_starts_on'] ? Carbon::parse($data['billing_starts_on'])->format('Y-m') : null)) {
            return true;
        }
        foreach (['monthly_rent_minor', 'deposit_minor', 'billing_day'] as $field) {
            if ((int) $lease->getAttribute($field) !== (int) ($data[$field] ?? 0)) {
                return true;
            }
        }
        // Con perfil fiscal el porcentaje no se usa, y cambiar de perfil solo afecta a recibos futuros.
        $usesProfile = array_key_exists('tax_profile_id', $data) ? $data['tax_profile_id'] : $lease->tax_profile_id;
        if (! $usesProfile && (float) $lease->tax_rate !== (float) ($data['tax_rate'] ?? 0)) {
            return true;
        }
        if (strtoupper($lease->currency) !== strtoupper($data['currency'] ?? '')) {
            return true;
        }

        return false;
    }

    private function nextRenewalCode(Lease $lease): string
    {
        $prefix = substr($lease->code, 0, 33).'-R';
        $sequence = 1;
        do {
            $code = $prefix.$sequence;
            $sequence++;
        } while (Lease::query()
            ->where('organization_id', $lease->organization_id)
            ->where('code', $code)
            ->exists());

        return $code;
    }

    private function relations(): array
    {
        return [
            'property:id,owner_id,name,code,status,address_line,city,region,postal_code,country',
            'property.owner:id,name,email,phone',
            'tenant:id,name,email,phone',
            'invoices:id,lease_id,code,period,due_at,subtotal_minor,tax_minor,withheld_minor,late_fee_minor,total_minor,balance_minor,currency,status',
            'invoices.payments:id,invoice_id,amount_minor,paid_at,method,provider,provider_reference,status,notes,reversed_at,reversal_reason',
            'invoices.payments.documents:id,payment_id,name',
            'invoices.lines:id,invoice_id,electronic_document_id,type,description,unit_amount_minor,tax_rate,taxes,total_minor',
            'invoices.electronicDocuments' => fn ($query) => $query->visibleTo(request()->user())->select(ElectronicDocument::SUMMARY)->orderBy('created_at')->orderBy('code'),
            'guarantors',
            'rentAdjustments' => fn ($query) => $query->orderBy('effective_from'),
        ];
    }

    private function loadLease(Lease $lease): Lease
    {
        return $lease->load($this->relations());
    }

    private function payload(Lease $lease): array
    {
        $invoices = $lease->invoices->sortByDesc('period')->values();
        $isTenant = request()->user()?->role === 'tenant';
        if ($isTenant) {
            $invoices->each(fn ($invoice) => $invoice->payments->makeHidden('notes'));
        }
        $balance = $invoices->whereIn('status', ['pending', 'overdue'])->sum('balance_minor');
        $expired = $lease->status === 'active' && Carbon::parse($lease->end_date)->lt(today());

        return [
            'id' => $lease->id,
            'code' => $lease->code,
            'property' => $lease->property,
            'tenant' => $lease->tenant,
            'start_date' => $lease->start_date,
            'end_date' => $lease->end_date,
            'billing_starts_on' => $lease->billing_starts_on,
            'monthly_rent_minor' => $lease->monthly_rent_minor,
            'deposit_minor' => $lease->deposit_minor,
            'billing_day' => $lease->billing_day,
            'late_fee_type' => $lease->late_fee_type,
            'late_fee_value' => $lease->late_fee_value,
            'tax_rate' => $lease->tax_rate,
            'tax_profile_id' => $lease->tax_profile_id,
            'contract_template_id' => $lease->contract_template_id,
            'currency' => $lease->currency,
            'terms' => $lease->terms,
            'guarantors' => $lease->guarantors->map(fn ($guarantor) => $isTenant ? $guarantor->only(['name']) : $guarantor->toArray())->all(),
            'previous_lease_id' => $lease->previous_lease_id,
            'original_end_date' => $lease->original_end_date,
            'terminated_on' => $lease->terminated_on,
            'termination_reason' => $isTenant ? null : $lease->termination_reason,
            'rent_adjustments' => $lease->rentAdjustments->map(fn ($item) => [
                ...$item->only(['id', 'effective_from', 'previous_rent_minor', 'new_rent_minor', 'percentage']),
                'notes' => $isTenant ? null : $item->notes,
            ])->values(),
            'status' => $expired ? 'expired' : $lease->status,
            'invoice_count' => $invoices->count(),
            'balance_minor' => $balance,
            'next_invoice' => $invoices->whereIn('status', ['pending', 'overdue'])->sortBy('due_at')->first(),
            'invoices' => $invoices,
        ];
    }

    private function mapPaginator(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'data' => collect($paginator->items())->map(fn (Lease $lease) => $this->payload($lease))->values(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function audit(Request $request, string $action, Lease $lease, ?array $before, ?array $after): void
    {
        // Del fiador la auditoría solo guarda el nombre: sus datos personales están cifrados en su tabla.
        $withoutPersonalData = fn (?array $data) => isset($data['guarantors']) ? [...$data, 'guarantors' => array_column($data['guarantors'], 'name')] : $data;
        [$before, $after] = [$withoutPersonalData($before), $withoutPersonalData($after)];
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'lease',
            'entity_id' => $lease->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
