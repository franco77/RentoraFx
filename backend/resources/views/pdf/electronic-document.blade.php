<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $record->code }}</title>
    <style>
        @include('pdf.partials.styles')
        .official { margin-top: 16pt; page-break-inside: avoid; }
        .official .qr { width: 19%; }
        .official img { width: 82pt; height: 82pt; }
        .official h2 { margin-top: 0; }
        .official div { word-wrap: break-word; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead', [
    'sender' => $document['issuer']['name'],
    'reference' => $record->code,
    'status' => $statusLabel,
    'footer' => "{$title} {$record->code}. El archivo XML de este documento es el original electrónico. Huella SHA-256: {$record->xml_hash}",
])

<main>
    <table class="facts">
        <tr>
            @foreach (['Emisor' => $document['issuer'], 'Cliente' => $document['customer']] as $role => $party)
            <td colspan="3">
                @include('pdf.partials.party')
            </td>
            @endforeach
        </tr>
        <tr>
            <td colspan="4">
                <div class="label">Propiedad</div>
                <strong>{{ $document['property']['name'] }}</strong>
                <div>{{ collect([$document['property']['address_line'], trim($document['property']['postal_code'].' '.$document['property']['city'])])->filter()->join(', ') }}</div>
            </td>
            <td colspan="2"><div class="label">Contrato</div><strong>{{ $document['contract_code'] }}</strong></td>
        </tr>
        <tr>
            <td colspan="2"><div class="label">Fecha de emisión</div><strong>{{ $date($document['issued_at']) }}</strong></td>
            <td colspan="{{ $record->type === 'invoice' ? 2 : 4 }}"><div class="label">Período</div><strong>{{ $date($document['period']['from']) }} a {{ $date($document['period']['to']) }}</strong></td>
            @if ($record->type === 'invoice')
            <td colspan="2"><div class="label">Vencimiento</div><strong>{{ $date($document['due_at']) }}</strong></td>
            @endif
        </tr>
        @if ($document['references'])
        <tr>
            <td colspan="2"><div class="label">Factura que rectifica</div><strong>{{ $document['references']['code'] }}</strong><div>{{ $date($document['references']['issued_at']) }}</div></td>
            <td colspan="4"><div class="label">Motivo</div>{{ $document['reason'] }}</td>
        </tr>
        @endif
    </table>

    <table class="lines charges">
        <thead><tr><th>Concepto</th><th class="amount">Importe</th></tr></thead>
        <tbody>
        @foreach ($lines as $line)
            <tr><td>{{ $line['description'] }}</td><td class="amount">{{ $line['amount'] }}</td></tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Base imponible</td><td class="amount">{{ $subtotal }}</td></tr>
        @foreach ($taxes as $tax)
        <tr><td>{{ $tax['label'] }}</td><td class="amount">{{ $tax['amount'] }}</td></tr>
        @endforeach
        <tr class="due"><td>{{ $totalLabel }}</td><td class="amount">{{ $total }}</td></tr>
    </table>

    @foreach ($notes as $note)
    <p class="note">{{ $note }}</p>
    @endforeach

    @if ($record->official_id || $qr)
    <table class="official"><tr>
        @if ($qr)<td class="qr"><img src="{{ $qr }}" alt="Código QR de verificación"></td>@endif
        <td>
            @if ($record->official_id)<h2>Identificador fiscal del documento</h2><div>{{ $record->official_id }}</div>@endif
            @if ($record->verification_url)<div class="muted">Comprobar en {{ $record->verification_url }}</div>@endif
        </td>
    </tr></table>
    @endif
</main>
</body>
</html>
