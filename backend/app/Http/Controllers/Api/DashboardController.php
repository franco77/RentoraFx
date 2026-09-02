<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Ticket;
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

        $payments = Payment::query()->where('organization_id', $org)->where('status', 'confirmed');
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

        return response()->json(['data' => [
            'properties' => [
                'total' => (clone $properties)->count(),
                'available' => (clone $properties)->where('status', 'available')->count(),
                'rented' => (clone $properties)->where('status', 'rented')->count(),
                'maintenance' => (clone $properties)->where('status', 'maintenance')->count(),
            ],
            'finance' => [
                'income_minor' => $user->role === 'tenant' ? 0 : $payments->sum('amount_minor'),
                'expenses_minor' => $expenses->sum('amount_minor'),
                'receivable_minor' => $invoices->sum('balance_minor'),
                'currency' => $user->organization->currency,
            ],
            'open_tickets' => $tickets->count(),
        ]]);
    }
}
