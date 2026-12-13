<?php

namespace Tests\Feature;

use App\Models\LeaseGuarantor;
use App\Services\ContractPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LeaseGuarantorTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    private const ANA = ['name' => 'Ana Fiadora', 'document_number' => '12345678Z', 'email' => 'ana@example.test', 'phone' => '600000000', 'address' => 'Calle Sol 2'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rental();
    }

    public function test_guarantors_are_saved_and_kept_when_omitted(): void
    {
        $this->as($this->owner);
        $this->save(['guarantors' => [self::ANA, ['name' => 'Luis Fiador']]])->assertOk()
            ->assertJsonPath('data.guarantors.0', self::ANA)->assertJsonPath('data.guarantors.1.name', 'Luis Fiador');
        $this->save([])->assertOk()->assertJsonCount(2, 'data.guarantors');
        $this->save(['guarantors' => [['name' => 'Luis Fiador']]])->assertOk()->assertJsonCount(1, 'data.guarantors');
        $this->save(['guarantors' => []])->assertOk()->assertJsonCount(0, 'data.guarantors');
        $this->save(['guarantors' => array_fill(0, 5, self::ANA)])->assertUnprocessable();
        $this->save(['guarantors' => [['name' => '']]])->assertUnprocessable();
    }

    public function test_personal_data_is_protected(): void
    {
        $this->as($this->owner)->save(['guarantors' => [self::ANA]])->assertOk();

        $this->assertStringNotContainsString('12345678Z', DB::table('lease_guarantors')->value('document_number'));
        $audit = DB::table('audit_logs')->where('entity_id', $this->lease->id)->get()->toJson();
        $this->assertStringContainsString('Ana Fiadora', $audit);
        foreach (['12345678Z', 'ana@example.test', '600000000'] as $private) {
            $this->assertStringNotContainsString($private, $audit);
        }
        $this->as($this->tenant)->getJson("/api/v1/contracts/{$this->lease->id}")->assertOk()->assertJsonPath('data.guarantors', [['name' => 'Ana Fiadora']]);
    }

    public function test_guarantors_reach_the_renewal_and_the_contract_pdf(): void
    {
        $pages = fn (string $format) => app(ContractPdfService::class)
            ->render($this->lease->fresh(), $this->organization, ['documents' => ['contract_format' => $format]])
            ->getDomPDF()->getCanvas()->get_page_count();

        $this->as($this->owner)->save(['guarantors' => [self::ANA]])->assertOk();
        $this->assertLessThanOrEqual(2, $pages('compact'));

        $renewal = $this->postJson("/api/v1/contracts/{$this->lease->id}/renewal-draft")->assertCreated()->json('data.id');
        $this->assertSame('12345678Z', LeaseGuarantor::query()->where('lease_id', $renewal)->sole()->document_number);
    }

    private function save(array $data): TestResponse
    {
        return $this->putJson("/api/v1/contracts/{$this->lease->id}", [
            'property_id' => $this->property->id, 'tenant_id' => $this->tenant->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
            'code' => 'CTR-001', 'status' => 'active', 'late_fee_type' => 'none', 'monthly_rent_minor' => 100000, 'deposit_minor' => 200000, 'billing_day' => 5, 'currency' => 'EUR', ...$data,
        ]);
    }
}
