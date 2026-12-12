<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $invoice->code }}</title>
    <style>
        @include('pdf.partials.styles')
        .charges { margin-top: 14pt; }
        .totals { width: 56%; margin: 6pt 0 0 44%; page-break-inside: avoid; }
        .totals td { padding: 3pt 8pt; }
        .totals .due td { padding: 6pt 8pt; border-top: 1.5pt solid {{ $accent }}; color: #141824; font-size: 10pt; font-weight: bold; }
        .totals .balance td { border-top: .5pt solid #cfd4de; font-weight: bold; }
        .message { margin-top: 14pt; }
        .note { margin-top: 10pt; color: #5d667a; font-size: 7pt; white-space: pre-line; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead', ['reference' => $invoice->code, 'status' => $statusLabel])

<main>
    <table class="facts">
        <tr>
            @foreach (['Emisor' => $issuer, 'Cliente' => $customer] as $role => $party)
            <td colspan="3">
                @include('pdf.partials.party')
            </td>
            @endforeach
        </tr>
        <tr>
            <td colspan="4">
                <div class="label">Propiedad</div>
                <strong>{{ $property->name }}</strong>
                <div>{{ collect([$property->address_line, trim($property->postal_code.' '.$property->city)])->filter()->join(', ') }}</div>
            </td>
            <td colspan="2"><div class="label">Contrato</div><strong>{{ $invoice->lease->code }}</strong></td>
        </tr>
        <tr>
            @foreach (['Período' => $period, 'Emisión' => $issuedAt, 'Vencimiento' => $dueAt] as $label => $fact)
            <td colspan="2"><div class="label">{{ $label }}</div><strong>{{ $fact }}</strong></td>
            @endforeach
        </tr>
    </table>

    <table class="lines charges">
        <thead><tr><th>Concepto</th><th class="amount">Importe</th></tr></thead>
        <tbody>
        @forelse ($charges as $charge)
            <tr><td>{{ $charge['description'] }}</td><td class="amount">{{ $charge['amount'] }}</td></tr>
        @empty
            <tr><td>Renta mensual</td><td class="amount">{{ $subtotal }}</td></tr>
        @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Base imponible</td><td class="amount">{{ $subtotal }}</td></tr>
        @foreach ($taxes as $tax)
        <tr><td>{{ $tax['label'] }}</td><td class="amount">{{ $tax['amount'] }}</td></tr>
        @endforeach
        @if ($invoice->late_fee_minor > 0)
        <tr><td>Recargo por mora</td><td class="amount">{{ $lateFee }}</td></tr>
        @endif
        <tr class="due"><td>Total a pagar</td><td class="amount">{{ $total }}</td></tr>
        <tr><td>Pagado</td><td class="amount">{{ $paid }}</td></tr>
        <tr class="balance {{ $invoice->balance_minor > 0 ? 'overdue' : '' }}"><td>Saldo pendiente</td><td class="amount">{{ $balance }}</td></tr>
        @if ($overpaid)
        <tr class="balance"><td>Pagado de más, a devolver</td><td class="amount">{{ $overpaid }}</td></tr>
        @endif
    </table>

    @if ($payments->isNotEmpty())
    <h2>Pagos recibidos</h2>
    <table class="lines">
        <thead><tr><th>Fecha</th><th>Método</th><th>Referencia</th><th class="amount">Importe</th></tr></thead>
        <tbody>
        @foreach ($payments as $payment)
            <tr>
                <td>{{ $payment->paid_at->format('d/m/Y') }}</td>
                <td>{{ match ($payment->method) { 'bank_transfer' => 'Transferencia', 'direct_debit' => 'Domiciliación', 'card' => 'Tarjeta', 'cash' => 'Efectivo', default => 'Otro' } }}</td>
                <td>{{ $payment->provider_reference ?: '-' }}</td>
                <td class="amount">{{ \App\Support\Money::format((int) $payment->amount_minor, $payment->currency) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    <p class="message">{{ match (true) {
        $invoice->status === 'cancelled' => 'Este recibo está anulado y no requiere ningún pago.',
        $invoice->status === 'overdue' => "El plazo de pago venció el {$dueAt}. Queda un saldo de {$balance}.",
        $invoice->balance_minor > 0 => "Queda un saldo de {$balance}, que debe pagarse como máximo el {$dueAt}.",
        default => 'Este recibo está completamente pagado. Conserva este comprobante para tus registros.',
    } }}</p>

    @if ($invoice->relationLoaded('electronicDocuments') && $invoice->electronicDocuments->isNotEmpty())
    <p class="note">Documentos electrónicos: {{ $invoice->electronicDocuments->map(fn ($item) => ($item->type === 'credit_note' ? 'nota de crédito ' : 'factura ').$item->code)->join(', ', ' y ') }}.</p>
    @endif
    @foreach (array_filter([$legalNote, $legalText]) as $text)
    <p class="note">{{ $text }}</p>
    @endforeach
</main>
</body>
</html>
