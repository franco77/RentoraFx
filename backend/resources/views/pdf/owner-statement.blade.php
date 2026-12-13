<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Liquidación de {{ $period }}</title>
    <style>
        @include('pdf.partials.styles')
        .facts .net { font-size: 12pt; }
        .whole { page-break-inside: avoid; }
        .movements { table-layout: fixed; }
        .movements .date { width: 15%; }
        .movements .amount { width: 24%; }
        .note { margin-top: 14pt; color: #5d667a; font-size: 7pt; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead', ['title' => 'Liquidación al propietario', 'reference' => \Illuminate\Support\Str::ucfirst($period)])

@php
    // Sin pagos registrados la liquidación se muestra como siempre, sin saldos.
    $payouts = collect($statement['payouts'])->whereNull('voided_at');
    $settled = $payouts->isNotEmpty() || $statement['settlement']['previous_minor'] !== 0;
@endphp

<main>
    <table class="facts"><tr>
        <td colspan="2"><div class="label">Propietario</div><strong>{{ $statement['owner']['name'] }}</strong><div>{{ $statement['owner']['email'] }}</div></td>
        <td>@if ($settled)<div class="label">Pendiente de pagar</div><strong class="net">{{ $money($statement['settlement']['pending_minor']) }}</strong>@else<div class="label">Total a liquidar</div><strong class="net">{{ $money($statement['totals']['net_minor']) }}</strong>@endif</td>
    </tr></table>

    <h2>Resumen</h2>
    <table class="lines">
        <thead><tr><th>Inmueble</th><th class="amount">Cobrado</th><th class="amount">Comisión</th><th class="amount">Gastos</th><th class="amount">A liquidar</th></tr></thead>
        <tbody>
        @forelse ($statement['properties'] as $property)
            <tr>
                <td>{{ $property['name'] }}</td>
                <td class="amount">{{ $money($property['income_minor']) }}</td>
                <td class="amount">{{ $money(-$property['fee_minor']) }}@if ($property['fee_percent'] > 0)<div class="muted">{{ \App\Support\Taxes::rate($property['fee_percent']) }} %</div>@endif</td>
                <td class="amount">{{ $money(-$property['expenses_minor']) }}</td>
                <td class="amount">{{ $money($property['net_minor']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5">No hay inmuebles en este período.</td></tr>
        @endforelse
            <tr class="total">
                <td>Total</td>
                <td class="amount">{{ $money($statement['totals']['income_minor']) }}</td>
                <td class="amount">{{ $money(-$statement['totals']['fee_minor']) }}</td>
                <td class="amount">{{ $money(-$statement['totals']['expenses_minor']) }}</td>
                <td class="amount">{{ $money($statement['totals']['net_minor']) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($settled)
    <section class="whole">
    <h2>Pagos al propietario</h2>
    <table class="lines movements">
        <thead><tr><th class="date">Fecha</th><th>Concepto</th><th class="amount">Importe</th></tr></thead>
        <tbody>
        @if ($statement['settlement']['previous_minor'] !== 0)
            <tr><td></td><td>Saldo de meses anteriores</td><td class="amount">{{ $money($statement['settlement']['previous_minor']) }}</td></tr>
        @endif
            <tr><td></td><td>A liquidar este mes</td><td class="amount">{{ $money($statement['totals']['net_minor']) }}</td></tr>
        @foreach ($payouts as $payout)
            <tr><td>{{ $payout->paid_at->format('d/m/Y') }}</td><td>Pago por {{ $methods[$payout->method] ?? 'otro medio' }}{{ $payout->reference ? ', '.$payout->reference : '' }}</td><td class="amount">{{ $money(-$payout->amount_minor) }}</td></tr>
        @endforeach
        @if ($statement['settlement']['settled_later_minor'] !== 0)
            <tr><td></td><td>Incluido en pagos de meses posteriores</td><td class="amount">{{ $money(-$statement['settlement']['settled_later_minor']) }}</td></tr>
        @endif
            <tr class="total"><td></td><td>{{ $statement['settlement']['pending_minor'] < 0 ? 'A favor del administrador' : 'Pendiente de pagar' }}</td><td class="amount">{{ $money(abs($statement['settlement']['pending_minor'])) }}</td></tr>
        </tbody>
    </table>
    </section>
    @endif

    @foreach ($statement['properties'] as $property)
        @continue($property['movements'] === [])
        {{-- Un inmueble con pocos movimientos no se separa de su título al cambiar de página. --}}
        <section class="{{ count($property['movements']) <= 12 ? 'whole' : '' }}">
        <h2>{{ $property['name'] }}</h2>
        <table class="lines movements">
            <thead><tr><th class="date">Fecha</th><th>Concepto</th><th class="amount">Importe</th></tr></thead>
            <tbody>
            @foreach ($property['movements'] as $movement)
                <tr><td>{{ \Carbon\Carbon::parse($movement['date'])->format('d/m/Y') }}</td><td>{{ $movement['description'] }}</td><td class="amount">{{ $money($movement['amount_minor']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </section>
    @endforeach
    <p class="note">Calculada sobre los pagos recibidos y los gastos con fecha del mes. Los depósitos no se incluyen porque no son ingresos.</p>
</main>
</body>
</html>
