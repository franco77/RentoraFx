<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Contrato {{ $lease->code }}</title>
    <style>
        @page { margin: 32px 48px 62px; }
        body { margin: 0; color: #202637; font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.48; }
        footer { position: fixed; right: 0; bottom: -43px; left: 0; padding-top: 8px; border-top: 1px solid #e3e6ed; color: #6e7891; font-size: 7.5px; }
        .footer-left { position: absolute; left: 0; max-width: 72%; }.footer-code { position: absolute; right: 0; font-weight: bold; }
        .eyebrow { color: {{ $accent }}; font-size: 8px; font-weight: bold; letter-spacing: 1.3px; text-transform: uppercase; }
        h1 { margin: 7px 0 4px; color: #141824; font-size: 25px; line-height: 1.15; }
        h2 { margin: 0 0 9px; color: #141824; font-size: 14px; }
        h3 { margin: 0 0 4px; color: #141824; font-size: 10px; }
        p { margin: 0 0 8px; }
        .muted { color: #6e7891; }.small { font-size: 8px; }.right { text-align: right; }
        .hero { padding: 20px 22px; border-left: 4px solid {{ $accent }}; background: #f5f7fb; }
        .hero-brand { margin-bottom: 17px; padding-bottom: 12px; border-bottom: 1px solid #dfe3eb; }
        .hero-brand img { max-width: 92px; max-height: 38px; margin-bottom: 6px; }
        .hero-brand-mark { display: inline-block; margin-right: 8px; padding: 5px 8px; border-radius: 4px; color: #fff; background: {{ $accent }}; font-size: 12px; font-weight: bold; }
        .hero-brand strong { color: #141824; font-size: 12px; }.hero-brand small { display: block; margin-top: 4px; color: #6e7891; font-size: 7.5px; }
        .hero-code { margin-top: 9px; color: #6e7891; font-size: 9px; }
        .section { margin-top: 19px; }
        .section-label { margin-bottom: 8px; padding-bottom: 5px; border-bottom: 1px solid #dfe3eb; color: {{ $accent }}; font-size: 8px; font-weight: bold; letter-spacing: .8px; text-transform: uppercase; }
        .party-row { display: table; width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 5px 0; margin: 0 -5px; }
        .party-card { display: table-cell; width: 50%; min-height: 72px; padding: 9px 12px; border: 1px solid #dfe3eb; background: #fbfcfe; }
        .party-card + .party-card { border-top: 1px solid #dfe3eb; }
        .party-role { color: #6e7891; font-size: 7.5px; font-weight: bold; letter-spacing: .7px; text-transform: uppercase; }
        .party-name { margin: 5px 0 4px; color: #141824; font-size: 12px; font-weight: bold; }
        .summary-row { margin-top: 8px; }
        .summary-card { padding: 6px 10px; border: 1px solid #dfe3eb; }
        .summary-card + .summary-card { border-top: 0; }
        .summary-label { display: inline-block; width: 36%; color: #6e7891; font-size: 7px; text-transform: uppercase; }
        .summary-value { color: #141824; font-size: 10px; font-weight: bold; }
        .property-box { padding: 12px 14px; border: 1px solid #dfe3eb; background: #fbfcfe; }
        .clause { position: relative; margin-bottom: 12px; }
        .clause h3 { page-break-after: avoid; }
        .clause-body { white-space: pre-line; }
        .clause-number { position: absolute; top: 0; left: 0; width: 22px; height: 16px; padding-top: 6px; border-radius: 11px; color: #fff; background: {{ $accent }}; font-size: 8px; font-weight: bold; line-height: 1; text-align: center; }
        .clause-content { margin-left: 31px; }
        .conditions { min-height: 95px; padding: 12px 14px; border: 1px solid #dfe3eb; background: #fbfcfe; white-space: pre-line; }
        .notice { margin-top: 16px; padding: 10px 12px; border: 1px solid #f0d99a; color: #6b5521; background: #fff9e9; font-size: 8px; }
        .signatures { page-break-inside: avoid; }
        .signature-row { display: table; width: 100%; margin: 20px 0 0; table-layout: fixed; border-collapse: separate; border-spacing: 24px 0; }
        .signature-card { display: table-cell; width: 50%; margin: 0; padding: 0 8px 14px; vertical-align: top; text-align: center; }
        .signature-line { height: 28px; border-bottom: 1px solid #7f8797; }
        .signature-name { margin-top: 6px; font-weight: bold; }
        .pdf-page.page-break { page-break-before: always; }
        main > .pdf-page.page-break + .pdf-page.page-break { page-break-before: auto; }
        body.compact { font-size: 9px; line-height: 1.38; }.compact .section { margin-top: 14px; }.compact .clause { margin-bottom: 9px; }
    </style>
</head>
<body class="{{ $contractFormat === 'compact' ? 'compact' : 'professional' }}">
<footer>
    <span class="footer-left">{{ $footerText }} · Generado el {{ $generatedAt }}</span>
    <span class="footer-code">{{ $lease->code }}</span>
</footer>

<main>
    <div class="pdf-page">
    <section class="hero">
        <div class="hero-brand">
            @if ($logoDataUrl)
                <img src="{{ $logoDataUrl }}" alt="Logo"><br>
            @else
                <span class="hero-brand-mark">{{ mb_strtoupper(mb_substr($organization->name, 0, 1)) }}</span>
            @endif
            <strong>{{ $organization->name }}</strong>
            <small>{{ collect([$organization->address, $organization->phone])->filter()->join(' · ') }}</small>
        </div>
        <div class="eyebrow">{{ $title }}</div>
        <h1>{{ $lease->property->name }}</h1>
        <p class="muted">Acuerdo entre arrendador e inquilino para el uso de la propiedad descrita en este documento.</p>
        <div class="hero-code">Referencia: <strong>{{ $lease->code }}</strong> </div>
    </section>

    <section class="section">
        <div class="section-label">Partes del contrato</div>
        <div class="party-row">
            @foreach (['Arrendador' => $landlord, 'Inquilino' => $customer] as $role => $party)
            <div class="party-card">
                <div class="party-role">{{ $role }}</div>
                <div class="party-name">{{ $party['name'] }}</div>
                @if ($party['tax_id'])<div class="muted">{{ $idLabel }}: {{ $party['tax_id'] }}</div>@endif
                @foreach (array_filter([$party['address'], $party['email'], $party['phone']]) as $detail)<div class="muted">{{ $detail }}</div>@endforeach
            </div>
            @endforeach
        </div>
    </section>

    <section class="section">
        <div class="section-label">Propiedad arrendada</div>
        <div class="property-box">
            <h3>{{ $lease->property->name }} · {{ $lease->property->code }}</h3>
            <p class="muted">{{ $lease->property->address_line }}, {{ $lease->property->postal_code }} {{ $lease->property->city }}{{ $lease->property->region ? ', '.$lease->property->region : '' }} · {{ $countryName }}</p>
        </div>
    </section>

    <section class="section">
        <div class="section-label">Resumen económico y vigencia</div>
        <div class="summary-row">
            <div class="summary-card"><span class="summary-label">Renta mensual</span><span class="summary-value">{{ $monthlyRent }}</span></div>
            <div class="summary-card"><span class="summary-label">Depósito</span><span class="summary-value">{{ $deposit }}</span></div>
            <div class="summary-card"><span class="summary-label">Inicio</span><span class="summary-value">{{ $startDate }}</span></div>
            <div class="summary-card"><span class="summary-label">Finalización</span><span class="summary-value">{{ $endDate }}</span></div>
        </div>
        <p class="small muted" style="margin-top: 8px;">Día de cobro: {{ $lease->billing_day }} de cada mes · Moneda: {{ strtoupper($lease->currency) }} · Estado al generar: {{ $statusLabel }}</p>
    </section>

    </div>
    <div class="pdf-page page-break">
    <h2>Cláusulas</h2>

    @foreach ($clauses as $clause)
    <div class="clause"><div class="clause-number">{{ $loop->iteration }}</div><div class="clause-content"><h3>{{ $clause['title'] }}</h3><p class="clause-body">{{ $clause['body'] }}</p></div></div>
    @endforeach

    <section class="section">
        <div class="section-label">Condiciones registradas</div>
        <div class="conditions">{{ data_get($lease->terms, 'conditions') ?: 'No se han registrado condiciones particulares adicionales.' }}</div>
        <p class="small muted" style="margin-top: 7px;">Plazo de aviso registrado: {{ data_get($lease->terms, 'notice_days', 30) }} días.</p>
    </section>

    <section class="section signatures">
        <div class="section-label">Aceptación</div>
        <p>Las partes manifiestan haber leído y comprendido el contenido del contrato, aceptando sus condiciones. Se firma por duplicado o mediante el procedimiento electrónico habilitado, quedando cada parte en posesión de una copia.</p>
        <div class="signature-row">
            <div class="signature-card"><div class="signature-line"></div><div class="signature-name">{{ $landlord['name'] }}</div><div class="small muted">Arrendador</div></div>
            <div class="signature-card"><div class="signature-line"></div><div class="signature-name">{{ $customer['name'] }}</div><div class="small muted">Inquilino</div></div>
        </div>
    </section>

    @if ($usesBuiltInText)<div class="notice"><strong>Nota de uso:</strong> esta plantilla refleja los datos registrados en Rentora. Antes de su firma definitiva debe revisarse su adecuación a la legislación y a las circunstancias particulares del país de la propiedad.</div>@endif
    </div>
</main>
</body>
</html>
