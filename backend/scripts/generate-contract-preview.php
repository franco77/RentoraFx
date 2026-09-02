<?php

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Services\ContractPdfService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$organization = new Organization([
    'name' => 'Rentora Patrimonial',
    'country' => 'ES',
    'currency' => 'EUR',
    'locale' => 'es-ES',
    'timezone' => 'Europe/Madrid',
    'phone' => '+34 910 000 000',
    'address' => 'Calle Gran Vía 10, 28013 Madrid',
]);
$owner = new User([
    'name' => 'María Rodríguez',
    'email' => 'propietaria@rentora.test',
    'phone' => '+34 600 100 200',
    'role' => 'owner',
]);
$tenant = new User([
    'name' => 'Carlos Mendoza',
    'email' => 'inquilino@rentora.test',
    'phone' => '+34 600 300 400',
    'role' => 'tenant',
]);
$property = new Property([
    'code' => 'MAD-025',
    'name' => 'Apartamento Gran Vía',
    'address_line' => 'Calle Gran Vía 25, 3º B',
    'city' => 'Madrid',
    'region' => 'Madrid',
    'postal_code' => '28013',
    'country' => 'ES',
]);
$property->setRelation('owner', $owner);

$lease = new Lease([
    'code' => 'CTR-2026-025',
    'start_date' => '2026-09-01',
    'end_date' => '2027-08-31',
    'monthly_rent_minor' => 125000,
    'deposit_minor' => 125000,
    'billing_day' => 5,
    'late_fee_type' => 'fixed',
    'late_fee_value' => 45,
    'tax_rate' => 0,
    'currency' => 'EUR',
    'terms' => [
        'notice_days' => 30,
        'conditions' => "No se permite fumar en el interior de la vivienda.\nSe autoriza una mascota doméstica previa comunicación al propietario.",
    ],
    'status' => 'active',
]);
$lease->setRelation('property', $property);
$lease->setRelation('tenant', $tenant);

$pdf = $app->make(ContractPdfService::class)->render($lease, $organization, [
    'appearance' => ['accent' => '#3874ff'],
    'tax' => ['name' => 'IVA'],
    'documents' => [
        'contract_format' => 'professional',
        'footer_text' => 'Rentora Patrimonial · Gestión de alquileres',
    ],
]);

$outputDirectory = dirname(__DIR__, 2).'/output/pdf';
File::ensureDirectoryExists($outputDirectory);
$outputPath = $outputDirectory.'/contrato-muestra-rentora.pdf';
File::put($outputPath, $pdf->output());

echo $outputPath.PHP_EOL;
