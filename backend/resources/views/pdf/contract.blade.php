<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $lease->code }}</title>
    <style>
        /* Un solo flujo: el documento ocupa las páginas que pide su texto, sin saltos forzados. */
        @page { margin: 36pt 46pt 52pt; }
        body { margin: 0; color: #1f2533; font-family: "DejaVu Sans", sans-serif; font-size: 8pt; line-height: 1.4; }
        p, h1, h2, h3 { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td { padding: 0; vertical-align: top; }
        footer { position: fixed; right: 0; bottom: -30pt; left: 0; height: 20pt; padding-top: 5pt; border-top: .5pt solid #cfd4de; color: #5d667a; font-size: 6.5pt; line-height: 1.3; }
        footer div { width: 82%; }
        .muted { color: #5d667a; }
        .letterhead { padding-bottom: 7pt; border-bottom: 1.5pt solid {{ $accent }}; }
        .letterhead td { vertical-align: bottom; }
        .letterhead .reference { width: 34%; text-align: right; }
        .letterhead img { max-width: 110pt; max-height: 30pt; margin-bottom: 3pt; }
        .letterhead strong { color: #141824; font-size: 9pt; }
        .letterhead .muted { font-size: 7pt; }
        h1 { margin: 13pt 0 10pt; color: #141824; font-size: 15pt; line-height: 1.2; }
        .facts td { padding: 5pt 8pt 6pt; border: .5pt solid #cfd4de; }
        .facts .label { color: #5d667a; font-size: 7pt; }
        .facts strong { color: #141824; font-size: 8.5pt; }
        h2 { margin: 14pt 0 6pt; color: #141824; font-size: 10pt; line-height: 1.2; page-break-after: avoid; }
        .clause { margin-bottom: 6pt; }
        .clause.whole { page-break-inside: avoid; }
        .clause h3 { color: #141824; font-size: 8pt; page-break-after: avoid; }
        .text { white-space: pre-line; }
        .signatures { margin-top: 14pt; page-break-inside: avoid; }
        .signatures h2 { margin-top: 0; }
        .signatures table { margin-top: 10pt; }
        .signatures .gap { width: 8%; }
        .signatures .space { height: 46pt; border-bottom: .75pt solid #5d667a; }
        .signatures .signer { padding-top: 4pt; }
        .signatures .date { padding-top: 9pt; }
        .notice { margin-top: 12pt; color: #5d667a; font-size: 6.5pt; page-break-inside: avoid; }
        .compact { font-size: 7.5pt; line-height: 1.32; }
        .compact h1 { margin: 9pt 0 7pt; font-size: 13pt; }
        .compact h2 { margin: 10pt 0 4pt; font-size: 9pt; }
        .compact .signatures h2 { margin-top: 0; }
        .compact .facts td { padding: 3pt 7pt 4pt; }
        .compact .facts strong { font-size: 8pt; }
        .compact .clause { margin-bottom: 4pt; }
        /* En compacto el título va en la misma línea que el texto, y así el contrato básico cabe en una hoja. */
        .compact .clause h3, .compact .clause .text { display: inline; font-size: 7.5pt; }
        .compact .signatures { margin-top: 9pt; }
        .compact .signatures .space { height: 38pt; }
    </style>
</head>
<body class="{{ $contractFormat === 'compact' ? 'compact' : 'professional' }}">
<footer><div>{{ $lease->code }} · {{ $footerText }} · Generado el {{ $generatedAt }}</div></footer>

<main>
    <div class="letterhead"><table><tr>
        <td>
            @if ($logoDataUrl)<img src="{{ $logoDataUrl }}" alt="Logo"><br>@endif
            <strong>{{ $organization->name }}</strong>
            <div class="muted">{{ collect([$organization->address, $organization->phone])->filter()->join(' · ') }}</div>
        </td>
        <td class="reference"><strong>{{ $lease->code }}</strong><div class="muted">Estado: {{ $statusLabel }}</div></td>
    </tr></table></div>

    <h1>{{ $title }}</h1>

    <table class="facts">
        <tr>
            @foreach (['Arrendador' => $landlord, 'Inquilino' => $customer] as $role => $party)
            <td colspan="3">
                <div class="label">{{ $role }}</div>
                <strong>{{ $party['name'] }}</strong>
                @if ($party['tax_id'])<div>{{ $idLabel }}: {{ $party['tax_id'] }}</div>@endif
                @if ($party['address'])<div>{{ $party['address'] }}</div>@endif
                @if ($party['email'] || $party['phone'])<div>{{ collect([$party['email'], $party['phone']])->filter()->join(' · ') }}</div>@endif
            </td>
            @endforeach
        </tr>
        <tr>
            <td colspan="6">
                <div class="label">Propiedad arrendada</div>
                <strong>{{ $lease->property->name }}</strong> ({{ $lease->property->code }})
                <div>{{ collect([$lease->property->address_line, trim($lease->property->postal_code.' '.$lease->property->city), $lease->property->region === $lease->property->city ? null : $lease->property->region, $countryName])->filter()->join(', ') }}</div>
            </td>
        </tr>
        @foreach ([
            ['Renta mensual' => $monthlyRent, 'Depósito' => $deposit, 'Día de cobro' => $lease->billing_day.' de cada mes'],
            ['Inicio' => $startDate, 'Finalización' => $endDate, 'Plazo de aviso' => data_get($lease->terms, 'notice_days', 30).' días'],
        ] as $row)
        <tr>
            @foreach ($row as $label => $fact)
            <td colspan="2"><div class="label">{{ $label }}</div><strong>{{ $fact }}</strong></td>
            @endforeach
        </tr>
        @endforeach
    </table>

    <h2>Cláusulas</h2>
    @foreach ($clauses as $clause)
    {{-- Una cláusula corta no se parte entre páginas; una larga sí, para no dejar media hoja en blanco. --}}
    <div class="clause {{ mb_strlen($clause['body']) < 900 ? 'whole' : '' }}"><h3>{{ $loop->iteration }}. {{ $clause['title'] }}{{ $contractFormat === 'compact' ? '. ' : '' }}</h3><div class="text">{{ $clause['body'] }}</div></div>
    @endforeach

    <h2>Condiciones particulares</h2>
    <div class="text">{{ data_get($lease->terms, 'conditions') ?: 'No se han registrado condiciones particulares adicionales.' }}</div>

    <section class="signatures">
        <h2>Aceptación y firma</h2>
        <p class="text">Las partes manifiestan haber leído y comprendido el contenido del contrato, aceptando sus condiciones. Se firma por duplicado o mediante el procedimiento electrónico habilitado, quedando cada parte en posesión de una copia.</p>
        <table>
            <tr><td class="space"></td><td class="gap"></td><td class="space"></td></tr>
            <tr>
                @foreach (['Arrendador' => $landlord, 'Inquilino' => $customer] as $role => $party)
                @if (! $loop->first)<td class="gap"></td>@endif
                <td class="signer"><strong>{{ $party['name'] }}</strong><div class="muted">{{ $role }}</div><div class="date">Lugar y fecha:</div></td>
                @endforeach
            </tr>
        </table>
    </section>

    @if ($usesBuiltInText)<p class="notice">Nota de uso: esta plantilla refleja los datos registrados en Rentora. Antes de su firma definitiva debe revisarse su adecuación a la legislación y a las circunstancias particulares del país de la propiedad.</p>@endif
</main>
</body>
</html>
