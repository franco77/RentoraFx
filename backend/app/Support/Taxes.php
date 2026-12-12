<?php

namespace App\Support;

use App\Models\Lease;
use App\Models\SystemSetting;

/**
 * Impuestos de un concepto. No conoce las reglas de ningún país: aplica los
 * componentes que configura cada organización. Los «added» se suman al importe y
 * los «withheld» son retenciones que el inquilino descuenta del pago.
 */
class Taxes
{
    /** @return list<array{name: string, rate: float, kind: string}> */
    public static function forLease(Lease $lease): array
    {
        return $lease->taxProfile
            ? $lease->taxProfile->components
            : self::fromRate((float) $lease->tax_rate, self::defaultName($lease->organization_id));
    }

    public static function fromRate(float $rate, string $name): array
    {
        return $rate > 0 ? [['name' => $name, 'rate' => $rate, 'kind' => 'added']] : [];
    }

    public static function defaultName(string $organizationId): string
    {
        $tax = SystemSetting::query()->where('organization_id', $organizationId)->where('key', 'tax')->first()?->value;

        return (string) (data_get($tax, 'name') ?: 'Impuesto');
    }

    /** Campos de una línea de recibo. Cada impuesto se redondea por separado, como se declara. */
    public static function line(int $base, array $components, string $currency): array
    {
        $taxes = array_map(fn (array $tax) => [
            'name' => $tax['name'],
            'rate' => (float) $tax['rate'],
            'kind' => $tax['kind'],
            'amount_minor' => Money::round($base * (float) $tax['rate'] / 100, $currency),
        ], array_values($components));

        return [
            'unit_amount_minor' => $base,
            'taxes' => $taxes,
            'tax_rate' => collect($taxes)->where('kind', 'added')->sum('rate'),
            'total_minor' => $base + self::sum($taxes, 'added') - self::sum($taxes, 'withheld'),
        ];
    }

    public static function sum(array $taxes, string $kind): int
    {
        return (int) collect($taxes)->where('kind', $kind)->sum('amount_minor');
    }

    public static function describe(array $components): string
    {
        return collect($components)->map(fn (array $tax) => $tax['name'].' '.self::rate($tax['rate']).' %'.($tax['kind'] === 'withheld' ? ' (retención)' : ''))
            ->join(', ', ' y ') ?: 'sin impuestos';
    }

    public static function rate(float|string $rate): string
    {
        return str_replace('.', ',', (string) (float) $rate);
    }
}
