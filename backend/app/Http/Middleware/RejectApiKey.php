<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Las credenciales de una persona no se gestionan con una clave API de su cuenta. */
class RejectApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->attributes->has('api_key'), 403, 'Esta operación requiere iniciar sesión; no admite claves API.');

        return $next($request);
    }
}
