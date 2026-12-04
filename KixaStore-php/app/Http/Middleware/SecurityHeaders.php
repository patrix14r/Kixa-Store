<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Cabeceras HTTP de endurecimiento (OWASP)
class SecurityHeaders
{
    // Agrega las cabeceras a cada respuesta
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        // Evita adivinar el tipo de archivo
        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        // Bloquea iframes externos (clickjacking)
        $respuesta->headers->set('X-Frame-Options', 'SAMEORIGIN');
        // No filtra la URL completa a otros sitios
        $respuesta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Desactiva cámara, micrófono y ubicación
        $respuesta->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // HSTS solo en producción con HTTPS
        if (app()->isProduction()) {
            $respuesta->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $respuesta;
    }
}
