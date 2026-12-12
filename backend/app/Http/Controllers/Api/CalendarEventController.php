<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CalendarEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($request->input('from', now()->startOfMonth()))->startOfDay();
        $to = Carbon::parse($request->input('to', now()->endOfMonth()))->endOfDay();
        $user = $request->user();

        $manualEvents = CalendarEvent::query()
            ->with(['property:id,code,name', 'tenant:id,name'])
            ->where('organization_id', $user->organization_id)
            ->where('starts_at', '<=', $to)
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->where('starts_at', '>=', $from)->orWhere('ends_at', '>=', $from))
            ->when($user->role === 'tenant', fn (Builder $query) => $query
                ->where('visibility', 'tenant')
                ->where('tenant_id', $user->id))
            ->when($user->role === 'owner', fn (Builder $query) => $this->scopeEventsToOwner($query, $user))
            ->orderBy('starts_at')
            ->get()
            ->map(fn (CalendarEvent $event) => $this->payload($event));

        $automaticEvents = collect()
            ->merge($this->rentEvents($user, $from, $to))
            ->merge($this->leaseEvents($user, $from, $to));

        return response()->json([
            'data' => $manualEvents
                ->merge($automaticEvents)
                ->sortBy('starts_at')
                ->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $this->validatedPayload($request);
        $this->ensureReferencesAreVisible($request->user(), $data);

        $event = CalendarEvent::create([
            ...$data,
            'organization_id' => $request->user()->organization_id,
            'created_by' => $request->user()->id,
            'visibility' => $data['visibility'] ?? 'managers',
            'status' => $data['status'] ?? 'scheduled',
            'type' => $data['type'] ?? 'reminder',
            'all_day' => $data['all_day'] ?? true,
        ]);
        $this->audit($request, 'calendar_event.created', $event, null, $event->toArray());

        return response()->json(['data' => $this->payload($event->load(['property:id,code,name', 'tenant:id,name']))], 201);
    }

    public function update(Request $request, string $event): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleEvent($request->user(), $event);
        $before = $record->toArray();
        $data = $this->validatedPayload($request, false);
        $this->ensureReferencesAreVisible($request->user(), $data);
        $record->update($data);
        $this->audit($request, 'calendar_event.updated', $record, $before, $record->fresh()->toArray());

        return response()->json(['data' => $this->payload($record->fresh()->load(['property:id,code,name', 'tenant:id,name']))]);
    }

    public function destroy(Request $request, string $event): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleEvent($request->user(), $event);
        $before = $record->toArray();
        $record->delete();
        $this->audit($request, 'calendar_event.deleted', $record, $before, null);

        return response()->json(status: 204);
    }

    private function rentEvents(User $user, Carbon $from, Carbon $to): array
    {
        return Invoice::query()
            ->with('lease.property:id,code,name')
            ->where('organization_id', $user->organization_id)
            ->whereBetween('due_at', [$from->toDateString(), $to->toDateString()])
            ->whereIn('status', ['pending', 'overdue', 'partial'])
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereHas('lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id)))
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->orderBy('due_at')
            ->get()
            ->map(function (Invoice $invoice) {
                $property = $invoice->lease->property;
                return [
                    'id' => "rent-{$invoice->id}",
                    'source' => 'automatic',
                    'editable' => false,
                    'title' => "Renta por vencer · {$property->name}",
                    'description' => "Recibo {$invoice->code}",
                    'type' => 'rent_due',
                    'status' => $invoice->status,
                    'visibility' => 'tenant',
                    'color' => $invoice->status === 'overdue' ? '#dc3545' : '#3874ff',
                    'starts_at' => $invoice->due_at->startOfDay()->toIso8601String(),
                    'ends_at' => null,
                    'all_day' => true,
                    'property' => ['id' => $property->id, 'code' => $property->code, 'name' => $property->name],
                    'tenant' => null,
                ];
            })->all();
    }

    private function leaseEvents(User $user, Carbon $from, Carbon $to): array
    {
        return Lease::query()
            ->with('property:id,code,name')
            ->where('organization_id', $user->organization_id)
            ->whereBetween('end_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('status', ['active', 'renewal_draft'])
            ->when($user->role === 'tenant', fn (Builder $query) => $query->where('tenant_id', $user->id))
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->orderBy('end_date')
            ->get()
            ->map(function (Lease $lease) {
                return [
                    'id' => "lease-{$lease->id}",
                    'source' => 'automatic',
                    'editable' => false,
                    'title' => "Vence contrato · {$lease->property->name}",
                    'description' => "Contrato {$lease->code}",
                    'type' => 'lease_expiry',
                    'status' => $lease->status,
                    'visibility' => 'tenant',
                    'color' => '#f0a43a',
                    'starts_at' => $lease->end_date->startOfDay()->toIso8601String(),
                    'ends_at' => null,
                    'all_day' => true,
                    'property' => ['id' => $lease->property->id, 'code' => $lease->property->code, 'name' => $lease->property->name],
                    'tenant' => null,
                ];
            })->all();
    }

    private function validatedPayload(Request $request, bool $create = true): array
    {
        $required = $create ? 'required' : 'sometimes';
        return $request->validate([
            'title' => [$required, 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:3000'],
            'type' => ['nullable', Rule::in(['inspection', 'visit', 'maintenance', 'reminder', 'other'])],
            'status' => ['nullable', Rule::in(['scheduled', 'completed', 'cancelled'])],
            'visibility' => ['nullable', Rule::in(['managers', 'tenant'])],
            'color' => ['nullable', 'string', 'max:20'],
            'property_id' => ['nullable', 'uuid'],
            'tenant_id' => ['nullable', 'uuid'],
            'starts_at' => [$required, 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'all_day' => ['nullable', 'boolean'],
        ]);
    }

    private function ensureReferencesAreVisible(User $user, array $data): void
    {
        if (isset($data['property_id'])) {
            Property::query()->where('organization_id', $user->organization_id)
                ->when($user->role === 'owner', fn (Builder $query) => $query->where('owner_id', $user->id))->findOrFail($data['property_id']);
        }
        if (($data['visibility'] ?? null) === 'tenant') {
            abort_unless(!empty($data['tenant_id']), 422, 'Selecciona el inquilino que verá el evento.');
        }
        if (isset($data['tenant_id'])) {
            User::query()->tenantsVisibleTo($user)->findOrFail($data['tenant_id']);
        }
    }

    private function visibleEvent(User $user, string $event): CalendarEvent
    {
        return CalendarEvent::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $this->scopeEventsToOwner($query, $user))
            ->findOrFail($event);
    }

    private function scopeEventsToOwner(Builder $query, User $owner): Builder
    {
        return $query->where(fn (Builder $visible) => $visible
            ->where('created_by', $owner->id)
            ->orWhereHas('property', fn (Builder $property) => $property->where('owner_id', $owner->id)));
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permiso para administrar eventos.');
    }

    private function payload(CalendarEvent $event): array
    {
        return [
            'id' => $event->id,
            'source' => 'manual',
            'editable' => true,
            'title' => $event->title,
            'description' => $event->description,
            'type' => $event->type,
            'status' => $event->status,
            'visibility' => $event->visibility,
            'color' => $event->color,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'all_day' => $event->all_day,
            'property' => $event->property ? ['id' => $event->property->id, 'code' => $event->property->code, 'name' => $event->property->name] : null,
            'tenant' => $event->tenant ? ['id' => $event->tenant->id, 'name' => $event->tenant->name] : null,
        ];
    }

    private function audit(Request $request, string $action, CalendarEvent $event, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'calendar_event',
            'entity_id' => $event->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
