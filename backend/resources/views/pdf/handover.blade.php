<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $lease->code }}</title>
    <style>
        @include('pdf.partials.styles')
        .inventory { table-layout: fixed; }
        .inventory .item { width: 28%; }
        .inventory .count { width: 9%; }
        .inventory .state { width: 14%; }
        .inventory .refs { width: 9%; }
        .inventory th, .inventory td { padding-left: 5pt; padding-right: 5pt; text-align: left; }
        .changed { color: #b42318; font-weight: bold; }
        .photos { table-layout: fixed; }
        .photos tr { page-break-inside: avoid; }
        .photos td { width: 25%; padding: 0 6pt 8pt 0; font-size: 6.5pt; vertical-align: top; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead', ['reference' => $lease->code, 'status' => $report->status === 'final' ? null : 'Borrador sin validez'])

<main>
    <table class="facts">
        <tr>
            @foreach (['Arrendador' => $landlord, 'Inquilino' => $customer] as $role => $party)
            <td colspan="3">
                @include('pdf.partials.party')
            </td>
            @endforeach
        </tr>
        <tr>
            <td colspan="4">
                <div class="label">Propiedad</div>
                <strong>{{ $lease->property->name }}</strong> ({{ $lease->property->code }})
                <div>{{ collect([$lease->property->address_line, trim($lease->property->postal_code.' '.$lease->property->city)])->filter()->join(', ') }}</div>
            </td>
            <td colspan="2"><div class="label">{{ $isExit ? 'Fecha de devolución' : 'Fecha de entrega' }}</div><strong>{{ $report->occurred_on->format('d/m/Y') }}</strong></td>
        </tr>
        @if ($report->readings || $report->keys)
        <tr>
            <td colspan="3"><div class="label">Lecturas de contadores</div>@forelse ($report->readings ?? [] as $reading)<div>{{ $reading['name'] }}: <strong>{{ $reading['value'] ?: 'sin lectura' }}</strong></div>@empty<div>Sin lecturas</div>@endforelse</td>
            <td colspan="3"><div class="label">{{ $isExit ? 'Llaves devueltas' : 'Llaves entregadas' }}</div><div>{{ $report->keys ?: 'Sin indicar' }}</div></td>
        </tr>
        @endif
    </table>

    @foreach ($areas as $area => $items)
    <section @if ($items->count() <= 12) style="page-break-inside: avoid" @endif>
    <h2>{{ $area }}</h2>
    <table class="lines inventory">
        <thead><tr><th class="item">Elemento</th><th class="count">Cantidad</th>@if ($isExit)<th class="state">Entrega</th>@endif<th class="state">{{ $isExit ? 'Salida' : 'Estado' }}</th><th>Observaciones</th><th class="refs">Fotos</th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            @php
                $initial = $item->initial;
                $recounted = $initial && $initial['quantity'] !== $item->quantity;
            @endphp
            <tr>
                <td>{{ $item->name }}</td>
                <td class="{{ $recounted ? 'changed' : '' }}">{{ $recounted ? "{$initial['quantity']} → {$item->quantity}" : $item->quantity }}</td>
                @if ($isExit)<td>{{ $initial ? $conditions[$initial['condition']] : 'No figuraba' }}</td>@endif
                <td class="{{ $initial && $initial['condition'] !== $item->condition ? 'changed' : '' }}">{{ $conditions[$item->condition] }}</td>
                <td>{{ $item->notes }}</td>
                <td>{{ $photos->where('item_id', $item->id)->pluck('number')->join(', ') }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </section>
    @endforeach

    @if ($report->observations)
    <h2>Observaciones</h2>
    <div class="text">{{ $report->observations }}</div>
    @endif

    @if ($report->response)
    <h2>Respuesta del inquilino</h2>
    <div class="text">{{ $report->response === 'accepted' ? 'Aceptó el acta' : 'Puso objeciones al acta' }} en el portal el {{ $respondedAt }}.{{ $report->response_comments ? "\n{$report->response_comments}" : '' }}</div>
    @endif

    <section class="signatures">
        <h2>Conformidad y firma</h2>
        <p class="text">{{ $isExit ? 'Las partes dejan constancia del estado en que se devuelve la propiedad. La firma no supone renunciar a cantidades pendientes ni a la liquidación del depósito.' : 'Las partes dejan constancia del estado en que se entrega la propiedad y de los elementos que contiene.' }}</p>
        @include('pdf.partials.signers', ['signers' => [['Arrendador', $landlord['name']], ['Inquilino', $customer['name']]], 'date' => true])
    </section>

    @if ($photos->isNotEmpty())
    <h2>Fotos</h2>
    <table class="photos">
        @foreach ($photos->chunk(4) as $row)
        <tr>
            @foreach ($row as $photo)
            <td><img src="{{ $photo['data'] }}" alt="" style="{{ $photo['fit'] }}"><div>{{ $photo['number'] }}. {{ $photo['label'] }}</div></td>
            @endforeach
            @for ($i = $row->count(); $i < 4; $i++)<td></td>@endfor
        </tr>
        @endforeach
    </table>
    @endif
</main>
</body>
</html>
