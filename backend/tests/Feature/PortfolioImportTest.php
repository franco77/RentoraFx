<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Property;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\DepositService;
use App\Services\Import\PortfolioSheets;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class PortfolioImportTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 10:00:00');
        $this->rental();
        $this->admin = $this->user('admin');
    }

    public function test_the_template_lists_every_column_and_can_be_read_back(): void
    {
        $response = $this->as($this->admin)->get('/api/v1/imports/portfolio/template')->assertOk()->assertDownload('plantilla-rentora.xlsx');
        $path = $response->baseResponse->getFile()->getPathname();

        $reader = new Reader;
        $reader->open($path);
        $headers = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $headers[$sheet->getName()] = $row->toArray();
                break;
            }
        }
        $reader->close();
        $this->assertSame(['Instrucciones', 'Propiedades', 'Inquilinos', 'Contratos'], array_keys($headers));
        foreach (PortfolioSheets::all(true) as $sheet) {
            $this->assertCount(count($sheet['columns']), $headers[$sheet['label']]);
        }

        // Vacía no tiene errores, pero tampoco nada que importar.
        $this->send(new UploadedFile($path, 'plantilla.xlsx', null, null, true), true)->assertOk()
            ->assertJsonPath('data.can_import', false)->assertJsonPath('data.errors', [])->assertJsonPath('data.warnings', []);
        $this->as($this->tenant)->get('/api/v1/imports/portfolio/template')->assertForbidden();
    }

    public function test_contracts_can_use_a_tax_profile_by_name(): void
    {
        $profile = TaxProfile::create(['organization_id' => $this->admin->organization_id, 'name' => 'Local comercial', 'components' => [['name' => 'IVA', 'rate' => 21, 'kind' => 'added']]]);
        $file = fn (string $name) => $this->workbook([
            'Propiedades' => [
                ['Código', 'Nombre', 'Tipo', 'Dirección', 'Ciudad', 'Correo del propietario'],
                ['loc-1', 'Local', 'Local comercial', 'Gran Vía 2', 'Barcelona', $this->owner->email],
            ],
            'Inquilinos' => [
                ['Nombre', 'Correo', 'Razón social', 'Domicilio fiscal', 'Tipo de documento'],
                ['Lucía Pérez', 'lucia@ejemplo.com', 'Pérez SL', 'Calle Mayor 3', 'Cédula'],
            ],
            'Contratos' => [
                ['Código', 'Código de la propiedad', 'Correo del inquilino', 'Inicio', 'Fin', 'Renta mensual', 'Perfil de impuestos'],
                ['ctr-9', 'loc-1', 'lucia@ejemplo.com', '2026-06-01', '2027-05-31', 950, $name],
            ],
        ]);

        $this->as($this->admin);
        $this->send($file('Inventado'), false)->assertJsonPath('data.can_import', false);
        $this->send($file('LOCAL comercial'), true)->assertCreated();
        $this->assertSame($profile->id, Lease::where('code', 'CTR-9')->value('tax_profile_id'));
        $this->assertDatabaseHas('users', ['email' => 'lucia@ejemplo.com', 'legal_name' => 'Pérez SL']);
    }

    public function test_a_portfolio_is_reviewed_first_and_then_created(): void
    {
        $file = $this->workbook([
            'Propiedades' => [
                ['Código', 'Nombre', 'TIPO *', 'Dirección', 'ciudad', 'Código postal', 'Superficie (m²)', 'Valor de mercado', 'Características', 'Correo del propietario', 'Mi columna'],
                ['bcn-1', 'Ático', 'piso', 'Gran Vía 1', 'Barcelona', 8001, '75,5', '210.000,50', 'Ascensor, terraza', mb_strtoupper($this->owner->email), 'x'],
                [],
                [102, 'Local', 'Local comercial', 'Gran Vía 2', 'Barcelona', null, 40, 99000, null, null, null],
            ],
            'Inquilinos' => [
                ['Nombre', 'Correo', 'Teléfono', 'Número de documento', 'Canal preferido', 'Contacto de emergencia'],
                ['Lucía Pérez', 'Lucia@Ejemplo.com', 600000000, '12345678X', 'whatsapp', 'Ana'],
            ],
            'Contratos' => [
                ['Código', 'Código de la propiedad', 'Correo del inquilino', 'Inicio', 'Fin', 'Renta mensual', 'Depósito', 'Depósito cobrado', 'Día de cobro', 'Impuesto (%)'],
                ['ctr-9', 'BCN-1', 'lucia@ejemplo.com', new DateTimeImmutable('2023-03-10'), '28/02/2027', 950.5, 1900, 'si', 5, 21],
            ],
        ]);

        $this->as($this->admin);
        $this->send($file)->assertOk()
            ->assertJsonPath('data.can_import', true)->assertJsonPath('data.committed', false)->assertJsonPath('data.errors', [])
            ->assertJsonPath('data.sheets.0.new', 2)->assertJsonPath('data.sheets.1.new', 1)->assertJsonPath('data.sheets.2.new', 1)
            ->assertJsonPath('data.warnings', [
                'Propiedades: la columna «Mi columna» no se reconoce y se ignora.',
                'Un contrato ya empezado se cobrará desde junio de 2026. Los meses anteriores no generan recibos.',
            ]);
        $this->assertSame(1, Property::count());

        $this->send($file, true)->assertCreated()->assertJsonPath('data.committed', true);
        $property = Property::where('code', 'BCN-1')->firstOrFail();
        $this->assertSame(['08001', '75.50', 21000050, 'rented', $this->owner->id, ['Ascensor', 'terraza'], 'ES'], [
            $property->postal_code, $property->area_m2, (int) $property->market_value_minor, $property->status, $property->owner_id, $property->features, $property->country,
        ]);
        $this->assertSame($this->admin->id, Property::where('code', '102')->value('owner_id'));

        $tenant = User::where('email', 'lucia@ejemplo.com')->firstOrFail();
        $this->assertSame(['600000000', 'tenant', $this->admin->id, 'whatsapp'], [$tenant->phone, $tenant->role, $tenant->created_by, $tenant->tenantProfile->preferred_channel]);
        $this->assertStringNotContainsString('12345678X', $tenant->tenantProfile->getRawOriginal('document_number_encrypted'));

        $lease = Lease::where('code', 'CTR-9')->firstOrFail();
        $this->assertSame(['2023-03-10', 95050, '2026-06-01'], [$lease->start_date->toDateString(), (int) $lease->monthly_rent_minor, $lease->billing_starts_on->toDateString()]);
        // Tres años de contrato, pero solo se cobra el mes en curso y completo.
        $this->assertSame([['2026-06-01', 95050, 19961]], $lease->invoices()->get()->map(fn (Invoice $invoice) => [$invoice->period->toDateString(), (int) $invoice->subtotal_minor, (int) $invoice->tax_minor])->all());
        $this->assertSame(190000, app(DepositService::class)->summary($lease)['held_minor']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'portfolio.imported', 'actor_id' => $this->admin->id]);

        // Repetir el archivo no crea ni cambia nada.
        $property->update(['name' => 'Nombre corregido']);
        $this->send($file, true)->assertOk()->assertJsonPath('data.can_import', false)->assertJsonPath('data.sheets.0.existing', 2)->assertJsonPath('data.sheets.2.existing', 1);
        $this->assertSame('Nombre corregido', $property->fresh()->name);
        $this->assertSame(2, Lease::count());
    }

    public function test_one_error_prevents_saving_anything_and_points_to_the_row(): void
    {
        $file = $this->workbook([
            'Propiedades' => [
                ['Código', 'Nombre', 'Tipo', 'Dirección', 'Ciudad', 'Valor de mercado', 'Comisión de gestión (%)', 'Correo del propietario'],
                ['A-1', 'Correcta', 'Casa', 'Calle 1', 'Madrid', null, null, null],
                ['A-2', null, 'Castillo', 'Calle 2', 'Madrid', '1.150', 0.08, 'nadie@ejemplo.com'],
                ['a-1', 'Repetida', 'Casa', 'Calle 3', 'Madrid', null, null, null],
            ],
            'Inquilinos' => [
                ['Nombre', 'Correo'],
                ['Sin correo', 'no-es-correo'],
                ['Cuenta ajena', $this->owner->email],
            ],
            'Contratos' => [
                ['Código', 'Código de la propiedad', 'Correo del inquilino', 'Inicio', 'Fin', 'Renta mensual'],
                ['C-1', 'NO-EXISTE', 'nadie@ejemplo.com', '31/02/2026', '31/12/2026', 900],
                ['C-2', 'MAD-001', $this->tenant->email, '01/01/2026', '31/12/2026', 900],
                ['C-3', 'A-1', $this->tenant->email, '01/01/2024', '31/12/2025', 900],
                ['C-4', 'A-2', $this->tenant->email, '01/01/2026', '31/12/2025', 0],
            ],
        ]);
        $report = $this->as($this->admin)->send($file, true)->assertOk()->assertJsonPath('data.committed', false)->json('data');

        $errors = collect($report['errors'])->map(fn (array $error) => "{$error['sheet']} {$error['row']}: {$error['message']}")->all();
        $this->assertSame([
            'Propiedades 3: Tipo: «Castillo» no se admite. Usa: Apartamento, Casa, Local comercial.',
            'Propiedades 3: Valor de mercado: «1.150» es ambiguo. Escribe la cantidad sin separador de miles.',
            'Propiedades 3: Comisión de gestión (%): escribe solo el número, sin formato de porcentaje. Por ejemplo, 21.',
            'Propiedades 3: No hay ningún propietario con el correo nadie@ejemplo.com. Invítalo antes desde Configuración.',
            'Propiedades 3: El campo Nombre es obligatorio.',
            'Propiedades 4: Está repetido: ya aparece en la fila 2.',
            'Inquilinos 2: Escribe un correo electrónico válido.',
            "Inquilinos 3: El correo {$this->owner->email} ya está en uso por otra cuenta.",
            'Contratos 2: Inicio: «31/02/2026» no es una fecha válida. Escribe día/mes/año, con el año completo.',
            'Contratos 2: No existe la propiedad NO-EXISTE. Añádela a la hoja Propiedades.',
            'Contratos 2: No existe el inquilino nadie@ejemplo.com. Añádelo a la hoja Inquilinos.',
            'Contratos 3: La propiedad MAD-001 ya tiene un contrato activo.',
            'Contratos 4: El contrato ya ha vencido. Importa solo los vigentes o márcalo como Borrador.',
        ], array_slice($errors, 0, 13));
        $this->assertStringContainsString('Contratos 5: El campo Fin debe ser posterior a', $errors[13]);
        $this->assertSame([1, 1, 1], [Property::count(), Lease::count(), User::where('role', 'tenant')->count()]);
    }

    public function test_owners_only_import_into_their_own_portfolio(): void
    {
        $other = $this->user('owner');
        $headers = ['Código', 'Nombre', 'Tipo', 'Dirección', 'Ciudad', 'Correo del propietario'];
        $this->as($other);

        $this->send($this->workbook(['Propiedades' => [$headers, ['MAD-001', 'Ajena', 'Casa', 'Calle 1', 'Madrid', null]]]), true)
            ->assertJsonPath('data.errors.0.message', 'El código MAD-001 ya está en uso.');
        $this->send($this->workbook(['Propiedades' => [$headers, ['O-1', 'Propia', 'Casa', 'Calle 1', 'Madrid', $this->owner->email]]]), true)->assertCreated();
        $this->assertSame($other->id, Property::where('code', 'O-1')->value('owner_id'));

        $lease = ['Código', 'Código de la propiedad', 'Correo del inquilino', 'Inicio', 'Fin', 'Renta mensual'];
        $this->send($this->workbook(['Contratos' => [$lease, ['X-1', 'MAD-001', $this->tenant->email, '01/07/2026', '30/06/2027', 900]]]))
            ->assertJsonPath('data.errors.0.message', 'No existe la propiedad MAD-001. Añádela a la hoja Propiedades.')
            ->assertJsonPath('data.errors.1.message', "No existe el inquilino {$this->tenant->email}. Añádelo a la hoja Inquilinos.");

        $this->as($this->tenant)->send($this->workbook(['Propiedades' => [$headers]]))->assertForbidden();
    }

    public function test_unusable_files_are_explained(): void
    {
        $this->as($this->admin);
        $this->send(UploadedFile::fake()->createWithContent('datos.xlsx', 'esto no es Excel'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->send(UploadedFile::fake()->create('datos.csv', 1))->assertUnprocessable();
        $this->send($this->workbook(['Hoja1' => [['a']]]))->assertUnprocessable()->assertJsonPath('message', 'El archivo no tiene las hojas Propiedades, Inquilinos o Contratos. Usa la plantilla.');
        $this->send($this->workbook(['Inquilinos' => [['Nombre'], ['Ana']]]))->assertOk()
            ->assertJsonPath('data.errors.0.message', 'Faltan columnas obligatorias: Correo.');
        $rows = array_map(fn (int $index) => ["P{$index}", "p{$index}@ejemplo.com"], range(1, 501));
        $this->send($this->workbook(['Inquilinos' => [['Nombre', 'Correo'], ...$rows]]))->assertOk()
            ->assertJsonPath('data.can_import', false)->assertJsonPath('data.errors.0.row', null);
    }

    public function test_billing_can_start_later_in_manual_contracts_too(): void
    {
        $property = $this->property($this->owner, 'MAD-002');
        $payload = [
            'code' => 'CTR-50', 'property_id' => $property->id, 'tenant_id' => $this->tenant->id, 'start_date' => '2024-01-10', 'end_date' => '2026-12-31',
            'monthly_rent_minor' => 90000, 'billing_day' => 1, 'late_fee_type' => 'none', 'status' => 'active', 'currency' => 'EUR', 'billing_starts_on' => '2026-05-01',
        ];
        $id = $this->as($this->owner)->postJson('/api/v1/contracts', $payload)->assertCreated()->json('data.id');
        $this->assertSame(['2026-05-01', '2026-06-01'], Invoice::where('lease_id', $id)->orderBy('period')->get()->map(fn (Invoice $invoice) => $invoice->period->toDateString())->all());

        $this->putJson("/api/v1/contracts/{$id}", [...$payload, 'billing_starts_on' => '2024-01-01'])->assertUnprocessable();
        // Una integración que no conoce el campo puede seguir editando el resto.
        unset($payload['billing_starts_on']);
        $this->putJson("/api/v1/contracts/{$id}", [...$payload, 'terms' => ['notice_days' => 15]])->assertOk();
        $this->assertSame('2026-05-01', Lease::find($id)->billing_starts_on->toDateString());
        $this->assertSame(2, DB::table('invoices')->where('lease_id', $id)->count());
    }

    private function send(UploadedFile $file, bool $confirm = false): TestResponse
    {
        return $this->post('/api/v1/imports/portfolio', ['file' => $file, ...($confirm ? ['confirm' => '1'] : [])], ['Accept' => 'application/json']);
    }

    private function workbook(array $sheets): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'libro');
        $this->beforeApplicationDestroyed(fn () => @unlink($path));
        $writer = new Writer;
        $writer->openToFile($path);
        foreach (array_keys($sheets) as $index => $name) {
            ($index ? $writer->addNewSheetAndMakeItCurrent() : $writer->getCurrentSheet())->setName($name);
            foreach ($sheets[$name] as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
        $writer->close();

        return new UploadedFile($path, 'cartera.xlsx', null, null, true);
    }
}
