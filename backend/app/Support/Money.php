<?php

namespace App\Support;

/**
 * Los importes se guardan siempre multiplicados por 100, también en monedas sin
 * decimales. Aquí se redondean a lo que la moneda permite y se escriben.
 */
class Money
{
    private const WITHOUT_DECIMALS = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /** Usan milésimas: guardar dos decimales perdería dinero, así que no se admiten. */
    public const UNSUPPORTED = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    /** Escriben 1,234.56. El resto, 1.234,56. */
    private const DECIMAL_POINT = ['AUD', 'CAD', 'CNY', 'DOP', 'GBP', 'GTQ', 'HKD', 'HNL', 'ILS', 'INR', 'JPY', 'KRW', 'MXN', 'MYR', 'NIO', 'NZD', 'PAB', 'PEN', 'PHP', 'SGD', 'SVC', 'THB', 'TWD', 'USD'];

    public static function decimals(string $currency): int
    {
        return in_array(strtoupper($currency), self::WITHOUT_DECIMALS, true) ? 0 : 2;
    }

    public static function round(float $minor, string $currency): int
    {
        return (int) (self::decimals($currency) === 0 ? round($minor / 100) * 100 : round($minor));
    }

    public static function format(int $minor, string $currency): string
    {
        $currency = strtoupper($currency);

        return self::number($minor / 100, $currency, $minor % 100 === 0 ? self::decimals($currency) : 2).' '.$currency;
    }

    public static function number(float $value, string $currency, int $decimals = 2): string
    {
        return in_array(strtoupper($currency), self::DECIMAL_POINT, true)
            ? number_format($value, $decimals, '.', ',')
            : number_format($value, $decimals, ',', '.');
    }
}
