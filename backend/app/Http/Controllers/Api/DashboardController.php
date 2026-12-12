<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $org = $user->organization_id;
        $properties = Property::query()->where('organization_id', $org);
        if ($user->role === 'owner') {
            $properties->where('owner_id', $user->id);
        } elseif ($user->role === 'tenant') {
            $properties->whereHas('leases', fn (Builder $q) => $q->where('tenant_id', $user->id));
        }

        $payments = Payment::query()->where('organization_id', $org)->where('status', 'succeeded');
        $expenses = Expense::query()->where('organization_id', $org);
        $invoices = Invoice::query()->where('organization_id', $org)->whereIn('status', ['pending', 'overdue']);
        $tickets = Ticket::query()->where('organization_id', $org)->whereNotIn('status', ['resolved', 'closed']);

        if ($user->role === 'owner') {
            $payments->whereHas('invoice.lease.property', fn (Builder $q) => $q->where('owner_id', $user->id));
            $expenses->whereHas('property', fn (Builder $q) => $q->where('owner_id', $user->id));
            $invoices->whereHas('lease.property', fn (Builder $q) => $q->where('owner_id', $user->id));
            $tickets->whereHas('property', fn (Builder $q) => $q->where('owner_id', $user->id));
        } elseif ($user->role === 'tenant') {
            $payments->whereHas('invoice.lease', fn (Builder $q) => $q->where('tenant_id', $user->id));
            $expenses->whereRaw('1 = 0');
            $invoices->whereHas('lease', fn (Builder $q) => $q->where('tenant_id', $user->id));
            $tickets->where('tenant_id', $user->id);
        }

        $months = $this->cashflow((clone $payments), (clone $expenses));
        $alerts = $this->alerts($user, (clone $invoices), (clone $tickets));
        $activity = $this->activity((clone $payments), (clone $expenses), (clone $tickets));
        $income = $user->role === 'tenant' ? 0 : (int) $payments->sum('amount_minor');
        $expenseTotal = (int) $expenses->sum('amount_minor');

        return response()->json(['data' => [
            'properties' => [
                'total' => (clone $properties)->count(),
                'available' => (clone $properties)->where('status', 'available')->count(),
                'rented' => (clone $properties)->where('status', 'rented')->count(),
                'maintenance' => (clone $properties)->where('status', 'maintenance')->count(),
            ],
            'finance' => [
                'income_minor' => $income,
                'expenses_minor' => $expenseTotal,
                'receivable_minor' => (int) $invoices->sum('balance_minor'),
                'net_minor' => $income - $expenseTotal,
                'currency' => $user->organization->currency,
            ],
            'open_tickets' => $tickets->count(),
            'cashflow' => $months,
            'alerts' => $alerts,
            'activity' => $activity,
        ]]);
    }

    private function cashflow(Builder $payments, Builder $expenses): array
    {
        $firstMonth = now()->startOfMonth()->subMonths(5);
        $lastMoment = now()->endOfMonth();
        $paymentRows = $payments->whereBetween('paid_at', [$firstMonth, $lastMoment])->get(['paid_at', 'amount_minor']);
        $expenseRows = $expenses->whereBetween('incurred_at', [$firstMonth->toDateString(), $lastMoment->toDateString()])->get(['incurred_at', 'amount_minor']);

        return collect(range(0, 5))->map(function (int $offset) use ($firstMonth, $paymentRows, $expenseRows) {
            $month = $firstMonth->copy()->addMonths($offset);
            $key = $month->format('Y-m');
            return [
                'month' => $month->toDateString(),
                'income_minor' => $paymentRows->filter(fn (Payment $payment) => $payment->paid_at->format('Y-m') === $key)->sum('amount_minor'),
                'expenses_minor' => $expenseRows->filter(fn (Expense $expense) => $expense->incurred_at->format('Y-m') === $key)->sum('amount_minor'),
            ];
        })->all();
    }

    private function alerts($user, Builder $invoices, Builder $tickets): array
    {
        $today = now()->startOfDay();
        $invoiceAlerts = $invoices
            ->with('lease.property:id,code,name', 'lease.tenant:id,name')
            ->where(fn (Builder $query) => $query->where('status', 'overdue')->orWhereDate('due_at', '<', $today))
            ->orderBy('due_at')
            ->limit(3)
            ->get()
            ->map(function (Invoice $invoice) use ($today) {
                $days = max(1, $invoice->due_at->diffInDays($today));
                return [
                    'id' => "invoice-{$invoice->id}",
                    'type' => 'overdue_payment',
                    'severity' => 'danger',
                    'title' => "Pago atrasado · {$days} " . ($days === 1 ? 'día' : 'días'),
                    'detail' => "{$invoice->lease->property->name} · {$invoice->lease->tenant->name}",
                    'amount_minor' => $invoice->balance_minor,
                    'target' => 'pagos',
                    'occurred_at' => $invoice->due_at->toIso8601String(),
                ];
            });

        $leases = Lease::query()
            ->with('property:id,code,name', 'tenant:id,name')
            ->where('organization_id', $user->organization_id)
            ->whereIn('status', ['active', 'renewal_draft'])
            ->whereBetween('end_date', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->where('tenant_id', $user->id))
            ->orderBy('end_date')
            ->limit(3)
            ->get()
            ->map(function (Lease $lease) use ($today) {
                $days = $today->diffInDays($lease->end_date);
                return [
                    'id' => "lease-{$lease->id}",
                    'type' => 'lease_expiry',
                    'severity' => 'warning',
                    'title' => 'Contrato por vencer',
                    'detail' => "{$lease->property->name} · {$days} " . ($days === 1 ? 'día' : 'días'),
                    'amount_minor' => null,
                    'target' => 'contratos',
                    'occurred_at' => $lease->end_date->startOfDay()->toIso8601String(),
                ];
            });

        $ticketAlerts = $tickets
            ->with('property:id,code,name')
            ->whereIn('priority', ['high', 'urgent'])
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (Ticket $ticket) => [
                'id' => "ticket-{$ticket->id}",
                'type' => 'ticket',
                'severity' => $ticket->priority === 'urgent' ? 'danger' : 'info',
                'title' => $ticket->priority === 'urgent' ? 'Incidencia urgente' : 'Incidencia prioritaria',
                'detail' => "{$ticket->subject} · {$ticket->property->name}",
                'amount_minor' => null,
                'target' => 'tickets',
                'occurred_at' => $ticket->created_at->toIso8601String(),
            ]);

        $severityOrder = ['danger' => 0, 'warning' => 1, 'info' => 2];
        return collect($invoiceAlerts->all())->merge($leases->all())->merge($ticketAlerts->all())
            ->sortBy(fn (array $alert) => $severityOrder[$alert['severity']] ?? 9)
            ->take(5)
            ->values()
            ->all();
    }

    private function activity(Builder $payments, Builder $expenses, Builder $tickets): array
    {
        $income = $payments->with('invoice.lease.property:id,code,name', 'invoice.lease.tenant:id,name')->latest('paid_at')->limit(5)->get()
            ->map(fn (Payment $payment) => [
                'id' => "payment-{$payment->id}", 'type' => 'income', 'title' => "Renta · {$payment->invoice->lease->property->name}",
                'detail' => "{$payment->invoice->lease->tenant->name} · {$payment->method}", 'amount_minor' => $payment->amount_minor,
                'occurred_at' => $payment->paid_at->toIso8601String(), 'target' => 'pagos',
            ]);
        $outgoings = $expenses->with('property:id,code,name')->latest('incurred_at')->limit(5)->get()
            ->map(fn (Expense $expense) => [
                'id' => "expense-{$expense->id}", 'type' => 'expense', 'title' => $expense->description,
                'detail' => "{$expense->property->name}" . ($expense->vendor ? " · {$expense->vendor}" : ''), 'amount_minor' => $expense->amount_minor,
                'occurred_at' => $expense->incurred_at->startOfDay()->toIso8601String(), 'target' => 'pagos',
            ]);
        $incidents = $tickets->with('property:id,code,name')->latest()->limit(5)->get()
            ->map(fn (Ticket $ticket) => [
                'id' => "ticket-{$ticket->id}", 'type' => 'ticket', 'title' => $ticket->subject,
                'detail' => "{$ticket->property->name} · " . ucfirst($ticket->priority), 'amount_minor' => null,
                'occurred_at' => $ticket->created_at->toIso8601String(), 'target' => 'tickets',
            ]);

        return collect($income->all())->merge($outgoings->all())->merge($incidents->all())
            ->sortByDesc('occurred_at')
            ->take(6)
            ->values()
            ->all();
    }
}
