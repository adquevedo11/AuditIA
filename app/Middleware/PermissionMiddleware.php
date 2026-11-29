<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ForbiddenException;
use App\Security\Auth;
use App\Services\AuditLogService;

/** Control RBAC por ruta: 'can:permiso'. Los accesos denegados se registran. */
final class PermissionMiddleware implements MiddlewareInterface
{
    public function __construct(private Auth $auth, private AuditLogService $log)
    {
    }

    public function handle(Request $request, callable $next, ?string $argument = null): Response
    {
        if ($argument === null || !$this->auth->can($argument)) {
            $this->log->log('security.access_denied', null, null, null, ['permission' => $argument, 'path' => $request->path()], 'denied');
            throw new ForbiddenException();
        }
        return $next($request);
    }
}
