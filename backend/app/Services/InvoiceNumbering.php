<?php

namespace App\Services;

use App\Models\ElectronicDocument;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\SystemSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Numeración correlativa por serie. El contador se bloquea dentro de la
 * transacción que crea el recibo: si algo falla, el número no se pierde.
 */
class InvoiceNumbering
{
    public const DEFAULT_SERIES = 'REC';

    /** Con $creditSeries numera una nota de crédito, que lleva su propia serie. */
    public function next(Lease $lease, CarbonInterface $issuedAt, ?string $creditSeries = null): string
    {
        $settings = $this->settings($lease->organization_id);
        $ownSeries = $settings['issuer'] === 'owner' ? $lease->property->owner?->invoice_series : null;
        $series = $creditSeries === null ? ($ownSeries ?: $settings['series']) : $creditSeries.$ownSeries;
        $year = $settings['yearly'] ? $issuedAt->year : 0;
        $counter = $this->counter($lease->organization_id, $series, $year);
        DB::table('invoice_sequences')->insertOrIgnore([...$counter, 'last_number' => 0]);
        $number = (int) DB::table('invoice_sequences')->where($counter)->lockForUpdate()->value('last_number');

        // Salta números ya usados, por si se cambió la serie o el reinicio anual.
        do {
            $code = $this->code($series, $year, ++$number, $settings['digits']);
        } while (Invoice::query()->where('organization_id', $lease->organization_id)->where('code', $code)->exists()
            || ElectronicDocument::query()->where('organization_id', $lease->organization_id)->where('code', $code)->exists());
        DB::table('invoice_sequences')->where($counter)->update(['last_number' => $number]);

        return $code;
    }

    /** @return array{series: string, digits: int, yearly: bool, issuer: string} */
    public function settings(string $organizationId): array
    {
        $saved = SystemSetting::query()->where('organization_id', $organizationId)->where('key', 'invoicing')->first()?->value ?? [];

        return [
            'series' => ($saved['series'] ?? null) ?: self::DEFAULT_SERIES,
            'digits' => (int) ($saved['digits'] ?? 5),
            'yearly' => (bool) ($saved['yearly'] ?? true),
            'issuer' => $saved['issuer'] ?? 'organization',
        ];
    }

    public function nextNumber(string $organizationId, CarbonInterface $today): int
    {
        return 1 + (int) DB::table('invoice_sequences')->where($this->currentCounter($organizationId, $today))->value('last_number');
    }

    /** Permite continuar la numeración de otro sistema. Nunca retrocede. */
    public function continueFrom(string $organizationId, CarbonInterface $today, int $next): bool
    {
        $counter = $this->currentCounter($organizationId, $today);
        DB::table('invoice_sequences')->insertOrIgnore([...$counter, 'last_number' => 0]);
        $last = (int) DB::table('invoice_sequences')->where($counter)->lockForUpdate()->value('last_number');
        if ($next <= $last) {
            return false;
        }
        DB::table('invoice_sequences')->where($counter)->update(['last_number' => $next - 1]);

        return true;
    }

    private function currentCounter(string $organizationId, CarbonInterface $today): array
    {
        $settings = $this->settings($organizationId);

        return $this->counter($organizationId, $settings['series'], $settings['yearly'] ? $today->year : 0);
    }

    private function counter(string $organizationId, string $series, int $year): array
    {
        return ['organization_id' => $organizationId, 'series' => $series, 'year' => $year];
    }

    private function code(string $series, int $year, int $number, int $digits): string
    {
        return implode('-', array_filter([$series, $year ?: null, str_pad((string) $number, $digits, '0', STR_PAD_LEFT)]));
    }
}
