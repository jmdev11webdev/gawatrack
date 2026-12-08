<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * Apply defense-in-depth HTTP security headers to web responses.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $viteHttp = '';
        $viteWs = '';

        if (! app()->isProduction()) {
            $viteHttp = ' http://127.0.0.1:5173 http://localhost:5173 http://[::1]:5173';
            $viteWs = ' ws://127.0.0.1:5173 ws://localhost:5173 ws://[::1]:5173'.$viteHttp;
        }

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'{$viteHttp}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net{$viteHttp}",
            "img-src 'self' data: blob: https:{$viteHttp}",
            "font-src 'self' data: https://fonts.bunny.net{$viteHttp}",
            "connect-src 'self' wss:{$viteWs}",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }
}
