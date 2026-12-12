<?php

namespace Tests\Feature;

use App\Models\ElectronicDocument;
use App\Models\Invoice;
use App\Models\SystemSetting;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\ElectronicInvoicing\DocumentSender;
use App\Services\LeaseInvoiceGenerator;
use App\Services\RentalBillingProcessor;
use App\Support\PublicUrl;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ElectronicInvoicingTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    /** IP pública literal: evita consultar DNS durante las pruebas. */
    private const ENDPOINT = 'https://93.184.215.14/documentos';

    private User $admin;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-03-01 10:00:00');
        $this->rental(['start_date' => '2026-03-01']);
        $this->admin = $this->user('admin');
        $this->organization->update(['legal_name' => 'Gestora S.L.', 'tax_id' => 'B12345674', 'address' => 'Gran Vía 1, Madrid']);
        $this->tenant->update(['legal_name' => 'Cliente & Hijos', 'billing_address' => 'Calle Cliente 8']);
        $this->tenant->tenantProfile()->create(['document_type' => 'NIF', 'document_number_encrypted' => Crypt::encryptString('12345678Z')]);
        $this->taxes([['name' => 'IVA', 'rate' => 21, 'kind' => 'added'], ['name' => 'IRPF', 'rate' => 19, 'kind' => 'withheld']]);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-03-01');
        $this->invoice = Invoice::sole();
    }

    public function test_settings_are_private_and_keys_are_never_returned(): void
    {
        $this->as($this->owner)->getJson('/api/v1/electronic-invoicing')->assertForbidden();
        $this->as($this->admin)->getJson('/api/v1/electronic-invoicing')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.credit_series', 'NC');
        foreach (['http://93.184.215.14/x', 'https://127.0.0.1/x', 'https://10.0.0.8/x', 'https://169.254.169.254/latest', 'https://[::1]/x', 'https://[::ffff:127.0.0.1]/x', 'https://100.64.0.1/x', 'https://u:p@93.184.215.14/x'] as $endpoint) {
            $this->assertNull(PublicUrl::connection($endpoint), $endpoint);
            $this->configure(['endpoint' => $endpoint])->assertUnprocessable()->assertJsonValidationErrors('endpoint');
        }
        $this->configure(['token' => 'clave-muy-secreta'])->assertOk()->assertJsonPath('data.token_configured', true)->assertJsonPath('data.connected', false)->assertJsonMissing(['token' => 'clave-muy-secreta']);
        $secret = $this->postJson('/api/v1/electronic-invoicing/secret')->assertCreated()->json('data.secret');
        $this->getJson('/api/v1/electronic-invoicing')->assertJsonPath('data.connected', true);

        $stored = DB::table('system_settings')->where('key', 'e_invoicing')->value('value').DB::table('audit_logs')->pluck('after_data')->join('');
        $this->assertStringNotContainsString('clave-muy-secreta', $stored);
        $this->assertStringNotContainsString($secret, $stored);
        $this->as($this->tenant)->getJson('/api/v1/settings')->assertJsonPath('data.settings.e_invoicing', ['enabled' => true]);

        // La clave de un proveedor no se entrega a otro.
        $this->as($this->admin)->configure(['endpoint' => 'https://93.184.215.15/x'])->assertOk()->assertJsonPath('data.token_configured', false);
    }

    public function test_an_invoice_is_issued_once_and_its_lines_are_locked(): void
    {
        $this->as($this->admin)->issue()->assertUnprocessable();
        $this->configure(['delivery' => 'manual'])->assertOk();
        $this->as($this->owner)->issue()->assertForbidden();
        $this->as($this->tenant)->issue()->assertForbidden();

        $document = $this->as($this->admin)->issue()->assertCreated()
            ->assertJsonPath('data.code', 'REC-2026-00001')->assertJsonPath('data.status', 'issued')->assertJsonPath('data.total_minor', 102000)
            ->assertJsonMissingPath('data.payload')->assertJsonMissingPath('data.xml')->json('data');
        $this->issue()->assertUnprocessable();
        $stored = DB::table('electronic_documents')->first();
        $this->assertStringNotContainsString('12345678Z', $stored->payload.$stored->xml);

        // Un cargo posterior va en una factura complementaria, y se puede quitar mientras no esté en ella.
        $charge = $this->postJson("/api/v1/invoices/{$this->invoice->id}/charges", ['type' => 'utilities', 'description' => 'Agua', 'amount_minor' => 1000, 'tax_rate' => 10])->assertCreated()->json('data.lines');
        $second = $this->issue()->assertCreated()->assertJsonPath('data.total_minor', 1100)->assertJsonPath('data.code', 'REC-2026-00002')->json('data');
        $this->deleteJson("/api/v1/invoices/{$this->invoice->id}/charges/".collect($charge)->firstWhere('type', 'utilities')['id'])->assertUnprocessable();

        $xml = $this->get("/api/v1/electronic-documents/{$document['id']}/document.xml")->assertOk()->streamedContent();
        $this->assertSame(hash('sha256', $xml), $stored->xml_hash);
        $this->get("/api/v1/electronic-documents/{$second['id']}/document.pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/api/v1/invoices/{$this->invoice->id}/receipt.pdf")->assertOk();

        $this->as($this->tenant)->getJson('/api/v1/electronic-documents')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('can_issue', false);
        $this->as($this->user('tenant'))->getJson('/api/v1/electronic-documents')->assertJsonPath('total', 0);
        $this->get("/api/v1/electronic-documents/{$document['id']}/document.xml")->assertNotFound();
        $this->as($this->user('owner'))->get("/api/v1/electronic-documents/{$document['id']}/document.pdf")->assertNotFound();
        $first = $this->organization;
        $this->rental();
        $this->as($this->user('admin'))->get("/api/v1/electronic-documents/{$document['id']}/document.xml")->assertNotFound();
        $this->organization = $first;
    }

    public function test_xml_follows_the_european_norm_and_general_ubl(): void
    {
        $this->as($this->admin)->configure(['delivery' => 'manual']);
        $xml = $this->xml($this->issue()->json('data.id'));
        $this->assertSame('urn:cen.eu:en16931:2017', $this->value($xml, '/*/cbc:CustomizationID'));
        $this->assertSame('ESB12345674', $this->value($xml, '//cac:AccountingSupplierParty//cac:PartyTaxScheme/cbc:CompanyID'));
        $this->assertSame('Cliente & Hijos', $this->value($xml, '//cac:AccountingCustomerParty//cbc:RegistrationName'));
        $this->assertSame('12345678Z', $this->value($xml, '//cac:AccountingCustomerParty//cac:PartyLegalEntity/cbc:CompanyID'));
        $this->assertSame(['1000.00', '210.00', '1210.00'], [$this->value($xml, '//cbc:TaxExclusiveAmount'), $this->value($xml, '/*/cac:TaxTotal/cbc:TaxAmount'), $this->value($xml, '//cbc:PayableAmount')]);
        $this->assertStringContainsString('Retención IRPF 19 %: 190,00 EUR. Importe neto a pagar: 1.020,00 EUR.', $this->value($xml, '//cac:PaymentTerms/cbc:Note'));
        $this->assertSame('2026-03-31', $this->value($xml, '//cac:InvoicePeriod/cbc:EndDate'));

        // Varios impuestos por concepto: solo en UBL general.
        $this->taxes([['name' => 'IVA', 'rate' => 19, 'kind' => 'added'], ['name' => 'ICA', 'rate' => 1, 'kind' => 'added'], ['name' => 'ReteFuente', 'rate' => 3.5, 'kind' => 'withheld']]);
        $this->travelTo('2026-04-01 10:00:00');
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-04-01');
        $this->invoice = Invoice::whereDate('period', '2026-04-01')->sole();
        $this->as($this->admin)->issue()->assertUnprocessable()->assertJsonPath('errors.document.0', 'El formato europeo admite un solo impuesto por concepto. Usa el formato UBL general o separa los conceptos.');
        $this->configure(['delivery' => 'manual', 'format' => 'ubl']);
        $xml = $this->xml($this->issue()->assertCreated()->json('data.id'));
        $this->assertSame(['IVA', 'ICA'], [$this->value($xml, '(/*/cac:TaxTotal)[1]//cac:TaxScheme/cbc:ID'), $this->value($xml, '(/*/cac:TaxTotal)[2]//cac:TaxScheme/cbc:ID')]);
        $this->assertSame(['35.00', '1165.00'], [$this->value($xml, '/*/cac:WithholdingTaxTotal/cbc:TaxAmount'), $this->value($xml, '//cbc:PayableAmount')]);
    }

    public function test_missing_data_is_explained_and_does_not_use_a_number(): void
    {
        $this->as($this->admin)->configure(['delivery' => 'manual', 'format' => 'peppol']);
        $this->organization->update(['tax_id' => null]);
        $this->tenant->tenantProfile()->update(['document_number_encrypted' => null]);
        $errors = $this->issue()->assertUnprocessable()->json('errors.document');
        $this->assertSame(['Falta identificación fiscal del emisor (Gestora S.L.).', 'Falta identificación fiscal del inquilino (Cliente & Hijos).', 'Peppol exige la dirección electrónica del emisor y del inquilino.'], $errors);
        $this->postJson('/api/v1/electronic-documents/issue-pending')->assertOk()->assertJsonPath('data.issued', 0)->assertJsonPath('data.blocked.0.code', 'REC-2026-00001');

        // Una renta exenta necesita su motivo.
        $this->organization->update(['tax_id' => 'B12345674']);
        $this->configure(['delivery' => 'manual', 'require_customer_id' => false]);
        $this->invoice->lines()->update(['taxes' => '[]', 'tax_rate' => 0, 'total_minor' => 100000]);
        $this->issue()->assertUnprocessable()->assertJsonPath('errors.document.0', 'Falta el motivo de exención. Escríbelo como nota legal del perfil de impuestos o en los ajustes de factura electrónica.');
        $this->configure(['delivery' => 'manual', 'require_customer_id' => false, 'exemption_reason' => 'Art. 20 LIVA']);
        $xml = $this->xml($this->issue()->assertCreated()->json('data.id'));
        $this->assertSame(['E', 'Art. 20 LIVA'], [$this->value($xml, '//cac:ClassifiedTaxCategory/cbc:ID'), $this->value($xml, '//cbc:TaxExemptionReason')]);
    }

    public function test_credit_notes_correct_the_receipt_and_the_tax_report(): void
    {
        $this->as($this->admin)->configure(['delivery' => 'manual']);
        $document = $this->issue()->json('data');
        $line = $this->getJson("/api/v1/electronic-documents/{$document['id']}/remaining")->assertOk()->json('data.0');
        $credit = fn (array $data) => $this->postJson("/api/v1/electronic-documents/{$document['id']}/credit-note", ['reason' => 'Descuento por avería', ...$data]);

        $note = $credit(['mode' => 'partial', 'lines' => [['line_id' => $line['line_id'], 'base_minor' => 33333]]])->assertCreated()
            ->assertJsonPath('data.code', 'NC-2026-00001')->assertJsonPath('data.subtotal_minor', 33333)->assertJsonPath('data.tax_minor', 7000)->assertJsonPath('data.withheld_minor', 6333)->json('data');
        $this->assertSame([66667, 14000, 12667, 68000, 68000], $this->amounts());
        $xml = $this->xml($note['id']);
        $this->assertSame(['CreditNote', 'REC-2026-00001', '381'], [$xml->document->documentElement->localName, $this->value($xml, '//cac:InvoiceDocumentReference/cbc:ID'), $this->value($xml, '//cbc:CreditNoteTypeCode')]);
        $credit(['mode' => 'partial', 'lines' => [['line_id' => $line['line_id'], 'base_minor' => 66668]]])->assertUnprocessable();
        $this->postJson("/api/v1/electronic-documents/{$note['id']}/credit-note", ['mode' => 'full', 'reason' => 'No procede'])->assertUnprocessable();

        // La rectificación cuenta en su propia fecha, no en la de la factura.
        $this->travelTo('2026-04-02 10:00:00');
        $this->as($this->admin);
        $credit(['mode' => 'full'])->assertCreated()->assertJsonPath('data.subtotal_minor', 66667)->assertJsonPath('data.tax_minor', 14000);
        $this->assertSame([0, 0, 0, 0, 0], $this->amounts());
        $this->assertSame('cancelled', $this->invoice->fresh()->status);
        $credit(['mode' => 'full'])->assertUnprocessable();
        $this->getJson('/api/v1/reports/taxes?from=2026-03-01&to=2026-03-31')->assertJsonPath('data.totals.0.documents', 2)->assertJsonPath('data.totals.0.base_minor', 66667)->assertJsonPath('data.totals.0.added_minor', 14000)->assertJsonPath('data.taxes.0.amount_minor', 14000);
        $this->getJson('/api/v1/reports/taxes?from=2026-04-01&to=2026-04-30')->assertJsonPath('data.totals.0.base_minor', -66667);
        $csv = $this->get('/api/v1/reports/taxes.csv?from=2026-01-01&to=2026-12-31')->streamedContent();
        $this->assertStringContainsString('-333,33;-70,00;63,33;0,00;-340,00;EUR;"Nota de crédito";REC-2026-00001', $csv);
    }

    public function test_a_wrong_invoice_is_replaced_without_changing_the_debt(): void
    {
        $this->as($this->admin)->configure(['delivery' => 'manual']);
        $document = $this->issue()->json('data');
        $this->tenant->update(['legal_name' => 'Nombre correcto']);
        $replacement = $this->postJson("/api/v1/electronic-documents/{$document['id']}/credit-note", ['mode' => 'replace', 'reason' => 'Nombre equivocado'])
            ->assertCreated()->assertJsonPath('data.type', 'invoice')->assertJsonPath('data.code', 'REC-2026-00002')->json('data');
        $this->assertSame([100000, 21000, 19000, 102000, 102000], $this->amounts());
        $this->assertSame('Nombre correcto', $this->value($this->xml($replacement['id']), '//cac:AccountingCustomerParty//cbc:RegistrationName'));
        $note = ElectronicDocument::where('type', 'credit_note')->sole();
        $this->assertSame('Cliente & Hijos', $note->payload['customer']['name']);
        $this->getJson('/api/v1/reports/taxes?from=2026-03-01&to=2026-03-31')->assertJsonPath('data.totals.0.base_minor', 100000)->assertJsonPath('data.totals.0.documents', 3);
        $this->issue()->assertUnprocessable();

        // El siguiente recibo no repite el número de la factura sustituta.
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-04-01');
        $this->assertSame('REC-2026-00003', Invoice::whereDate('period', '2026-04-01')->value('code'));
    }

    public function test_the_provider_receives_a_signed_document_and_answers(): void
    {
        $secret = $this->connect(['token' => 'token-proveedor']);
        Http::fake([self::ENDPOINT => Http::response(['status' => 'accepted', 'reference' => 'P-1', 'official_id' => 'CUFE-9', 'verification_url' => 'https://hacienda.example/v?id=9'])]);
        $document = $this->issue()->assertCreated()->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.official_id', 'CUFE-9')->json('data');
        Http::assertSent(function ($request) use ($secret, $document) {
            $body = $request->data();

            return DocumentSender::isSigned($request->body(), $request->header('X-Rentora-Signature')[0], $secret)
                && $request->hasHeader('Authorization', 'Bearer token-proveedor') && $request->hasHeader('Idempotency-Key', "{$document['id']}-1")
                && $body['document']['customer']['tax_id'] === '12345678Z' && hash('sha256', base64_decode($body['xml'])) === $body['xml_sha256'];
        });
        $this->get("/api/v1/electronic-documents/{$document['id']}/document.pdf")->assertOk();
        $this->postJson("/api/v1/electronic-documents/{$document['id']}/retry")->assertUnprocessable();

        // Una respuesta definitiva ya no cambia, y una dirección peligrosa no se guarda.
        $this->providerAnswers($secret, ['id' => $document['id'], 'revision' => 1, 'status' => 'rejected', 'message' => 'Tarde'])->assertOk()->assertJsonPath('data.status', 'accepted');
        $record = app(DocumentSender::class)->resolve(tap(ElectronicDocument::sole())->update(['status' => 'sent', 'verification_url' => null]), 1, 'sent', ['verification_url' => 'javascript:alert(1)', 'official_id' => ['x']]);
        $this->assertSame([null, 'CUFE-9'], [$record->verification_url, $record->official_id]);
    }

    public function test_callbacks_need_a_recent_valid_signature(): void
    {
        $secret = $this->connect();
        Http::fake([self::ENDPOINT => Http::response(['status' => 'pending', 'reference' => 'P-2'], 202)]);
        $document = $this->issue()->assertJsonPath('data.status', 'sent')->assertJsonPath('data.provider_reference', 'P-2')->json('data');
        $answer = ['id' => $document['id'], 'revision' => 1, 'status' => 'accepted', 'official_id' => 'UUID-1'];
        $this->providerAnswers('otra-clave', $answer)->assertUnauthorized();
        $this->providerAnswers($secret, $answer, time() - 900)->assertUnauthorized();
        $this->providerAnswers($secret, [...$answer, 'revision' => 2])->assertOk()->assertJsonPath('data.status', 'sent');
        $this->providerAnswers($secret, $answer)->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->assertSame('P-2', ElectronicDocument::sole()->provider_reference);
    }

    public function test_a_rejected_invoice_keeps_its_number_and_can_be_corrected(): void
    {
        $this->connect();
        Http::fakeSequence(self::ENDPOINT)->push(['message' => 'NIF no censado'], 422)->push(['status' => 'accepted']);
        $document = $this->issue()->assertCreated()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.message', 'NIF no censado')->json('data');
        $this->as($this->tenant)->getJson('/api/v1/electronic-documents')->assertJsonPath('total', 0);

        // Rechazada: no cuenta como emitida y sus conceptos vuelven a estar abiertos.
        $this->as($this->admin)->getJson('/api/v1/reports/taxes?from=2026-03-01&to=2026-03-31')->assertJsonPath('data.totals.0.documents', 1)->assertJsonPath('data.totals.0.base_minor', 100000);
        $this->getJson('/api/v1/electronic-documents')->assertJsonPath('pending_invoices', 0);
        $this->postJson("/api/v1/invoices/{$this->invoice->id}/charges", ['type' => 'other', 'description' => 'Olvidado', 'amount_minor' => 5000, 'tax_rate' => 21])->assertCreated();
        $this->postJson("/api/v1/electronic-documents/{$document['id']}/retry")->assertOk()
            ->assertJsonPath('data.id', $document['id'])->assertJsonPath('data.code', 'REC-2026-00001')->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.subtotal_minor', 105000);
        $this->assertSame(1, ElectronicDocument::count());
    }

    public function test_delivery_is_retried_and_credit_notes_wait_for_their_invoice(): void
    {
        $this->connect();
        $online = false;
        Http::fake([self::ENDPOINT => function () use (&$online) {
            throw_unless($online, new ConnectionException('timeout'));

            return Http::response(['status' => 'accepted']);
        }]);
        $document = $this->issue()->assertCreated()->assertJsonPath('data.status', 'queued')->assertJsonPath('data.message', 'No se pudo conectar con el proveedor.')->json('data');
        $note = $this->postJson("/api/v1/electronic-documents/{$document['id']}/credit-note", ['mode' => 'full', 'reason' => 'Error'])->assertCreated()->assertJsonPath('data.attempts', 0)->json('data');
        $this->assertSame(['sent' => 0, 'failed' => 0], app(DocumentSender::class)->sendDue());

        $this->travel(6)->minutes();
        $online = true;
        $this->artisan('rentora:send-electronic-documents')->assertSuccessful();
        $this->assertSame('accepted', ElectronicDocument::find($document['id'])->status);
        $this->artisan('rentora:send-electronic-documents')->assertSuccessful();
        $this->assertSame('accepted', ElectronicDocument::find($note['id'])->status);
        Http::assertSentCount(2);
    }

    public function test_delivery_stops_after_the_last_attempt_or_a_bad_key(): void
    {
        $this->connect();
        Http::fake([self::ENDPOINT => Http::response([], 503)]);
        $document = $this->issue()->assertJsonPath('data.status', 'queued')->json('data');
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $this->travel(2)->days();
            app(DocumentSender::class)->sendDue();
        }
        $this->assertSame(['failed', 7], [ElectronicDocument::sole()->status, ElectronicDocument::sole()->attempts]);

        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        Http::fake([self::ENDPOINT => Http::response(['internal' => 'x'], 401)]);
        $this->as($this->admin)->postJson("/api/v1/electronic-documents/{$document['id']}/retry")->assertOk()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.message', 'El proveedor rechazó la conexión (código 401). Revisa la dirección y la clave.');
        $this->postJson("/api/v1/electronic-documents/{$document['id']}/result", ['status' => 'accepted', 'official_id' => 'MANUAL-1'])->assertOk()->assertJsonPath('data.official_id', 'MANUAL-1');
        $this->postJson("/api/v1/electronic-documents/{$document['id']}/result", ['status' => 'rejected', 'message' => 'x'])->assertUnprocessable();
    }

    public function test_ending_a_contract_credits_the_days_already_invoiced(): void
    {
        $this->as($this->admin)->configure(['delivery' => 'manual']);
        $this->issue()->assertCreated();
        $terminate = fn (string $day) => $this->postJson("/api/v1/contracts/{$this->lease->id}/terminate", ['last_day' => $day, 'reason' => 'Se marcha'])->assertOk();
        $this->postJson("/api/v1/contracts/{$this->lease->id}/terminate/preview", ['last_day' => '2026-03-15'])->assertOk()->assertJsonPath('data.pending_minor', 49354);
        $this->assertSame(1, ElectronicDocument::count());

        $terminate('2026-03-15');
        $this->assertSame([48387, 10161, 9194, 49354, 49354], $this->amounts());
        $this->assertSame(51613, ElectronicDocument::where('type', 'credit_note')->sole()->subtotal_minor);

        // Si luego se alarga, la diferencia es un cargo nuevo, que se puede facturar aparte.
        $terminate('2026-03-20');
        $this->assertSame(64516, (int) $this->invoice->fresh()->subtotal_minor);
        $terminate('2026-03-18');
        $this->assertSame(58065, (int) $this->invoice->fresh()->subtotal_minor);
        $this->issue()->assertCreated()->assertJsonPath('data.subtotal_minor', 9678);
        $terminate('2026-03-15');
        $this->assertSame(48387, (int) $this->invoice->fresh()->subtotal_minor);
    }

    public function test_automatic_issue_starts_when_enabled_and_uses_the_owner_as_issuer(): void
    {
        SystemSetting::create(['organization_id' => $this->organization->id, 'key' => 'invoicing', 'value' => ['issuer' => 'owner']]);
        $this->owner->update(['tax_id' => '87654321X', 'billing_address' => 'Plaza 2', 'invoice_series' => 'SUR']);
        $this->travelTo('2026-03-20 10:00:00');
        $this->as($this->admin)->configure(['delivery' => 'manual', 'auto_issue' => true])->assertJsonPath('data.enabled_on', '2026-03-20');
        $this->assertSame(0, app(RentalBillingProcessor::class)->process()['electronic_documents']);

        $this->travelTo('2026-04-01 10:00:00');
        $this->assertSame(1, app(RentalBillingProcessor::class)->process()['electronic_documents']);
        $document = ElectronicDocument::sole();
        $this->assertSame(['SUR-2026-00001', '87654321X'], [$document->code, $document->payload['issuer']['tax_id']]);
        $this->as($this->owner)->postJson("/api/v1/electronic-documents/{$document->id}/credit-note", ['mode' => 'full', 'reason' => 'Error'])->assertCreated()->assertJsonPath('data.code', 'NCSUR-2026-00001');
        $this->as($this->user('owner'))->postJson("/api/v1/electronic-documents/{$document->id}/credit-note", ['mode' => 'full', 'reason' => 'Error'])->assertNotFound();
    }

    private function taxes(array $components): void
    {
        $profile = TaxProfile::create(['organization_id' => $this->organization->id, 'name' => uniqid('perfil'), 'components' => $components]);
        $this->lease->update(['tax_profile_id' => $profile->id]);
    }

    private function configure(array $changes = []): TestResponse
    {
        return $this->putJson('/api/v1/electronic-invoicing', [
            'enabled' => true, 'format' => 'en16931', 'delivery' => 'api', 'endpoint' => self::ENDPOINT,
            'auto_issue' => false, 'credit_series' => 'nc', 'require_customer_id' => true, ...$changes,
        ]);
    }

    private function connect(array $changes = []): string
    {
        $this->as($this->admin)->configure($changes)->assertOk();

        return $this->postJson('/api/v1/electronic-invoicing/secret')->json('data.secret');
    }

    private function issue(): TestResponse
    {
        return $this->postJson("/api/v1/invoices/{$this->invoice->id}/electronic-document");
    }

    private function providerAnswers(string $secret, array $data, ?int $time = null): TestResponse
    {
        $body = json_encode($data);

        return $this->call('POST', "/api/v1/electronic-invoicing/callbacks/{$this->organization->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RENTORA_SIGNATURE' => DocumentSender::signature($body, $secret, $time ?? time()),
        ], $body);
    }

    private function amounts(): array
    {
        $invoice = $this->invoice->fresh();

        return array_map('intval', [$invoice->subtotal_minor, $invoice->tax_minor, $invoice->withheld_minor, $invoice->total_minor, $invoice->balance_minor]);
    }

    private function xml(string $id): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadXML(ElectronicDocument::findOrFail($id)->xml);
        $path = new DOMXPath($document);
        $path->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $path->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

        return $path;
    }

    private function value(DOMXPath $path, string $query): string
    {
        return (string) $path->evaluate("string({$query})");
    }
}
