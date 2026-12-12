<?php

namespace Database\Seeders;

use App\Models\CalendarEvent;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ContractPdfService;
use App\Services\LeaseInvoiceGenerator;
use App\Services\RentalBillingProcessor;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Datos ficticios para probar el sistema en local. Las fechas son relativas al día de ejecución.
 *
 * Uso: php artisan db:seed --class=DemoDataSeeder
 *
 * Los correos usan el dominio reservado .test y los teléfonos un prefijo sin asignar,
 * para que ningún recordatorio pueda llegar a una persona real.
 */
class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'Demo12345';

    private Organization $organization;

    private User $admin;

    private Carbon $today;

    public function run(
        LeaseInvoiceGenerator $invoices,
        RentalBillingProcessor $billing,
        ContractPdfService $contractPdf,
    ): void {
        if (app()->isProduction()) {
            $this->command?->error('DemoDataSeeder no se puede ejecutar en producción.');

            return;
        }

        $admin = User::query()->where('role', 'admin')->oldest()->first();
        if (! $admin) {
            $this->command?->error('No hay administrador. Ejecuta antes: php artisan db:seed');

            return;
        }
        $this->admin = $admin;
        $this->organization = $admin->organization;
        $this->today = today();

        if (Property::withTrashed()->where('organization_id', $this->organization->id)->where('code', 'DEMO-001')->exists()) {
            $this->command?->warn('Los datos de prueba ya existen; no se ha creado nada.');

            return;
        }

        $leases = DB::transaction(function () use ($invoices) {
            $owner = $this->user('Laura Méndez', 'propietaria@rentora.test', 'owner', '+34 555 010 001');
            $tenants = $this->tenants();
            $properties = $this->properties($owner);
            $suppliers = $this->suppliers();
            $leases = $this->leases($properties, $tenants);

            foreach ($leases as $lease) {
                if ($lease->status !== 'draft') {
                    $invoices->generateThrough($lease);
                }
            }
            $this->payments($leases);
            $this->expenses($properties, $suppliers);
            $this->tickets($properties, $tenants, $suppliers, $owner);
            $this->calendar($properties, $tenants);

            return $leases;
        });

        // Mismo proceso diario que ejecuta el programador: marca atrasos y encola recordatorios.
        $billing->process($this->today);
        $this->contractDocuments($leases, $contractPdf);

        $this->command?->info('Datos de prueba creados. Contraseña de todas las cuentas @rentora.test: '.self::PASSWORD);
    }

    private function user(string $name, string $email, string $role, string $phone, string $status = 'active'): User
    {
        return User::create([
            'organization_id' => $this->organization->id,
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'phone' => $phone,
            'status' => $status,
            'password' => self::PASSWORD,
        ]);
    }

    /** @return array<string, User> */
    private function tenants(): array
    {
        $rows = [
            'carlos' => ['Carlos Ruiz Ortega', 'active', 'DNI', '00000001R', 'email', 'Paga siempre por transferencia.'],
            'ana' => ['Ana Torres Vidal', 'active', 'DNI', '00000002W', 'whatsapp', 'Interesada en renovar el contrato.'],
            'cafe' => ['Café Central S.L.', 'active', 'TAX_ID', 'B00000000', 'email', 'Local comercial. Contacto: Marta Gil.'],
            'diego' => ['Diego Navarro Peña', 'active', 'NIE', 'X0000000T', 'phone', 'Acumula retrasos. Llamar por la tarde.'],
            'sofia' => ['Sofía Romero Cano', 'active', 'DNI', '00000003A', 'email', null],
            'javier' => ['Javier Molina Sanz', 'inactive', 'DNI', '00000004G', 'email', 'Antiguo inquilino. Dejó la vivienda en buen estado.'],
            'elena' => ['Elena Castro Prieto', 'active', 'PASSPORT', 'AAA000000', 'email', 'Pendiente de firmar contrato.'],
        ];

        $tenants = [];
        foreach ($rows as $key => [$name, $status, $type, $document, $channel, $notes]) {
            $number = count($tenants) + 11;
            $tenant = $this->user($name, "{$key}@rentora.test", 'tenant', "+34 555 010 0{$number}", $status);
            $tenant->tenantProfile()->create([
                'document_type' => $type,
                'document_number_encrypted' => Crypt::encryptString($document),
                'preferred_channel' => $channel,
                'emergency_contact' => ['name' => 'Contacto de prueba', 'phone' => "+34 555 020 0{$number}"],
                'notes' => $notes,
            ]);
            $tenants[$key] = $tenant;
        }

        return $tenants;
    }

    /** @return array<int, Property> */
    private function properties(User $owner): array
    {
        // nombre, tipo, estado, dirección, ciudad, provincia, CP, dormitorios, baños, m², compra €, valor €, características, dueño
        $rows = [
            1 => ['Apartamento Retiro', 'apartment', 'rented', 'Calle de Prueba 12, 3.º B', 'Madrid', 'Madrid', '28009', 2, 1, 78, 265000, 342000, ['Ascensor', 'Balcón', 'Aire acondicionado'], $this->admin],
            2 => ['Casa Los Pinos', 'house', 'rented', 'Avenida de Prueba 45', 'Pozuelo de Alarcón', 'Madrid', '28223', 4, 3, 210, 480000, 615000, ['Jardín', 'Piscina', 'Garaje'], $owner],
            3 => ['Local Ruzafa', 'commercial', 'rented', 'Calle de Prueba 8, bajo', 'Valencia', 'Valencia', '46006', null, 1, 120, 190000, 238000, ['Escaparate', 'Salida de humos'], $this->admin],
            4 => ['Piso Gràcia', 'apartment', 'rented', 'Carrer de Prova 33, 2.º 1.ª', 'Barcelona', 'Barcelona', '08012', 3, 2, 92, 310000, 398000, ['Terraza', 'Ascensor'], $this->admin],
            5 => ['Ático Triana', 'apartment', 'rented', 'Calle de Prueba 21, ático', 'Sevilla', 'Sevilla', '41010', 2, 2, 85, 215000, 279000, ['Terraza', 'Vistas al río'], $owner],
            6 => ['Casa Pedregalejo', 'house', 'available', 'Paseo de Prueba 7', 'Málaga', 'Málaga', '29017', 3, 2, 145, 355000, 452000, ['Patio', 'Cerca del mar'], $this->admin],
            7 => ['Piso Casco Viejo', 'apartment', 'maintenance', 'Calle de Prueba 5, 1.º D', 'Bilbao', 'Bizkaia', '48005', 2, 1, 70, 198000, 241000, ['Reforma en curso'], $owner],
            8 => ['Local Delicias', 'commercial', 'available', 'Avenida de Prueba 90, bajo', 'Zaragoza', 'Zaragoza', '50017', null, 1, 95, 120000, 149000, ['Almacén', 'Persiana eléctrica'], $this->admin],
        ];

        return collect($rows)->map(fn (array $row, int $number) => Property::create([
            'organization_id' => $this->organization->id,
            'owner_id' => $row[13]->id,
            'code' => sprintf('DEMO-%03d', $number),
            'name' => $row[0],
            'type' => $row[1],
            'status' => $row[2],
            'address_line' => $row[3],
            'city' => $row[4],
            'region' => $row[5],
            'postal_code' => $row[6],
            'country' => 'ES',
            'bedrooms' => $row[7],
            'bathrooms' => $row[8],
            'area_m2' => $row[9],
            'acquisition_cost_minor' => $row[10] * 100,
            'market_value_minor' => $row[11] * 100,
            'features' => $row[12],
        ]))->all();
    }

    /** @return array<string, Supplier> */
    private function suppliers(): array
    {
        $rows = [
            'fontaneria' => ['Fontanería Rápida', 'Fontanería', 'Luis Prieto', true],
            'electricidad' => ['Electro Soluciones', 'Electricidad', 'Nuria Sáez', true],
            'limpieza' => ['Limpiezas Brillo', 'Limpieza', 'Rosa Marín', true],
            'reformas' => ['Reformas Norte', 'Reformas', 'Iker Salas', true],
            'cerrajeria' => ['Cerrajería Antigua', 'Cerrajería', 'Pedro Lara', false],
        ];

        $suppliers = [];
        foreach ($rows as $key => [$name, $category, $contact, $active]) {
            $suppliers[$key] = Supplier::create([
                'organization_id' => $this->organization->id,
                'name' => $name,
                'category' => $category,
                'contact_name' => $contact,
                'email' => "{$key}@rentora.test",
                'phone' => '+34 555 030 00'.(count($suppliers) + 1),
                'active' => $active,
                'notes' => 'Proveedor de prueba.',
            ]);
        }

        return $suppliers;
    }

    /** @return array<string, Lease> */
    private function leases(array $properties, array $tenants): array
    {
        $month = $this->today->copy()->startOfMonth();
        $expiry = $this->today->copy()->addDays(30);
        $soon = $this->today->copy()->addDays(3)->day;

        // propiedad, inquilino, inicio, fin, renta €, día de cobro, recargo, valor recargo, impuesto %, estado
        $rows = [
            'retiro' => [1, 'carlos', $month->copy()->subMonths(9), $month->copy()->addMonths(15)->subDay(), 1150, 1, 'none', 0, 0, 'active'],
            'pinos' => [2, 'ana', $expiry->copy()->subYear()->addDay(), $expiry, 2400, 1, 'fixed', 50, 0, 'active'],
            'ruzafa' => [3, 'cafe', $month->copy()->subMonths(7), $month->copy()->addMonths(53)->subDay(), 1600, 1, 'percentage', 5, 21, 'active'],
            'gracia' => [4, 'diego', $month->copy()->subMonths(6), $month->copy()->addMonths(18)->subDay(), 1350, 1, 'percentage', 3, 0, 'active'],
            'triana' => [5, 'sofia', $month->copy()->subMonths(4), $month->copy()->addMonths(20)->subDay(), 980, $soon, 'none', 0, 0, 'active'],
            'pedregalejo' => [6, 'javier', $month->copy()->subMonths(14), $month->copy()->subMonths(2)->subDay(), 1500, 1, 'none', 0, 0, 'terminated'],
            'delicias' => [8, 'elena', $month->copy()->addMonth(), $month->copy()->addMonths(37)->subDay(), 890, 5, 'none', 0, 21, 'draft'],
        ];

        $leases = [];
        foreach ($rows as $key => [$property, $tenant, $start, $end, $rent, $day, $feeType, $fee, $tax, $status]) {
            $leases[$key] = Lease::create([
                'organization_id' => $this->organization->id,
                'property_id' => $properties[$property]->id,
                'tenant_id' => $tenants[$tenant]->id,
                'code' => sprintf('CTR-DEMO-%03d', count($leases) + 1),
                'start_date' => $start,
                'end_date' => $end,
                'monthly_rent_minor' => $rent * 100,
                'deposit_minor' => $rent * 200,
                'billing_day' => $day,
                'late_fee_type' => $feeType,
                'late_fee_value' => $fee,
                'tax_rate' => $tax,
                'currency' => $this->organization->currency,
                'terms' => ['notice_days' => 30, 'conditions' => 'Contrato ficticio creado para pruebas.'],
                'status' => $status,
                'signed_at' => $status === 'draft' ? null : $start->copy()->subDays(7),
            ]);
        }

        return $leases;
    }

    private function payments(array $leases): void
    {
        $methods = ['retiro' => 'bank_transfer', 'pinos' => 'direct_debit', 'ruzafa' => 'bank_transfer', 'gracia' => 'cash', 'triana' => 'card', 'pedregalejo' => 'bank_transfer'];

        foreach ($methods as $key => $method) {
            $due = Invoice::query()
                ->where('lease_id', $leases[$key]->id)
                ->whereDate('due_at', '<=', $this->today)
                ->orderBy('period')
                ->get();

            foreach ($due as $index => $invoice) {
                $fromLatest = $due->count() - 1 - $index;
                if ($key === 'gracia' && $fromLatest < 2) {
                    continue; // Moroso: dos rentas sin pagar.
                }
                // Pago parcial en la última renta del local.
                $amount = $key === 'ruzafa' && $fromLatest === 0 ? intdiv($invoice->total_minor, 2) : $invoice->total_minor;
                $paidAt = $invoice->due_at->copy()->addDays($index % 4)->setTime(10, 30);

                Payment::create([
                    'organization_id' => $this->organization->id,
                    'invoice_id' => $invoice->id,
                    'amount_minor' => $amount,
                    'currency' => $invoice->currency,
                    'paid_at' => $paidAt->isFuture() ? now() : $paidAt,
                    'method' => $method,
                    'status' => 'succeeded',
                    'notes' => $amount < $invoice->total_minor ? 'Pago parcial de prueba.' : null,
                ]);
                $balance = $invoice->total_minor - $amount;
                $invoice->update([
                    'balance_minor' => $balance,
                    'status' => $balance === 0 ? 'paid' : ($invoice->due_at->lt($this->today) ? 'overdue' : 'pending'),
                ]);
            }
        }
    }

    private function expenses(array $properties, array $suppliers): void
    {
        // propiedad, proveedor, categoría, concepto, importe €, IVA €, días atrás
        $rows = [
            [1, null, 'insurance', 'Seguro de hogar anual', 285, 0, 140],
            [2, 'limpieza', 'maintenance', 'Mantenimiento de piscina', 180, 31.24, 118],
            [4, null, 'taxes', 'Impuesto sobre bienes inmuebles', 540, 0, 95],
            [3, 'electricidad', 'repair', 'Sustitución del cuadro eléctrico', 620, 107.60, 80],
            [6, 'limpieza', 'maintenance', 'Limpieza tras la salida del inquilino', 210, 36.45, 58],
            [2, null, 'insurance', 'Seguro de vivienda unifamiliar', 460, 0, 47],
            [7, 'reformas', 'repair', 'Reforma de cocina: primer pago', 2400, 416.53, 33],
            [1, null, 'management', 'Cuota de comunidad', 95, 0, 25],
            [7, 'reformas', 'repair', 'Reforma de cocina: segundo pago', 1800, 312.40, 9],
            [8, null, 'utilities', 'Suministro eléctrico del local vacío', 48, 8.33, 4],
        ];

        foreach ($rows as [$property, $supplier, $category, $description, $amount, $tax, $daysAgo]) {
            Expense::create([
                'organization_id' => $this->organization->id,
                'property_id' => $properties[$property]->id,
                'supplier_id' => $supplier ? $suppliers[$supplier]->id : null,
                'vendor' => $supplier ? $suppliers[$supplier]->name : null,
                'category' => $category,
                'description' => $description,
                'amount_minor' => $amount * 100,
                'tax_minor' => (int) round($tax * 100),
                'currency' => $this->organization->currency,
                'incurred_at' => $this->today->copy()->subDays($daysAgo),
            ]);
        }
    }

    private function tickets(array $properties, array $tenants, array $suppliers, User $owner): void
    {
        // propiedad, inquilino, proveedor, tipo, asunto, descripción, prioridad, estado, presupuesto €, coste €, días atrás, mensajes
        $rows = [
            [5, 'sofia', null, 'maintenance', 'Fuga de agua en el baño', 'Sale agua por debajo del lavabo y está llegando al pasillo.', 'urgent', 'open', null, null, 1, [['tenant', 'He cerrado la llave de paso, pero sigue goteando.', false]]],
            [1, 'carlos', 'electricidad', 'maintenance', 'El aire acondicionado no enfría', 'El equipo enciende, pero solo expulsa aire a temperatura ambiente.', 'high', 'in_progress', 220, null, 6, [['manager', 'Hemos avisado al técnico. Irá esta semana.', false], ['tenant', 'Perfecto, estoy en casa por las tardes.', false], ['manager', 'Revisar si el equipo sigue en garantía.', true]]],
            [4, 'diego', null, 'complaint', 'Ruidos del piso superior', 'Hay ruidos constantes a partir de medianoche.', 'medium', 'open', null, null, 3, []],
            [3, 'cafe', null, 'suggestion', 'Instalar un toldo en la fachada', 'Nos gustaría colocar un toldo a nuestro cargo.', 'low', 'resolved', null, null, 28, [['manager', 'Autorizado. Envíanos el diseño antes de instalarlo.', false]]],
            [2, 'ana', 'fontaneria', 'maintenance', 'La caldera pierde presión', 'Hay que rellenar el circuito cada dos días.', 'high', 'closed', 180, 165, 40, [['manager', 'Se cambió la válvula de seguridad.', false], ['tenant', 'Ya funciona bien, gracias.', false]]],
        ];

        foreach ($rows as $index => [$property, $tenant, $supplier, $type, $subject, $description, $priority, $status, $budget, $cost, $daysAgo, $messages]) {
            $createdAt = now()->subDays($daysAgo);
            $finishedAt = $createdAt->copy()->addDays(4);
            $manager = $properties[$property]->owner_id === $owner->id ? $owner : $this->admin;
            $provider = $supplier ? $suppliers[$supplier] : null;

            $ticket = Ticket::create([
                'organization_id' => $this->organization->id,
                'property_id' => $properties[$property]->id,
                'tenant_id' => $tenants[$tenant]->id,
                'assigned_to' => $status === 'open' ? null : $manager->id,
                'supplier_id' => $provider?->id,
                'provider_name' => $provider?->name,
                'provider_phone' => $provider?->phone,
                'provider_email' => $provider?->email,
                'code' => sprintf('TCK-DEMO-%03d', $index + 1),
                'type' => $type,
                'subject' => $subject,
                'description' => $description,
                'priority' => $priority,
                'status' => $status,
                'budget_minor' => $budget === null ? null : $budget * 100,
                'actual_cost_minor' => $cost === null ? null : $cost * 100,
                'resolution_notes' => $status === 'closed' ? 'Reparación completada y comprobada con la inquilina.' : null,
                'first_response_at' => $status === 'open' ? null : $createdAt->copy()->addHours(3),
                'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? $finishedAt : null,
                'closed_at' => $status === 'closed' ? $finishedAt : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            foreach ($messages as $position => [$author, $body, $internal]) {
                $ticket->messages()->create([
                    'author_id' => $author === 'tenant' ? $tenants[$tenant]->id : $manager->id,
                    'body' => $body,
                    'internal' => $internal,
                    'created_at' => $createdAt->copy()->addHours(3 * ($position + 1)),
                ]);
            }

            if ($status === 'closed') {
                Expense::create([
                    'organization_id' => $this->organization->id,
                    'property_id' => $ticket->property_id,
                    'ticket_id' => $ticket->id,
                    'supplier_id' => $provider?->id,
                    'vendor' => $provider?->name,
                    'category' => 'maintenance',
                    'description' => "{$ticket->code} · {$ticket->subject}",
                    'amount_minor' => $ticket->actual_cost_minor,
                    'tax_minor' => 2864,
                    'currency' => $this->organization->currency,
                    'incurred_at' => $finishedAt,
                ]);
            }
        }
    }

    private function calendar(array $properties, array $tenants): void
    {
        // título, tipo, estado, propiedad, inquilino (visible para él), días desde hoy, hora
        $rows = [
            ['Visita de interesados', 'visit', 'scheduled', 6, null, 2, 17],
            ['Revisión del aire acondicionado', 'maintenance', 'scheduled', 1, 'carlos', 3, 18],
            ['Inspección previa a la renovación', 'inspection', 'scheduled', 2, 'ana', 8, 11],
            ['Llamar para reclamar las rentas pendientes', 'reminder', 'scheduled', 4, null, 1, 16],
            ['Entrega de llaves tras la salida', 'other', 'completed', 6, null, -10, 12],
        ];

        foreach ($rows as [$title, $type, $status, $property, $tenant, $days, $hour]) {
            $startsAt = Carbon::now($this->organization->timezone)->startOfDay()->addDays($days)->setTime($hour, 0)->utc();
            CalendarEvent::create([
                'organization_id' => $this->organization->id,
                'property_id' => $properties[$property]->id,
                'tenant_id' => $tenant ? $tenants[$tenant]->id : null,
                'created_by' => $this->admin->id,
                'title' => $title,
                'type' => $type,
                'status' => $status,
                'visibility' => $tenant ? 'tenant' : 'managers',
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addHour(),
                'all_day' => false,
            ]);
        }
    }

    private function contractDocuments(array $leases, ContractPdfService $contractPdf): void
    {
        $settings = SystemSetting::query()
            ->where('organization_id', $this->organization->id)
            ->get()
            ->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value])
            ->all();

        foreach ($leases as $lease) {
            if ($lease->status !== 'active') {
                continue;
            }
            $content = $contractPdf->render($lease, $this->organization, $settings)->output();
            $document = new Document([
                'organization_id' => $this->organization->id,
                'property_id' => $lease->property_id,
                'lease_id' => $lease->id,
                'tenant_id' => $lease->tenant_id,
                'type' => 'contract',
                'name' => 'contrato-'.Str::slug($lease->code).'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($content),
                'checksum_sha256' => hash('sha256', $content),
                'uploaded_by' => $this->admin->id,
                'scan_status' => 'unscanned',
            ]);
            $document->id = (string) Str::uuid();
            $document->storage_key = "organizations/{$this->organization->id}/documents/{$document->id}/".Str::uuid().'.pdf';
            Storage::disk('local')->put($document->storage_key, $content);
            $document->save();
        }
    }
}
