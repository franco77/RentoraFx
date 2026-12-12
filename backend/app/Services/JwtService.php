<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

class JwtService
{
    public function issue(User $user): array
    {
        $now = time();
        $common = [
            'iss' => config('jwt.issuer'),
            'sub' => $user->id,
            'org' => $user->organization_id,
            'role' => $user->role,
            'ver' => (int) $user->token_version,
            'iat' => $now,
            'nbf' => $now,
        ];

        $accessTtl = config('jwt.access_ttl');

        return [
            'access_token' => $this->encode($common + ['type' => 'access', 'jti' => (string) Str::uuid(), 'exp' => $now + $accessTtl]),
            'refresh_token' => $this->encode($common + ['type' => 'refresh', 'jti' => (string) Str::uuid(), 'exp' => $now + config('jwt.refresh_ttl')]),
            'token_type' => 'Bearer',
            'expires_in' => $accessTtl,
        ];
    }

    /** Pase de corta duración entre la contraseña y el segundo paso. No sirve como sesión. */
    public function issueChallenge(User $user): array
    {
        $now = time();
        $ttl = 300;

        return [
            'challenge_token' => $this->encode([
                'iss' => config('jwt.issuer'), 'sub' => $user->id, 'org' => $user->organization_id, 'ver' => (int) $user->token_version,
                'iat' => $now, 'nbf' => $now, 'exp' => $now + $ttl, 'type' => 'two_factor', 'jti' => (string) Str::uuid(),
            ]),
            'expires_in' => $ttl,
        ];
    }

    public function decode(string $token, string $expectedType): stdClass
    {
        $payload = JWT::decode($token, new Key($this->secret(), 'HS256'));

        if (($payload->iss ?? null) !== config('jwt.issuer') || ($payload->type ?? null) !== $expectedType || empty($payload->sub)) {
            throw new RuntimeException('Token inválido.');
        }

        return $payload;
    }

    /** Un token deja de valer cuando la cuenta cambia de contraseña. */
    public function isCurrent(stdClass $payload, User $user): bool
    {
        return (int) ($payload->ver ?? 0) === (int) $user->token_version;
    }

    private function encode(array $payload): string
    {
        return JWT::encode($payload, $this->secret(), 'HS256');
    }

    private function secret(): string
    {
        $secret = (string) config('jwt.secret');
        if ($secret === '') {
            throw new RuntimeException('JWT_SECRET o APP_KEY no está configurado.');
        }

        return $secret;
    }
}
