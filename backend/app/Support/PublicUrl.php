<?php

namespace App\Support;

/**
 * Comprueba que una dirección escrita por un administrador sale a internet. Sin
 * esto, el servidor podría usarse para llamar a servicios de su red interna.
 */
class PublicUrl
{
    /** @return array<string, mixed>|null Opciones de conexión fijadas a la IP comprobada, o null si no es válida. */
    public static function connection(string $url): ?array
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['host'] ?? '') === '' || isset($parts['user'])) {
            return null;
        }
        $options = ['allow_redirects' => false];
        if (config('services.electronic_invoicing.allow_private_hosts')) {
            return in_array($parts['scheme'] ?? '', ['http', 'https'], true) ? $options : null;
        }
        if (($parts['scheme'] ?? '') !== 'https') {
            return null;
        }
        $host = trim($parts['host'], '[]');
        $literal = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $addresses = $literal ? [$host] : self::resolve($host);
        if ($addresses === [] || array_filter($addresses, fn (string $ip) => ! self::isPublic($ip)) !== []) {
            return null;
        }
        if (! $literal) {
            // Se conecta a la IP revisada: una segunda consulta de DNS podría dar otra.
            $ip = str_contains($addresses[0], ':') ? "[{$addresses[0]}]" : $addresses[0];
            $options['curl'] = [CURLOPT_RESOLVE => ["{$host}:".($parts['port'] ?? 443).":{$ip}"]];
        }

        return $options;
    }

    private static function resolve(string $host): array
    {
        $records = gethostbynamel($host) ?: [];

        return $records ?: array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
    }

    private static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (str_contains($ip, ':')) {
            // Solo unicast global; deja fuera las IPv4 incrustadas en IPv6.
            $packed = inet_pton($ip);

            return (ord($packed[0]) & 0xE0) === 0x20 && ! str_starts_with($packed, "\x20\x02") && ! str_starts_with($packed, "\x20\x01\x00\x00");
        }

        // 100.64.0.0/10: red compartida de los operadores y de algunas nubes.
        return (ip2long($ip) & 0xFFC00000) !== ip2long('100.64.0.0');
    }
}
