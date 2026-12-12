<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\User;
use App\Services\JwtService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthenticateJwt
{
    public function __construct(private readonly JwtService $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?: $request->header('X-API-Key');

        try {
            if (! $token) {
                throw new \RuntimeException('Token ausente.');
            }

            if (str_starts_with($token, 'rnt_live_')) {
                return $this->authenticateApiKey($request, $next, $token);
            }

            $payload = $this->jwt->decode($token, 'access');
            $user = User::query()
                ->whereKey($payload->sub)
                ->where('organization_id', $payload->org ?? null)
                ->where('status', 'active')
                ->firstOrFail();

            if (! $this->jwt->isCurrent($payload, $user)) {
                throw new \RuntimeException('Sesión revocada.');
            }
            $request->setUserResolver(fn () => $user);
        } catch (Throwable) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        return $next($request);
    }

    private function authenticateApiKey(Request $request, Closure $next, string $token): Response
    {
        [$prefix, $secret] = array_pad(explode('.', $token, 2), 2, null);
        $apiKey = filled($prefix) && filled($secret)
            ? ApiKey::query()->with('creator')->where('token_prefix', $prefix)->whereNull('revoked_at')->first()
            : null;
        if (! $apiKey || ($apiKey->expires_at && $apiKey->expires_at->isPast()) || ! hash_equals($apiKey->token_hash, hash('sha256', $secret)) || ! $apiKey->creator || $apiKey->creator->status !== 'active') {
            return response()->json(['message' => 'No autenticado.'], 401);
        }
        if ($apiKey->scope === 'read' && ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return response()->json(['message' => 'Esta clave API solo permite lectura.'], 403);
        }
        $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('api_key', $apiKey);
        $request->setUserResolver(fn () => $apiKey->creator);

        return $next($request);
    }
}
