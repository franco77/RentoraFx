<?php

namespace App\Http\Middleware;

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
        $token = $request->bearerToken();

        try {
            if (! $token) {
                throw new \RuntimeException('Token ausente.');
            }

            $payload = $this->jwt->decode($token, 'access');
            $user = User::query()
                ->whereKey($payload->sub)
                ->where('organization_id', $payload->org ?? null)
                ->where('status', 'active')
                ->firstOrFail();

            $request->setUserResolver(fn () => $user);
        } catch (Throwable) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        return $next($request);
    }
}
