<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Security\Auth;

/** Exige un usuario autenticado y activo. */
final class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(private Auth $auth)
    {
    }

    public function handle(Request $request, callable $next, ?string $argument = null): Response
    {
        if (!$this->auth->check()) {
            if ($request->wantsJson()) {
                return Response::json(['error' => 'No autenticado.'], 401);
            }
            if (!Session::hasNextFlash('warning')) {
                Session::flash('info', 'Inicie sesión para continuar.');
            }
            return Response::redirect(url('/login'));
        }
        return $next($request);
    }
}
