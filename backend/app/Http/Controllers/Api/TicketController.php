<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Property;
use App\Models\Supplier;
use App\Models\Ticket;
use App\Models\User;
use App\Services\EventNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    public function __construct(private readonly EventNotifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = $this->visibleQuery($request->user())->with($this->relations($request->user()));
        $query->when($request->status, fn (Builder $query, string $status) => $query->where('status', $status));
        $query->when($request->priority, fn (Builder $query, string $priority) => $query->where('priority', $priority));
        $query->when($request->search, function (Builder $query, string $search) {
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn (Builder $nested) => $nested
                ->where('code', $operator, "%{$search}%")
                ->orWhere('subject', $operator, "%{$search}%")
                ->orWhereHas('property', fn (Builder $property) => $property->where('name', $operator, "%{$search}%"))
                ->orWhereHas('tenant', fn (Builder $tenant) => $tenant->where('name', $operator, "%{$search}%")));
        });

        return response()->json($this->mapPaginator($query->latest()->paginate($request->integer('per_page', 30))));
    }

    public function show(Request $request, string $ticket): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->loadTicket($this->visibleQuery($request->user())->findOrFail($ticket), $request->user()))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'property_id' => ['required', 'uuid'],
            'tenant_id' => ['nullable', 'uuid'],
            'code' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::in(['maintenance', 'complaint', 'suggestion', 'general'])],
            'subject' => ['required', 'string', 'max:220'],
            'description' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
        ]);
        $user = $request->user();
        $property = $this->visibleProperty($user, $data['property_id']);
        $tenantId = $user->role === 'tenant' ? $user->id : ($data['tenant_id'] ?? null);
        abort_unless($tenantId, 422, 'Selecciona el inquilino asociado al ticket.');
        $tenant = User::query()->tenantsVisibleTo($user)->findOrFail($tenantId);

        $ticket = DB::transaction(function () use ($request, $data, $property, $tenant) {
            $code = $data['code'] ?? $this->newCode($request->user()->organization_id);
            $ticket = Ticket::create([
                'organization_id' => $request->user()->organization_id,
                'property_id' => $property->id,
                'tenant_id' => $tenant->id,
                'code' => strtoupper($code),
                'type' => $data['type'],
                'subject' => $data['subject'],
                'description' => $data['description'],
                'priority' => $data['priority'] ?? 'medium',
                'status' => 'open',
            ]);
            $this->audit($request, 'ticket.created', $ticket, null, $ticket->toArray());
            $this->notifyOtherParty($request->user(), $ticket, 'ticket_created', 'Nueva incidencia', "Se abrió la incidencia {$ticket->code}: {$ticket->subject}.");

            return $ticket;
        });

        return response()->json(['data' => $this->payload($this->loadTicket($ticket, $user))], 201);
    }

    public function update(Request $request, string $ticket): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->visibleQuery($request->user())->findOrFail($ticket);
        $data = $request->validate([
            'type' => ['nullable', Rule::in(['maintenance', 'complaint', 'suggestion', 'general'])],
            'status' => ['required', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'priority' => ['required', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'assigned_to' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id)],
            'supplier_id' => ['nullable', 'uuid'],
            'provider_name' => ['nullable', 'string', 'max:160'],
            'provider_phone' => ['nullable', 'string', 'max:50'],
            'provider_email' => ['nullable', 'email', 'max:160'],
            'budget_minor' => ['nullable', 'integer', 'min:0'],
            'actual_cost_minor' => ['nullable', 'integer', 'min:0'],
            'resolution_notes' => ['nullable', 'string', 'max:5000'],
            'create_expense' => ['nullable', 'boolean'],
            'expense_tax_minor' => ['nullable', 'integer', 'min:0'],
        ]);
        $before = $this->payload($this->loadTicket($record, $request->user()));

        $this->assignSupplier($request->user(), $data);
        $ticket = DB::transaction(function () use ($request, $record, $data, $before) {
            $createExpense = (bool) ($data['create_expense'] ?? false);
            unset($data['create_expense'], $data['expense_tax_minor']);
            $ticketType = $data['type'] ?? $record->type;
            abort_if($createExpense && $data['status'] !== 'closed', 422, 'El gasto solo puede registrarse al cerrar una incidencia.');
            abort_if($createExpense && $ticketType !== 'maintenance', 422, 'Solo las incidencias de mantenimiento pueden generar un gasto.');
            abort_if($createExpense && empty($data['actual_cost_minor']), 422, 'Indica el coste final para registrar el gasto.');
            $record->update([
                ...$data,
                'resolved_at' => $data['status'] === 'resolved' ? now() : ($record->resolved_at ?? null),
                'closed_at' => $data['status'] === 'closed' ? now() : ($record->closed_at ?? null),
            ]);

            if ($createExpense) {
                $expense = Expense::updateOrCreate(
                    ['ticket_id' => $record->id],
                    [
                        'organization_id' => $record->organization_id,
                        'property_id' => $record->property_id,
                        'category' => 'maintenance',
                        'description' => "{$record->code} · {$record->subject}",
                        'amount_minor' => $record->actual_cost_minor,
                        'tax_minor' => $request->integer('expense_tax_minor', 0),
                        'currency' => $request->user()->organization->currency,
                        'incurred_at' => now()->toDateString(),
                        'vendor' => $record->provider_name,
                        'supplier_id' => $record->supplier_id,
                        'deductible' => true,
                    ]
                );
                $this->auditExpense($request, $expense);
            }

            $fresh = $this->loadTicket($record->fresh(), $request->user());
            $this->audit($request, 'ticket.updated', $record, $before, $this->payload($fresh));
            if ($before['status'] !== $record->status && in_array($record->status, ['resolved', 'closed'], true)) {
                $label = $record->status === 'resolved' ? 'resuelta' : 'cerrada';
                $this->notifyOtherParty($request->user(), $record, "ticket_{$record->status}", "Incidencia {$label}", "Tu incidencia {$record->code}: {$record->subject} está {$label}.");
            }

            return $fresh;
        });

        return response()->json(['data' => $this->payload($ticket)]);
    }

    public function storeMessage(Request $request, string $ticket): JsonResponse
    {
        $user = $request->user();
        $record = $this->visibleQuery($user)->findOrFail($ticket);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'internal' => ['nullable', 'boolean'],
        ]);
        $internal = (bool) ($data['internal'] ?? false);
        abort_if($internal && ! $this->isManager($user), 403, 'Solo el equipo gestor puede añadir notas internas.');

        $message = DB::transaction(function () use ($request, $record, $data, $internal, $user) {
            $message = $record->messages()->create([
                'author_id' => $user->id,
                'body' => $data['body'],
                'internal' => $internal,
            ]);
            if ($this->isManager($user) && ! $record->first_response_at && ! $internal) {
                $record->update(['first_response_at' => now()]);
            }
            $this->audit($request, 'ticket.message_created', $record, null, ['message_id' => $message->id, 'internal' => $internal]);
            if (! $internal) {
                $this->notifyOtherParty($user, $record, 'ticket_reply', "Nueva respuesta en {$record->code}", "{$user->name} respondió en «{$record->subject}»:\n\n".Str::limit($data['body'], 500));
            }

            return $message;
        });

        return response()->json(['data' => $message->load('author:id,name,role')], 201);
    }

    /** Lo que hace el inquilino avisa a los gestores, y al revés. */
    private function notifyOtherParty(User $actor, Ticket $ticket, string $event, string $subject, string $body): void
    {
        // La relación cargada para la respuesta solo trae algunas columnas.
        $property = Property::withTrashed()->findOrFail($ticket->property_id);
        $recipients = $this->isManager($actor)
            ? [$ticket->tenant()->first()]
            : $this->notifier->managersOf($property)->push($ticket->assignedTo);
        $this->notifier->notify($recipients, $property, $event, $subject, "{$body}\n\nInmueble: {$property->name}", $actor);
    }

    private function visibleQuery(User $user): Builder
    {
        $query = Ticket::query()->where('organization_id', $user->organization_id);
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
        } elseif ($user->role === 'tenant') {
            $query->whereHas('leases', fn (Builder $lease) => $lease->where('tenant_id', $user->id)->where('status', 'active'));
        }

        return $query->findOrFail($propertyId);
    }

    private function relations(User $user): array
    {
        $messages = fn ($messages) => $messages
            ->when(! $this->isManager($user), fn ($query) => $query->where('internal', false))
            ->with('author:id,name,role')
            ->oldest();

        return [
            'property:id,name,code',
            'tenant:id,name,email',
            'assignedTo:id,name,email',
            'supplier:id,name,phone,email',
            'expense:id,ticket_id,amount_minor,tax_minor,currency,incurred_at,vendor',
            'documents:id,ticket_id,name,mime_type,size_bytes,scan_status,created_at',
            'messages' => $messages,
        ];
    }

    private function loadTicket(Ticket $ticket, User $user): Ticket
    {
        return $ticket->load($this->relations($user));
    }

    private function payload(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'code' => $ticket->code,
            'type' => $ticket->type,
            'subject' => $ticket->subject,
            'description' => $ticket->description,
            'priority' => $ticket->priority,
            'status' => $ticket->status,
            'property' => $ticket->property,
            'tenant' => $ticket->tenant,
            'assigned_to' => $ticket->assignedTo,
            'supplier' => $ticket->supplier ? [
                'id' => $ticket->supplier->id,
                'name' => $ticket->supplier->name,
                'phone' => $ticket->supplier->phone,
                'email' => $ticket->supplier->email,
            ] : null,
            'provider_name' => $ticket->provider_name,
            'provider_phone' => $ticket->provider_phone,
            'provider_email' => $ticket->provider_email,
            'budget_minor' => $ticket->budget_minor,
            'actual_cost_minor' => $ticket->actual_cost_minor,
            'resolution_notes' => $ticket->resolution_notes,
            'expense' => $ticket->expense,
            'documents' => $ticket->documents,
            'first_response_at' => $ticket->first_response_at,
            'resolved_at' => $ticket->resolved_at,
            'closed_at' => $ticket->closed_at,
            'created_at' => $ticket->created_at,
            'updated_at' => $ticket->updated_at,
            'messages' => $ticket->messages,
        ];
    }

    private function assignSupplier(User $user, array &$data): void
    {
        if (empty($data['supplier_id'])) return;
        $supplier = Supplier::query()
            ->where('organization_id', $user->organization_id)
            ->where('active', true)
            ->findOrFail($data['supplier_id']);
        $data['provider_name'] = $supplier->name;
        $data['provider_phone'] = $supplier->phone;
        $data['provider_email'] = $supplier->email;
    }

    private function mapPaginator(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'data' => collect($paginator->items())->map(fn (Ticket $ticket) => $this->payload($ticket))->values(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function newCode(string $organizationId): string
    {
        do {
            $code = 'TK-'.now()->format('ymd').'-'.Str::upper(Str::random(5));
        } while (Ticket::query()->where('organization_id', $organizationId)->where('code', $code)->exists());

        return $code;
    }

    private function ensureManager(User $user): void
    {
        abort_unless($this->isManager($user), 403, 'No tienes permisos para actualizar tickets.');
    }

    private function isManager(User $user): bool
    {
        return in_array($user->role, ['admin', 'owner'], true);
    }

    private function audit(Request $request, string $action, Ticket $ticket, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'ticket',
            'entity_id' => $ticket->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }

    private function auditExpense(Request $request, Expense $expense): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $expense->wasRecentlyCreated ? 'expense.created_from_ticket' : 'expense.updated_from_ticket',
            'entity_type' => 'expense',
            'entity_id' => $expense->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'after_data' => json_encode($expense->toArray()),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
