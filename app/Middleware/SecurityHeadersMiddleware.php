<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;

/** Cabeceras de seguridad HTTP aplicadas a todas las respuestas. */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next, ?string $argument = null): Response
    {
        $response = $next($request);
        $this->apply($response, $request->isHttps());
        return $response;
    }

    public function apply(Response $response, bool $https = false): void
    {
        $response->withHeader('Content-Security-Policy', (string) Config::get('security.csp'))
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin');
        if ($response->header('Cache-Control') === null) {
            // Las páginas autenticadas contienen información sensible: no se cachean.
            $response->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        }
        if ($https) {
            $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }
}
