<?php

namespace App\Services\Import;

use App\Models\Lease;
use App\Models\Property;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\DepositService;
use App\Services\LeaseInvoiceGenerator;
use App\Support\RentalRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Alta de propiedades, inquilinos y contratos desde Excel. Solo crea: lo que ya
 * existe se deja igual, así que repetir el archivo no duplica ni modifica nada.
 * Con un solo error no se guarda ninguna fila.
 */
class PortfolioImporter
{
    private User $user;

    private Carbon $today;

    private array $report;

    private int $startedLeases;

    /** Propiedades por código e inquilinos por correo, existentes o del propio archivo. */
    private array $known;

    public function __construct(
        private readonly PortfolioWorkbook $workbook,
        private readonly LeaseInvoiceGenerator $invoices,
        private readonly DepositService $deposits,
    ) {}

    public function run(string $path, User $user, bool $commit): array
    {
        $this->user = $user;
        $this->today = Carbon::parse($user->organization->localToday()->toDateString());
        $file = $this->workbook->read($path, $user->role === 'admin');

        return DB::transaction(function () use ($file, $commit) {
            $this->known = ['properties' => [], 'tenants' => []];
            $this->startedLeases = 0;
            $this->report = ['committed' => false, 'can_import' => false, 'sheets' => [], 'errors' => $file['errors'], 'warnings' => $file['warnings']];
            $new = [
                'properties' => $this->check('properties', $file['rows']['properties'], $this->property(...)),
                'tenants' => $this->check('tenants', $file['rows']['tenants'], $this->tenant(...)),
                'leases' => $this->check('leases', $file['rows']['leases'], $this->lease(...)),
            ];
            if ($this->startedLeases > 0) {
                $month = $this->today->translatedFormat('F \d\e Y');
                $this->report['warnings'][] = $this->startedLeases === 1
                    ? "Un contrato ya empezado se cobrará desde {$month}. Los meses anteriores no generan recibos."
                    : "{$this->startedLeases} contratos ya empezados se cobrarán desde {$month}. Los meses anteriores no generan recibos.";
            }
            $order = array_column($this->report['sheets'], 'label');
            usort($this->report['errors'], fn (array $a, array $b) => [array_search($a['sheet'], $order, true), $a['row'] ?? 0] <=> [array_search($b['sheet'], $order, true), $b['row'] ?? 0]);
            $this->report['can_import'] = $this->report['errors'] === [] && array_sum(array_map('count', $new)) > 0;

            if ($commit && $this->report['can_import']) {
                $this->save($new);
                $this->report['committed'] = true;
            }

            return $this->report;
        });
    }

    /** Valida una hoja y devuelve solo las filas nuevas. */
    private function check(string $key, array $rows, callable $prepare): array
    {
        $label = PortfolioSheets::all(true)[$key]['label'];
        $failedRows = [];
        foreach ($this->report['errors'] as $error) {
            if ($error['sheet'] === $label && $error['row'] !== null) {
                $failedRows[$error['row']] = true;
            }
        }

        $new = [];
        $seen = [];
        $existing = 0;
        foreach ($rows as ['row' => $number, 'data' => $data]) {
            $identifier = mb_strtolower((string) ($data[$key === 'tenants' ? 'email' : 'code'] ?? ''));
            $failed = $data['_failed'];
            unset($data['_failed']);

            if ($identifier !== '' && isset($seen[$identifier])) {
                [$prepared, $errors] = [null, ["Está repetido: ya aparece en la fila {$seen[$identifier]}."]];
            } else {
                $seen[$identifier] = $number;
                [$prepared, $errors] = $prepare($data, $failed);
            }
            foreach ($errors as $message) {
                $this->report['errors'][] = ['sheet' => $label, 'row' => $number, 'message' => $message];
                $failedRows[$number] = true;
            }
            if (isset($failedRows[$number])) {
                continue;
            }
            $prepared === null ? $existing++ : $new[] = $prepared;
        }
        $this->report['sheets'][] = ['key' => $key, 'label' => $label, 'new' => count($new), 'existing' => $existing, 'failed' => count($failedRows)];

        return $new;
    }

    /** @return array{0: ?array, 1: list<string>} Datos para crear (null si ya existe) y errores. */
    private function property(array $row, array $failed): array
    {
        $code = Str::upper((string) ($row['code'] ?? ''));
        $record = $code === '' ? null : Property::withTrashed()->where('organization_id', $this->user->organization_id)->whereRaw('UPPER(code) = ?', [$code])->first();
        if ($record) {
            if ($this->user->role === 'owner' && $record->owner_id !== $this->user->id) {
                return [null, ["El código {$code} ya está en uso."]];
            }
            if ($record->trashed()) {
                return [null, ["El código {$code} pertenece a una propiedad archivada. Usa otro."]];
            }
            $this->known['properties'][$code] = ['id' => $record->id, 'status' => $record->status];

            return [null, []];
        }

        $owner = $this->user;
        $errors = [];
        if (! empty($row['owner_email']) && $row['owner_email'] !== mb_strtolower($this->user->email)) {
            $owner = User::query()->where('organization_id', $this->user->organization_id)->whereIn('role', ['admin', 'owner'])
                ->where('status', 'active')->whereRaw('LOWER(email) = ?', [$row['owner_email']])->first();
            if (! $owner) {
                $errors[] = "No hay ningún propietario con el correo {$row['owner_email']}. Invítalo antes desde Configuración.";
            }
        }
        $country = Str::upper((string) ($row['country'] ?? '')) ?: $this->user->organization->country;
        $postal = $row['postal_code'] ?? null;
        $data = [
            ...$row,
            'code' => $code,
            'status' => $row['status'] ?? 'available',
            'country' => $country,
            // Excel quita el cero inicial de los códigos postales españoles.
            'postal_code' => $country === 'ES' && preg_match('/^\d{4}$/', (string) $postal) ? "0{$postal}" : $postal,
            'features' => $row['features'] ?? [],
            'management_fee_percent' => $row['management_fee_percent'] ?? 0,
            'owner_id' => $owner?->id,
        ];
        unset($data['owner_email']);
        if ($code !== '') {
            // También con errores, para no repetirlos en cada contrato que la usa.
            $this->known['properties'][$code] = ['id' => null, 'status' => $data['status']];
        }

        return [$data, [...$errors, ...$this->validate('properties', $data, RentalRules::property(), $failed)]];
    }

    /** @return array{0: ?array, 1: list<string>} */
    private function tenant(array $row, array $failed): array
    {
        $email = (string) ($row['email'] ?? '');
        $record = $email === '' ? null : User::withTrashed()->where('organization_id', $this->user->organization_id)->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($record) {
            if (! User::query()->tenantsVisibleTo($this->user)->whereKey($record->id)->exists()) {
                return [null, ["El correo {$email} ya está en uso por otra cuenta."]];
            }
            $this->known['tenants'][$email] = ['id' => $record->id, 'status' => $record->status];

            return [null, []];
        }

        $emergency = array_filter(['name' => $row['emergency_name'] ?? null, 'phone' => $row['emergency_phone'] ?? null]);
        $data = [
            ...$row,
            'status' => 'active',
            'preferred_channel' => $row['preferred_channel'] ?? 'email',
            'emergency_contact' => $emergency ?: null,
        ];
        unset($data['emergency_name'], $data['emergency_phone']);
        if ($email !== '') {
            $this->known['tenants'][$email] = ['id' => null, 'status' => 'active'];
        }

        return [$data, $this->validate('tenants', $data, RentalRules::tenant(), $failed)];
    }

    /** @return array{0: ?array, 1: list<string>} */
    private function lease(array $row, array $failed): array
    {
        $code = Str::upper((string) ($row['code'] ?? ''));
        $record = $code === '' ? null : Lease::query()->where('organization_id', $this->user->organization_id)->whereRaw('UPPER(code) = ?', [$code])->first();
        if ($record) {
            $foreign = $this->user->role === 'owner' && $record->property()->withTrashed()->value('owner_id') !== $this->user->id;

            return [null, $foreign ? ["El código {$code} ya está en uso."] : []];
        }

        $data = [
            ...$row,
            'code' => $code,
            'property_code' => Str::upper((string) ($row['property_code'] ?? '')),
            'status' => $row['status'] ?? 'active',
            'billing_day' => $row['billing_day'] ?? 1,
            'deposit_minor' => $row['deposit_minor'] ?? 0,
            'deposit_received' => $row['deposit_received'] ?? false,
            'tax_rate' => $row['tax_rate'] ?? 0,
            'late_fee_type' => $row['late_fee_type'] ?? 'none',
            'late_fee_value' => $row['late_fee_value'] ?? 0,
        ];
        $errors = $this->validate('leases', $data, [...RentalRules::lease(), 'property_code' => ['required'], 'tenant_email' => ['required']], $failed);

        $active = $data['status'] === 'active';
        if ($data['property_code'] !== '' && $problem = $this->propertyProblem($data['property_code'], $active)) {
            $errors[] = $problem;
        }
        if (! empty($data['tenant_email']) && $problem = $this->tenantProblem($data['tenant_email'])) {
            $errors[] = $problem;
        }
        if (! empty($data['tax_profile'])) {
            $profile = TaxProfile::query()->where('organization_id', $this->user->organization_id)->where('is_active', true)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($data['tax_profile'])])->first();
            $data['tax_profile_id'] = $profile?->id;
            if (! $profile) {
                $errors[] = "No existe el perfil de impuestos {$data['tax_profile']}. Créalo en Configuración, Fiscalidad.";
            }
        }
        if ($data['deposit_received'] && $data['deposit_minor'] < 1 && ! in_array('deposit_minor', $failed, true)) {
            $errors[] = 'Depósito cobrado: indica también el importe del depósito.';
        }
        if ($errors !== [] || $failed !== []) {
            return [$data, $errors];
        }
        if ($active && $data['end_date'] < $this->today->toDateString()) {
            return [$data, ['El contrato ya ha vencido. Importa solo los vigentes o márcalo como Borrador.']];
        }

        $month = $this->today->copy()->startOfMonth();
        $firstMonth = Carbon::parse($data['start_date'])->startOfMonth();
        if (! empty($data['billing_starts_on'])) {
            $from = Carbon::parse($data['billing_starts_on'])->startOfMonth();
            $data['billing_starts_on'] = $from->toDateString();
            $past = (int) $from->max($firstMonth)->diffInMonths($month);
            if ($active && $past > 0) {
                $this->report['warnings'][] = "El contrato {$code} creará {$past} ".($past === 1 ? 'recibo de un mes anterior' : 'recibos de meses anteriores').'. Si ya están cobrados, cambia «Cobrar desde».';
            }
        } elseif ($firstMonth->lt($month)) {
            $data['billing_starts_on'] = $month->toDateString();
            $this->startedLeases++;
        } else {
            $data['billing_starts_on'] = null;
        }

        return [$data, []];
    }

    private function propertyProblem(string $code, bool $active): ?string
    {
        if (! isset($this->known['properties'][$code])) {
            $record = Property::query()->where('organization_id', $this->user->organization_id)
                ->when($this->user->role === 'owner', fn ($query) => $query->where('owner_id', $this->user->id))
                ->whereRaw('UPPER(code) = ?', [$code])->first();
            if (! $record) {
                return "No existe la propiedad {$code}. Añádela a la hoja Propiedades.";
            }
            $this->known['properties'][$code] = ['id' => $record->id, 'status' => $record->status];
        }
        if (! $active) {
            return null;
        }

        $property = &$this->known['properties'][$code];
        if ($property['status'] === 'maintenance') {
            return "La propiedad {$code} está en mantenimiento y no se puede alquilar.";
        }
        $leased = $property['leased'] ?? ($property['id'] !== null && Lease::query()->where('property_id', $property['id'])->where('status', 'active')->exists());
        $property['leased'] = true;

        return $leased ? "La propiedad {$code} ya tiene un contrato activo." : null;
    }

    private function tenantProblem(string $email): ?string
    {
        if (! isset($this->known['tenants'][$email])) {
            $record = User::query()->tenantsVisibleTo($this->user)->whereRaw('LOWER(email) = ?', [$email])->first();
            if (! $record) {
                return "No existe el inquilino {$email}. Añádelo a la hoja Inquilinos.";
            }
            $this->known['tenants'][$email] = ['id' => $record->id, 'status' => $record->status];
        }

        return $this->known['tenants'][$email]['status'] === 'active' ? null : "El inquilino {$email} está archivado.";
    }

    /** @return list<string> */
    private function validate(string $sheet, array $data, array $rules, array $failed): array
    {
        $titles = array_column(PortfolioSheets::all(true)[$sheet]['columns'], 'title', 'key');

        // Una celda ilegible ya tiene su propio mensaje.
        return Validator::make($data, array_diff_key($rules, array_flip($failed)), [], $titles)->errors()->all();
    }

    private function save(array $new): void
    {
        $organizationId = $this->user->organization_id;
        foreach ($new['properties'] as $data) {
            $this->known['properties'][$data['code']]['id'] = Property::create([...$data, 'organization_id' => $organizationId])->id;
        }

        // Nadie conoce esta contraseña: cada persona crea la suya con «Olvidé mi contraseña».
        $password = Hash::make(Str::random(64));
        foreach ($new['tenants'] as $data) {
            $tenant = User::create([
                ...collect($data)->only(['name', 'email', 'phone', 'legal_name', 'billing_address', 'status'])->all(),
                'organization_id' => $organizationId,
                'role' => 'tenant',
                'created_by' => $this->user->id,
                'password' => $password,
            ]);
            $tenant->tenantProfile()->create([
                ...collect($data)->only(['document_type', 'preferred_channel', 'emergency_contact', 'notes'])->all(),
                'document_number_encrypted' => empty($data['document_number']) ? null : Crypt::encryptString($data['document_number']),
            ]);
            $this->known['tenants'][$data['email']]['id'] = $tenant->id;
        }

        foreach ($new['leases'] as $data) {
            $property = Property::query()->lockForUpdate()->findOrFail($this->known['properties'][$data['property_code']]['id']);
            $active = $data['status'] === 'active';
            // Se vuelve a mirar con la propiedad bloqueada, por si alguien la alquiló entretanto.
            abort_if($active && $property->leases()->where('status', 'active')->exists(), 409, "La propiedad {$property->code} acaba de alquilarse. Revisa el archivo otra vez.");
            $lease = Lease::create([
                ...collect($data)->except(['property_code', 'tenant_email', 'deposit_received', 'tax_profile'])->all(),
                'organization_id' => $organizationId,
                'property_id' => $property->id,
                'tenant_id' => $this->known['tenants'][$data['tenant_email']]['id'],
                'currency' => $this->user->organization->currency,
            ]);
            if ($active) {
                $property->update(['status' => 'rented']);
                $this->invoices->generateThrough($lease);
            }
            if ($data['deposit_received']) {
                $this->deposits->record($lease, $this->user, [
                    'type' => 'received',
                    'amount_minor' => $data['deposit_minor'],
                    'occurred_at' => min($data['start_date'], $this->today->toDateString()),
                    'notes' => 'Importado desde Excel',
                ]);
            }
        }
    }
}
