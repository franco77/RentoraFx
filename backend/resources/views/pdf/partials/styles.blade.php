{{-- Estilo común de los documentos. Cada plantilla añade debajo solo lo suyo. --}}
/* Un solo flujo: el documento ocupa las páginas que pide su texto, sin saltos forzados. */
@page { margin: 36pt {{ $pageMargin }}pt 52pt; }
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
.letterhead .muted, .letterhead .reference div { font-size: 7pt; }
h1 { margin: 13pt 0 10pt; color: #141824; font-size: 15pt; line-height: 1.2; }
.facts td { padding: 5pt 8pt 6pt; border: .5pt solid #cfd4de; }
.facts .label { color: #5d667a; font-size: 7pt; }
.facts strong { color: #141824; font-size: 8.5pt; }
h2 { margin: 14pt 0 6pt; color: #141824; font-size: 10pt; line-height: 1.2; page-break-after: avoid; }
.text { white-space: pre-line; }
.amount { text-align: right; white-space: nowrap; }
/* Tablas de importes: mismas líneas y sangrías que la ficha. */
.lines { table-layout: auto; }
.lines th { padding: 4pt 8pt; border-bottom: .75pt solid #5d667a; color: #5d667a; font-size: 7pt; font-weight: normal; text-align: left; }
.lines th.amount { text-align: right; }
.lines td { padding: 4pt 8pt; border-bottom: .5pt solid #cfd4de; }
.lines tr { page-break-inside: avoid; }
.lines .total td { border-bottom: 0; color: #141824; font-weight: bold; }
.charges { margin-top: 14pt; }
.totals { table-layout: auto; width: 56%; margin: 6pt 0 0 44%; page-break-inside: avoid; }
.totals td { padding: 3pt 8pt; }
.totals .due td { padding: 6pt 8pt; border-top: 1.5pt solid {{ $accent }}; color: #141824; font-size: 10pt; font-weight: bold; }
.totals .balance td { border-top: .5pt solid #cfd4de; font-weight: bold; }
.note { margin-top: 10pt; color: #5d667a; font-size: 7pt; white-space: pre-line; }
/* Bloque de firmas: no se parte entre páginas. */
.signatures { margin-top: 14pt; page-break-inside: avoid; }
.signatures h2 { margin-top: 0; }
.signatures table { margin-top: 10pt; }
.signatures .gap { width: 8%; }
.signatures .space { height: 46pt; border-bottom: .75pt solid #5d667a; }
.signatures .signer { padding-top: 4pt; }
.signatures .date { padding-top: 9pt; }
.paid { color: #137333; }
.overdue { color: #b42318; }
