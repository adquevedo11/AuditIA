<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\CsrfException;
use App\Security\Csrf;

/** Toda petición que modifica estado (POST) debe incluir un token CSRF válido. */
final class CsrfMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next, ?string $argument = null): Response
    {
        if ($request->isPost()) {
            $token = $request->input('_csrf') ?? $request->header('X-CSRF-Token');
            if (!Csrf::validate(is_string($token) ? $token : null)) {
                throw new CsrfException();
            }
        }
        return $next($request);
    }
}
