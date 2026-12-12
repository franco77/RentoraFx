<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Liquidación {{ $period }}</title>
    <style>
        @page { margin: 40px 42px; }
        body { color: #1d2939; font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.45; }
        h1 { margin: 18px 0 2px; font-size: 22px; } h2 { margin: 22px 0 6px; font-size: 12px; } p { margin: 0; color: #667085; }
        table { width: 100%; border-collapse: collapse; } th { padding: 6px 8px; background: #eef2f7; color: #475467; font-size: 8px; text-align: left; }
        td { padding: 6px 8px; border-bottom: 1px solid #e4e7ec; } .right { text-align: right; } .total td { border-top: 2px solid #344054; border-bottom: 0; font-size: 12px; font-weight: bold; }
        .note { margin-top: 26px; font-size: 8px; }
    </style>
</head>
<body>
    <strong>{{ $organization->name }}</strong>
    <h1>Liquidación de {{ $period }}</h1>
    <p>{{ $statement['owner']['name'] }}</p>

    <h2>Resumen</h2>
    <table>
        <thead><tr><th>Inmueble</th><th class="right">Cobrado</th><th class="right">Comisión</th><th class="right">Gastos</th><th class="right">A liquidar</th></tr></thead>
        <tbody>
        @foreach ($statement['properties'] as $property)
            <tr><td>{{ $property['name'] }}</td><td class="right">{{ $money($property['income_minor']) }}</td><td class="right">{{ $money(-$property['fee_minor']) }}<br>({{ number_format($property['fee_percent'], 2, ',', '.') }}%)</td><td class="right">{{ $money(-$property['expenses_minor']) }}</td><td class="right">{{ $money($property['net_minor']) }}</td></tr>
        @endforeach
            <tr class="total"><td>Total</td><td class="right">{{ $money($statement['totals']['income_minor']) }}</td><td class="right">{{ $money(-$statement['totals']['fee_minor']) }}</td><td class="right">{{ $money(-$statement['totals']['expenses_minor']) }}</td><td class="right">{{ $money($statement['totals']['net_minor']) }}</td></tr>
        </tbody>
    </table>

    @foreach ($statement['properties'] as $property)
        @continue($property['movements'] === [])
        <h2>{{ $property['name'] }}</h2>
        <table>
            <thead><tr><th>Fecha</th><th>Concepto</th><th class="right">Importe</th></tr></thead>
            <tbody>
            @foreach ($property['movements'] as $movement)
                <tr><td>{{ \Carbon\Carbon::parse($movement['date'])->format('d/m/Y') }}</td><td>{{ $movement['description'] }}</td><td class="right">{{ $money($movement['amount_minor']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endforeach
    <p class="note">Calculada sobre los pagos recibidos y los gastos con fecha del mes. Los depósitos no se incluyen porque no son ingresos.</p>
</body>
</html>
