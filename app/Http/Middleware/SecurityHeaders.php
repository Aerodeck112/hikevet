<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Si cand HTTPS se termina la un proxy al hostingului (cererea ajunge aici pe HTTP), daca site-ul e pe https.
        if ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        // Politica minima, care nu strica nimic din site: fara pluginuri (object/embed), fara <base> strecurat
        // (care ar redirectiona scripturile si formularele) si pagina nu poate fi incadrata de alte site-uri.
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'");
        }
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        // Paginile cu date personale nu se pastreaza in niciun cache.
        if ($request->user() || $request->is('acces-cont*', 'panou-cont*', 'consimtamant-tableta*', 'abonamente/contract*', 'admin*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
