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

<main>
    <table class="facts"><tr>
        <td colspan="2"><div class="label">Propietario</div><strong>{{ $statement['owner']['name'] }}</strong><div>{{ $statement['owner']['email'] }}</div></td>
        <td><div class="label">Total a liquidar</div><strong class="net">{{ $money($statement['totals']['net_minor']) }}</strong></td>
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
