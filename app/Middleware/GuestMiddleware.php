<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Security\Auth;

/** Solo para usuarios no autenticados (pantalla de login). */
final class GuestMiddleware implements MiddlewareInterface
{
    public function __construct(private Auth $auth)
    {
    }

    public function handle(Request $request, callable $next, ?string $argument = null): Response
    {
        if ($this->auth->check()) {
            return Response::redirect(url('/'));
        }
        return $next($request);
    }
}
