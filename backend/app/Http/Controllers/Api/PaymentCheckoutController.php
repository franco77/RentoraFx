<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use App\Services\PaymentGatewayService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentCheckoutController extends Controller
{
    public function store(Request $request, PaymentGatewayService $gateways): JsonResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid'],
            'gateway' => ['required', Rule::in(['stripe', 'mercado_pago'])],
        ]);
        $invoice = $this->visibleInvoices($request->user())->with(['organization', 'lease.tenant'])->findOrFail($data['invoice_id']);
        $checkout = $gateways->createCheckout($invoice, $request->user(), $data['gateway']);

        return response()->json(['data' => [
            'id' => $checkout->id,
            'gateway' => $checkout->gateway,
            'checkout_url' => $checkout->checkout_url,
            'expires_at' => $checkout->expires_at,
        ]], 201);
    }

    private function visibleInvoices(User $user): Builder
    {
        return Invoice::query()->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('lease.property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereHas('lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id)));
    }
}
