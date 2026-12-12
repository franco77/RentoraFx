<?php

namespace App\Services\ElectronicInvoicing;

use App\Support\Money;
use App\Support\Taxes;
use DOMDocument;
use DOMElement;

/**
 * Escribe el documento en UBL 2.1 (ISO/IEC 19845) con uno de estos perfiles:
 * - en16931: norma europea. Un impuesto por concepto; la retención va como texto.
 * - peppol: la misma norma con los requisitos de la red Peppol.
 * - ubl: UBL general, con varios impuestos por concepto y retenciones propias.
 */
class UblDocument
{
    private const CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    private const CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    private const CUSTOMIZATION = [
        'en16931' => 'urn:cen.eu:en16931:2017',
        'peppol' => 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0',
    ];

    private DOMDocument $xml;

    private string $currency;

    private bool $european;

    public static function render(array $document, string $format): string
    {
        return (new self)->build($document, $format);
    }

    private function build(array $document, string $format): string
    {
        $this->currency = $document['currency'];
        $this->european = $format !== 'ubl';
        $credit = $document['type'] === 'credit_note';
        $root = $credit ? 'CreditNote' : 'Invoice';
        $lines = $document['lines'];
        $withheld = (int) $document['totals']['withheld_minor'];
        $outsideScope = self::isOutsideScope($lines);

        $this->xml = new DOMDocument('1.0', 'UTF-8');
        $this->xml->formatOutput = true;
        $node = $this->xml->appendChild($this->xml->createElementNS("urn:oasis:names:specification:ubl:schema:xsd:{$root}-2", $root));
        $node->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::CAC);
        $node->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::CBC);

        if (! $this->european) {
            $this->text($node, 'UBLVersionID', '2.1');
        }
        $this->text($node, 'CustomizationID', self::CUSTOMIZATION[$format] ?? null);
        $this->text($node, 'ProfileID', $format === 'peppol' ? 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0' : null);
        $this->text($node, 'ID', $document['code']);
        $this->text($node, 'IssueDate', $document['issued_at']);
        if (! $credit) {
            $this->text($node, 'DueDate', $document['due_at']);
        }
        $this->text($node, $credit ? 'CreditNoteTypeCode' : 'InvoiceTypeCode', $credit ? '381' : '380');
        // Peppol admite una sola nota, así que se juntan.
        $this->text($node, 'Note', implode("\n", array_filter([$document['reason'], $document['note'], $document['texts']['legal_text'] ?? null])));
        $this->text($node, 'DocumentCurrencyCode', $this->currency);
        $this->text($node, 'BuyerReference', $document['contract_code']);

        $period = $this->group($node, 'InvoicePeriod');
        $this->text($period, 'StartDate', $document['period']['from']);
        $this->text($period, 'EndDate', $document['period']['to']);
        if ($document['references']) {
            $reference = $this->group($this->group($node, 'BillingReference'), 'InvoiceDocumentReference');
            $this->text($reference, 'ID', $document['references']['code']);
            $this->text($reference, 'IssueDate', $document['references']['issued_at']);
        }
        $this->text($this->group($node, 'ContractDocumentReference'), 'ID', $document['contract_code']);

        $this->party($this->group($node, 'AccountingSupplierParty'), $document['issuer'], true, $outsideScope);
        $this->party($this->group($node, 'AccountingCustomerParty'), $document['customer'], false, $outsideScope);
        if ($terms = $this->paymentTerms($document, $credit)) {
            $this->text($this->group($node, 'PaymentTerms'), 'Note', $terms);
        }
        $this->taxTotals($node, $lines);
        if (! $this->european && ! $credit) {
            $this->withholdings($node, $lines);
        }

        $base = (int) $document['totals']['subtotal_minor'];
        $inclusive = $base + (int) $document['totals']['tax_minor'];
        $totals = $this->group($node, 'LegalMonetaryTotal');
        $this->amount($totals, 'LineExtensionAmount', $base);
        $this->amount($totals, 'TaxExclusiveAmount', $base);
        $this->amount($totals, 'TaxInclusiveAmount', $inclusive);
        // La norma europea no resta las retenciones del total: se informan en las condiciones de pago.
        $this->amount($totals, 'PayableAmount', $this->european ? $inclusive : $inclusive - $withheld);

        foreach (array_values($lines) as $index => $line) {
            $this->line($node, $line, $index + 1, $credit);
        }

        return $this->xml->saveXML();
    }

    private function party(DOMElement $parent, array $data, bool $seller, bool $outsideScope): void
    {
        $party = $this->group($parent, 'Party');
        if ($data['electronic_address'] ?? null) {
            [$scheme, $id] = explode(':', $data['electronic_address'], 2);
            $this->text($party, 'EndpointID', $id, ['schemeID' => $scheme]);
        }
        $this->text($this->group($party, 'PartyName'), 'Name', $data['name']);
        $address = $this->group($party, 'PostalAddress');
        $this->text($address, 'StreetName', $data['address']);
        $this->text($this->group($address, 'Country'), 'IdentificationCode', $data['country']);

        $taxId = $data['tax_id'];
        if ($this->european) {
            $vat = $this->vatNumber((string) $taxId, (string) $data['country'], $seller);
            $registered = $vat !== null && ! $outsideScope;
        } else {
            $vat = $taxId;
            $registered = (bool) $taxId;
        }
        if ($registered) {
            $scheme = $this->group($party, 'PartyTaxScheme');
            $this->text($scheme, 'CompanyID', $vat);
            $this->text($this->group($scheme, 'TaxScheme'), 'ID', $this->european ? 'VAT' : 'TAX');
        }
        $legal = $this->group($party, 'PartyLegalEntity');
        $this->text($legal, 'RegistrationName', $data['name']);
        $this->text($legal, 'CompanyID', $taxId);
        if ($data['phone'] || $data['email']) {
            $contact = $this->group($party, 'Contact');
            $this->text($contact, 'Telephone', $data['phone']);
            $this->text($contact, 'ElectronicMail', $data['email']);
        }
    }

    /**
     * La norma europea exige el prefijo del país en el número de IVA. El del emisor
     * se completa; el del cliente solo se usa si ya lo trae, porque un documento
     * de identidad no es un número de IVA.
     */
    private function vatNumber(string $taxId, string $country, bool $complete): ?string
    {
        $number = strtoupper(preg_replace('/[\s.\-]/', '', $taxId));
        $prefix = $country === 'GR' ? 'EL' : $country;
        if ($number === '' || $prefix === '') {
            return null;
        }

        return str_starts_with($number, $prefix) ? $number : ($complete ? $prefix.$number : null);
    }

    private function paymentTerms(array $document, bool $credit): ?string
    {
        $withheld = collect($document['lines'])->flatMap(fn (array $line) => $line['taxes'])->where('kind', 'withheld')->groupBy(fn (array $tax) => $tax['name'].' '.Taxes::rate($tax['rate']));
        if (! $this->european || $withheld->isEmpty()) {
            return null;
        }

        return $withheld->map(fn ($group, string $label) => "Retención {$label} %: ".Money::format((int) $group->sum('amount_minor'), $this->currency))->join('. ')
            .'. '.($credit ? 'Importe neto a favor del cliente' : 'Importe neto a pagar').': '.Money::format((int) $document['totals']['total_minor'], $this->currency).'.';
    }

    private function taxTotals(DOMElement $node, array $lines): void
    {
        $rows = collect($lines)->flatMap(fn (array $line) => $this->categories($line));
        foreach ($rows->groupBy($this->european ? fn () => 'VAT' : 'scheme') as $taxes) {
            $total = $this->group($node, 'TaxTotal');
            $this->amount($total, 'TaxAmount', (int) $taxes->sum('amount_minor'));
            foreach ($taxes->groupBy(fn (array $tax) => $tax['code'].'|'.$tax['rate']) as $group) {
                $subtotal = $this->group($total, 'TaxSubtotal');
                $this->amount($subtotal, 'TaxableAmount', (int) $group->sum('base_minor'));
                $this->amount($subtotal, 'TaxAmount', (int) $group->sum('amount_minor'));
                $this->category($subtotal, 'TaxCategory', $group[0], $group->pluck('reason')->filter()->unique()->join(' '));
            }
        }
    }

    private function withholdings(DOMElement $node, array $lines): void
    {
        $rows = collect($lines)->flatMap(fn (array $line) => collect($line['taxes'])->where('kind', 'withheld')
            ->map(fn (array $tax) => ['scheme' => $tax['name'], 'code' => 'S', 'rate' => (float) $tax['rate'], 'base_minor' => $line['base_minor'], 'amount_minor' => $tax['amount_minor']]));
        foreach ($rows->groupBy('scheme') as $taxes) {
            $total = $this->group($node, 'WithholdingTaxTotal');
            $this->amount($total, 'TaxAmount', (int) $taxes->sum('amount_minor'));
            foreach ($taxes->groupBy(fn (array $tax) => (string) $tax['rate']) as $group) {
                $subtotal = $this->group($total, 'TaxSubtotal');
                $this->amount($subtotal, 'TaxableAmount', (int) $group->sum('base_minor'));
                $this->amount($subtotal, 'TaxAmount', (int) $group->sum('amount_minor'));
                $this->category($subtotal, 'TaxCategory', $group[0]);
            }
        }
    }

    private function line(DOMElement $node, array $line, int $number, bool $credit): void
    {
        $element = $this->group($node, $credit ? 'CreditNoteLine' : 'InvoiceLine');
        $this->text($element, 'ID', (string) $number);
        $this->text($element, $credit ? 'CreditedQuantity' : 'InvoicedQuantity', '1', ['unitCode' => 'C62']);
        $this->amount($element, 'LineExtensionAmount', $line['base_minor']);
        $categories = $this->categories($line);
        if (! $this->european) {
            foreach ($categories as $tax) {
                $total = $this->group($element, 'TaxTotal');
                $this->amount($total, 'TaxAmount', $tax['amount_minor']);
                $subtotal = $this->group($total, 'TaxSubtotal');
                $this->amount($subtotal, 'TaxableAmount', $line['base_minor']);
                $this->amount($subtotal, 'TaxAmount', $tax['amount_minor']);
                $this->category($subtotal, 'TaxCategory', $tax);
            }
        }
        $item = $this->group($element, 'Item');
        $this->text($item, 'Name', $line['description']);
        foreach ($categories as $tax) {
            $this->category($item, 'ClassifiedTaxCategory', $tax);
        }
        $this->amount($this->group($element, 'Price'), 'PriceAmount', $line['base_minor']);
    }

    /** Impuestos que se suman en un concepto, o su motivo de exención si no lleva ninguno. */
    private function categories(array $line): array
    {
        $added = array_values(array_filter($line['taxes'], fn (array $tax) => $tax['kind'] === 'added'));
        if ($added === []) {
            return [[
                'scheme' => 'TAX', 'code' => $line['exemption']['code'] ?? 'E', 'rate' => 0.0, 'base_minor' => $line['base_minor'],
                'amount_minor' => 0, 'reason' => $line['exemption']['reason'] ?? null,
            ]];
        }

        return array_map(fn (array $tax) => [
            'scheme' => $tax['name'], 'code' => 'S', 'rate' => (float) $tax['rate'], 'base_minor' => $line['base_minor'],
            'amount_minor' => $tax['amount_minor'], 'reason' => null,
        ], $added);
    }

    private function category(DOMElement $parent, string $name, array $tax, string $reason = ''): void
    {
        $category = $this->group($parent, $name);
        $this->text($category, 'ID', $tax['code']);
        $this->text($category, 'Percent', $tax['code'] === 'O' ? null : (string) $tax['rate']);
        $this->text($category, 'TaxExemptionReason', $tax['code'] === 'Z' ? null : $reason);
        $scheme = $this->group($category, 'TaxScheme');
        $this->text($scheme, 'ID', $this->european ? 'VAT' : $tax['scheme']);
        $this->text($scheme, 'Name', $this->european || $tax['scheme'] === 'TAX' ? null : $tax['scheme']);
    }

    public static function isOutsideScope(array $lines): bool
    {
        return collect($lines)->contains(fn (array $line) => ($line['exemption']['code'] ?? null) === 'O');
    }

    private function group(DOMElement $parent, string $name): DOMElement
    {
        return $parent->appendChild($this->xml->createElementNS(self::CAC, "cac:{$name}"));
    }

    private function amount(DOMElement $parent, string $name, int $minor): void
    {
        $this->text($parent, $name, number_format($minor / 100, Money::decimals($this->currency), '.', ''), ['currencyID' => $this->currency]);
    }

    /** Omite los elementos vacíos, que la norma no admite. */
    private function text(DOMElement $parent, string $name, ?string $value, array $attributes = []): void
    {
        $value = trim((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value));
        if ($value === '') {
            return;
        }
        $element = $this->xml->createElementNS(self::CBC, "cbc:{$name}");
        $element->appendChild($this->xml->createTextNode($value));
        foreach ($attributes as $key => $attribute) {
            $element->setAttribute($key, $attribute);
        }
        $parent->appendChild($element);
    }
}
