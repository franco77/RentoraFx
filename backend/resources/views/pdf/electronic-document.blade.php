<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $record->code }}</title>
    <style>
        @page { margin: 40px 46px 56px; }
        body { margin: 0; color: #1d2939; font-family: "DejaVu Sans", sans-serif; font-size: 9.5px; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }
        h1 { margin: 0; color: #101828; font-size: 22px; line-height: 1.2; }
        h2 { margin: 0 0 5px; color: {{ $accent }}; font-size: 10px; }
        .muted { color: #667085; }
        .right, .right th, .right td { text-align: right; }
        .head { padding-bottom: 14px; border-bottom: 3px solid {{ $accent }}; }
        .status { margin-top: 6px; font-weight: bold; }
        .status.rejected { color: #b42318; }
        .parties { margin-top: 18px; }
        .parties td { width: 50%; padding-right: 18px; }
        .name { color: #101828; font-size: 11px; font-weight: bold; }
        .lines { margin-top: 20px; }
        .lines th { padding: 7px 0; border-bottom: 1px solid #98a2b3; }
        .lines td { padding: 9px 0; border-bottom: 1px solid #e4e7ec; }
        .totals { width: 58%; margin: 12px 0 0 42%; }
        .totals td { padding: 4px 0; }
        .totals .total td { padding-top: 9px; border-top: 2px solid {{ $accent }}; color: #101828; font-size: 13px; font-weight: bold; }
        .notes { margin-top: 20px; white-space: pre-line; }
        .official { margin-top: 22px; padding-top: 12px; border-top: 1px solid #dce2eb; page-break-inside: avoid; }
        .official .code { word-wrap: break-word; }
        .qr { width: 118px; }
        .qr img { width: 104px; height: 104px; }
        footer { position: fixed; right: 0; bottom: -34px; left: 0; color: #667085; font-size: 7.5px; }
    </style>
</head>
<body>
<footer>{{ $title }} {{ $record->code }}. El archivo XML de este documento es el original electrónico. Huella SHA-256: {{ $record->xml_hash }}</footer>
<table class="head"><tr>
    <td><h1>{{ $title }}</h1>@if ($statusLabel)<div class="status {{ $record->status }}">{{ $statusLabel }}</div>@endif</td>
    <td class="right"><div class="name">N.º {{ $record->code }}</div>Fecha: {{ $date($document['issued_at']) }}<br>@if ($record->type === 'invoice')Vencimiento: {{ $date($document['due_at']) }}<br>@endif Periodo: {{ $date($document['period']['from']) }} a {{ $date($document['period']['to']) }}</td>
</tr></table>
@if ($document['references'])
<p>Rectifica la factura <strong>{{ $document['references']['code'] }}</strong> del {{ $date($document['references']['issued_at']) }}. Motivo: {{ $document['reason'] }}</p>
@endif
<table class="parties"><tr>@foreach (['Emisor' => $document['issuer'], 'Cliente' => $document['customer']] as $label => $party)<td>
    <h2>{{ $label }}</h2>
    <div class="name">{{ $party['name'] }}</div>
    @if ($party['tax_id'])<div>{{ $idLabel }}: {{ $party['tax_id'] }}</div>@endif
    @foreach (array_filter([$party['address'], $party['email'], $party['phone']]) as $detail)<div class="muted">{{ $detail }}</div>@endforeach
</td>@endforeach</tr></table>
<p class="muted">Inmueble: {{ collect([$document['property']['name'], $document['property']['address_line'], trim($document['property']['postal_code'].' '.$document['property']['city'])])->filter()->join(', ') }}. Contrato {{ $document['contract_code'] }}.</p>
<table class="lines"><tr><th>Concepto</th><th class="right">Importe</th></tr>@foreach ($lines as $line)<tr><td>{{ $line['description'] }}</td><td class="right">{{ $line['amount'] }}</td></tr>@endforeach</table>
<table class="totals"><tr><td>Base imponible</td><td class="right">{{ $subtotal }}</td></tr>@foreach ($taxes as $tax)<tr><td>{{ $tax['label'] }}</td><td class="right">{{ $tax['amount'] }}</td></tr>@endforeach<tr class="total"><td>{{ $totalLabel }}</td><td class="right">{{ $total }}</td></tr></table>
@if ($notes)<div class="notes">{{ implode("\n", $notes) }}</div>@endif
@if ($record->official_id || $qr)
<table class="official"><tr>@if ($qr)<td class="qr"><img src="{{ $qr }}" alt="Código QR de verificación"></td>@endif<td>@if ($record->official_id)<h2>Identificador fiscal del documento</h2><div class="code">{{ $record->official_id }}</div>@endif @if ($record->verification_url)<p class="muted code">Comprobar en {{ $record->verification_url }}</p>@endif</td></tr></table>
@endif
</body>
</html>
