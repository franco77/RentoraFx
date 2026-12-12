<?php

namespace Tests\Feature;

use App\Models\ContractTemplate;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PaymentCheckoutSession;
use App\Models\SystemSetting;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\LeaseInvoiceGenerator;
use App\Services\PaymentGatewayService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class FiscalConfigurationTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-15 10:00:00');
        $this->rental();
        $this->admin = $this->user('admin');
    }

    public function test_added_taxes_and_withholdings_are_billed_and_kept_on_issued_documents(): void
    {
        $profile = $this->as($this->admin)->postJson('/api/v1/tax-profiles', [
            'name' => 'Local', 'legal_note' => 'Operación sujeta según la norma local.', 'is_default' => true,
            'components' => [['name' => 'IVA', 'rate' => 21, 'kind' => 'added'], ['name' => 'Municipal', 'rate' => 1.5, 'kind' => 'added'], ['name' => 'IRPF', 'rate' => 19, 'kind' => 'withheld']],
        ])->assertCreated()->json('data');
        $this->lease->update(['tax_profile_id' => $profile['id']]);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-01-31');

        $january = Invoice::sole();
        $this->assertSame([100000, 22500, 19000, 103500, 103500], [$january->subtotal_minor, $january->tax_minor, $january->withheld_minor, $january->total_minor, $january->balance_minor]);

        // Cambiar el porcentaje solo afecta a lo que se emita después.
        $this->putJson("/api/v1/tax-profiles/{$profile['id']}", ['name' => 'Local', 'components' => [['name' => 'IVA', 'rate' => 10, 'kind' => 'added']]])->assertOk()->assertJsonPath('data.is_default', true);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-02-28');
        $this->assertSame([103500, 110000], Invoice::orderBy('period')->pluck('total_minor')->map(fn ($total) => (int) $total)->all());

        $html = $this->html('pdf.receipt', "/api/v1/invoices/{$january->id}/receipt.pdf");
        foreach (['IVA (21 %)', '210,00 EUR', 'Municipal (1,5 %)', 'IRPF (19 %), retención', '-190,00 EUR', '1.035,00 EUR', 'Operación sujeta según la norma local.'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // Cargos con perfil, y liquidación final con los impuestos originales del recibo.
        $charge = $this->postJson("/api/v1/invoices/{$january->id}/charges", ['type' => 'utilities', 'description' => 'Agua', 'amount_minor' => 1000, 'tax_profile_id' => $profile['id']])
            ->assertCreated()->assertJsonPath('data.total_minor', 104600)->assertJsonPath('data.tax_minor', 22600)->json('data.lines');
        $line = collect($charge)->firstWhere('type', 'utilities')['id'];
        $this->deleteJson("/api/v1/invoices/{$january->id}/charges/{$line}")->assertOk()->assertJsonPath('data.total_minor', 103500)->assertJsonPath('data.withheld_minor', 19000);
        $this->postJson("/api/v1/contracts/{$this->lease->id}/terminate", ['last_day' => '2026-01-31', 'reason' => 'Fin'])->assertOk();
        $this->assertSame(103500, (int) $january->fresh()->total_minor);
        $this->assertSame(['cancelled', 0, 0], [Invoice::whereDate('period', '2026-02-01')->value('status'), (int) Invoice::whereDate('period', '2026-02-01')->value('total_minor'), (int) Invoice::whereDate('period', '2026-02-01')->value('tax_minor')]);
    }

    public function test_profiles_are_private_to_the_organization_and_managed_by_admins(): void
    {
        $valid = ['name' => 'Exento', 'components' => []];
        $this->as($this->owner)->postJson('/api/v1/tax-profiles', $valid)->assertForbidden();
        $this->as($this->tenant)->getJson('/api/v1/tax-profiles')->assertForbidden();
        $this->as($this->admin);
        $id = $this->postJson('/api/v1/tax-profiles', $valid)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/tax-profiles', $valid)->assertUnprocessable();
        $this->postJson('/api/v1/tax-profiles', ['name' => 'X', 'components' => [['name' => 'A', 'rate' => 60, 'kind' => 'withheld'], ['name' => 'B', 'rate' => 60, 'kind' => 'withheld']]])->assertUnprocessable()->assertJsonValidationErrors('components');

        // Cambiar de perfil con recibos emitidos es válido; cambiar el porcentaje suelto, no.
        $this->invoice();
        $this->putJson("/api/v1/contracts/{$this->lease->id}", $this->contract(['tax_rate' => 21]))->assertUnprocessable();
        $this->putJson("/api/v1/contracts/{$this->lease->id}", $this->contract(['tax_profile_id' => $id]))->assertOk()->assertJsonPath('data.tax_profile_id', $id);

        $this->deleteJson("/api/v1/tax-profiles/{$id}")->assertNoContent();
        $this->assertFalse(TaxProfile::find($id)->is_active);
        $this->assertSame($id, $this->lease->fresh()->tax_profile_id);

        $first = $this->organization;
        $this->rental();
        $foreign = TaxProfile::create(['organization_id' => $this->organization->id, 'name' => 'Ajeno', 'components' => []]);
        $this->organization = $first;
        $this->as($this->admin)->putJson("/api/v1/tax-profiles/{$foreign->id}", $valid)->assertNotFound();
    }

    public function test_numbers_are_consecutive_per_series_and_year(): void
    {
        $settings = fn (array $invoicing) => ['organization' => ['name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'timezone' => 'Europe/Madrid'], 'settings' => ['invoicing' => $invoicing]];
        $this->as($this->admin)->getJson('/api/v1/settings')->assertJsonPath('data.settings.invoicing.next_number', 1);
        $this->putJson('/api/v1/settings', $settings(['series' => 'FAC', 'digits' => 4, 'yearly' => true, 'issuer' => 'owner', 'next_number' => 120]))
            ->assertOk()->assertJsonPath('data.settings.invoicing.next_number', 120);
        $this->putJson('/api/v1/settings', $settings(['series' => 'FAC', 'digits' => 4, 'next_number' => 5]))->assertUnprocessable();

        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease, '2026-02-28');
        $this->assertSame(['FAC-2026-0120', 'FAC-2026-0121'], Invoice::orderBy('period')->pluck('code')->all());

        // Cada propietario puede tener su serie cuando emite en su nombre.
        $this->putJson("/api/v1/landlords/{$this->owner->id}", ['legal_name' => 'Inmuebles del Sur S.A.', 'tax_id' => 'RFC-123', 'billing_address' => 'Av. Central 5', 'invoice_series' => 'sur'])
            ->assertOk()->assertJsonPath('data.invoice_series', 'SUR');
        $this->assertStringNotContainsString('RFC-123', DB::table('users')->where('id', $this->owner->id)->value('tax_id'));
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-03-31');
        $this->assertSame('SUR-2026-0001', Invoice::whereDate('period', '2026-03-01')->value('code'));

        $other = $this->user('owner');
        $this->putJson("/api/v1/landlords/{$other->id}", ['invoice_series' => 'SUR'])->assertUnprocessable();
        $this->putJson("/api/v1/landlords/{$this->tenant->id}", ['tax_id' => 'X'])->assertNotFound();
        $this->as($this->owner)->getJson('/api/v1/landlords')->assertForbidden();

        $this->assertSame([], array_filter(array_keys($this->getJson('/api/v1/auth/me')->json('data')), fn ($key) => $key === 'tax_id'));
    }

    public function test_documents_show_who_issues_and_who_receives_them(): void
    {
        $this->organization->update(['legal_name' => 'Gestora S.L.', 'tax_id' => 'B-111']);
        SystemSetting::create(['organization_id' => $this->organization->id, 'key' => 'tax', 'value' => ['id_label' => 'NIT']]);
        SystemSetting::create(['organization_id' => $this->organization->id, 'key' => 'invoicing', 'value' => ['title' => 'Factura de arrendamiento', 'legal_text' => 'Resolución 123']]);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-01-31');
        $invoice = Invoice::sole();
        $this->assertStringNotContainsString('B-111', DB::table('invoices')->value('parties'));
        $this->assertArrayNotHasKey('parties', $this->as($this->tenant)->getJson('/api/v1/contracts')->json('data.0.invoices.0'));

        // El documento del inquilino faltaba al emitir y se completa; el emisor no cambia.
        $this->as($this->admin)->putJson("/api/v1/tenants/{$this->tenant->id}", [
            'name' => $this->tenant->name, 'email' => $this->tenant->email, 'status' => 'active', 'preferred_channel' => 'email',
            'document_type' => 'Cédula', 'document_number' => 'CC-999', 'legal_name' => null, 'billing_address' => 'Calle Cliente 8',
        ])->assertOk()->assertJsonPath('data.billing_address', 'Calle Cliente 8');
        $this->organization->update(['legal_name' => 'Otra Gestora', 'tax_id' => 'B-222']);
        SystemSetting::where('key', 'invoicing')->sole()->update(['value' => ['title' => 'Título nuevo', 'legal_text' => 'Texto nuevo']]);

        $html = $this->html('pdf.receipt', "/api/v1/invoices/{$invoice->id}/receipt.pdf");
        foreach (['Factura de arrendamiento', 'Gestora S.L.', 'NIT: B-111', 'NIT: CC-999', 'Calle Cliente 8', 'Resolución 123'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('B-222', $html);
    }

    public function test_contract_text_is_editable_and_frozen_when_the_contract_is_activated(): void
    {
        $template = fn (string $body, array $extra = []) => ['name' => 'Vivienda', 'title' => 'Contrato de locación', 'clauses' => [['title' => 'Renta', 'body' => $body]], ...$extra];
        $this->as($this->owner)->postJson('/api/v1/contract-templates', $template('x'))->assertForbidden();
        $this->as($this->admin)->postJson('/api/v1/contract-templates', $template('Paga {{rentas}}'))->assertUnprocessable()
            ->assertJsonPath('errors.clauses.0', 'Estas variables no existen: {{rentas}}.');
        $id = $this->postJson('/api/v1/contract-templates', $template('Paga {{renta}} en {{ pais }}. <b>{{id_inquilino}}</b>', ['is_default' => true]))->assertCreated()->json('data.id');
        $this->getJson('/api/v1/contract-templates')->assertOk()->assertJsonCount(1, 'data')->assertJsonCount(8, 'meta.starter.clauses');

        // Los contratos activos antes de crear la plantilla conservan su texto.
        $this->lease->forceFill(['contract_snapshot' => null])->saveQuietly();
        $this->assertStringContainsString('Objeto y destino', $this->html('pdf.contract', "/api/v1/contracts/{$this->lease->id}/pdf"));

        $property = $this->property($this->owner, 'MAD-009');
        $property->update(['country' => 'PE', 'status' => 'available']);
        $draft = $this->postJson('/api/v1/contracts', $this->contract(['code' => 'N-1', 'property_id' => $property->id, 'status' => 'draft']))->assertCreated()->json('data.id');
        $html = $this->html('pdf.contract', "/api/v1/contracts/{$draft}/pdf");
        $this->assertStringContainsString('Contrato de locación', $html);
        $this->assertStringContainsString('Paga 1.000,00 EUR en Perú. &lt;b&gt;____________&lt;/b&gt;', $html);

        $this->putJson("/api/v1/contracts/{$draft}", $this->contract(['code' => 'N-1', 'property_id' => $property->id, 'contract_template_id' => $id]))->assertOk();
        $this->putJson("/api/v1/contract-templates/{$id}", $template('Texto nuevo'))->assertOk();
        $this->assertStringNotContainsString('Texto nuevo', $this->html('pdf.contract', "/api/v1/contracts/{$draft}/pdf"));
        $this->deleteJson("/api/v1/contract-templates/{$id}")->assertNoContent();
        $this->assertStringContainsString('Contrato de locación', $this->html('pdf.contract', "/api/v1/contracts/{$draft}/pdf"));
        $this->assertSame(0, ContractTemplate::count());
    }

    public function test_tax_report_groups_issued_documents(): void
    {
        $profile = TaxProfile::create(['organization_id' => $this->organization->id, 'name' => 'Mixto', 'components' => [['name' => 'IVA', 'rate' => 16, 'kind' => 'added'], ['name' => 'ISR', 'rate' => 10, 'kind' => 'withheld']]]);
        $this->lease->update(['tax_profile_id' => $profile->id]);
        $this->tenant->update(['legal_name' => '=HYPERLINK("x")']);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-02-28');
        $this->invoice(['period' => '2026-04-01', 'issued_at' => '2026-02-10', 'status' => 'cancelled']);
        Expense::create(['organization_id' => $this->organization->id, 'property_id' => $this->property->id, 'category' => 'repair', 'description' => 'Obra', 'amount_minor' => 12100, 'tax_minor' => 2100, 'currency' => 'EUR', 'incurred_at' => '2026-02-03', 'deductible' => true]);

        $query = '?from=2026-01-01&to=2026-03-31';
        $this->as($this->owner)->getJson("/api/v1/reports/taxes{$query}")->assertOk()
            ->assertJsonPath('data.totals', [['currency' => 'EUR', 'documents' => 2, 'base_minor' => 200000, 'added_minor' => 32000, 'withheld_minor' => 20000, 'deductible_minor' => 2100]])
            ->assertJsonPath('data.taxes.0.name', 'IVA')->assertJsonPath('data.taxes.0.amount_minor', 32000)
            ->assertJsonPath('data.taxes.1.kind', 'withheld')->assertJsonPath('data.taxes.1.base_minor', 200000);
        $csv = $this->get("/api/v1/reports/taxes.csv{$query}")->assertOk()->streamedContent();
        $this->assertStringContainsString('1000,00;160,00;-100,00;0,00;1060,00;EUR', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('REC-2026-00002', $csv);

        $this->as($this->user('owner'))->getJson("/api/v1/reports/taxes{$query}")->assertOk()->assertJsonPath('data.totals', []);
        $this->as($this->tenant)->getJson("/api/v1/reports/taxes{$query}")->assertForbidden();
    }

    public function test_currencies_without_decimals_are_rounded_and_charged_correctly(): void
    {
        $this->lease->update(['currency' => 'CLP', 'monthly_rent_minor' => 45000100, 'tax_rate' => 19, 'start_date' => '2026-01-10']);
        app(LeaseInvoiceGenerator::class)->generateThrough($this->lease->fresh(), '2026-01-31');
        $invoice = Invoice::sole();
        $this->assertSame([0, 0], [$invoice->subtotal_minor % 100, $invoice->tax_minor % 100]);
        $this->assertSame('450.001 CLP', Money::format(45000100, 'CLP'));
        $this->assertSame('1,234.50 MXN', Money::format(123450, 'MXN'));

        $checkout = new PaymentCheckoutSession(['currency' => 'CLP', 'amount_minor' => 45000100]);
        $this->assertSame(450001, PaymentGatewayService::stripeAmount($checkout));
        $this->assertSame(123450, PaymentGatewayService::stripeAmount(new PaymentCheckoutSession(['currency' => 'COP', 'amount_minor' => 123450])));

        $this->as($this->admin)->putJson('/api/v1/settings', ['organization' => ['name' => 'R', 'country' => 'KW', 'currency' => 'KWD', 'timezone' => 'Asia/Kuwait']])->assertUnprocessable()->assertJsonValidationErrors('organization.currency');
        $this->putJson('/api/v1/settings', ['organization' => ['name' => 'R', 'country' => 'CL', 'currency' => 'CLP', 'timezone' => 'America/Santiago']])->assertOk();
    }

    private function contract(array $extra = []): array
    {
        return [
            'code' => 'CTR-001', 'property_id' => $this->property->id, 'tenant_id' => $this->tenant->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
            'monthly_rent_minor' => 100000, 'deposit_minor' => 200000, 'billing_day' => 5, 'late_fee_type' => 'none', 'currency' => 'EUR', 'status' => 'active', ...$extra,
        ];
    }

    /** Texto del documento que se convierte en PDF. */
    private function html(string $view, string $url): string
    {
        $data = [];
        View::creator($view, function ($rendered) use (&$data) {
            $data = $rendered->getData();
        });
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');

        return view()->file(resource_path('views/'.str_replace('.', '/', $view).'.blade.php'), $data)->render();
    }
}
