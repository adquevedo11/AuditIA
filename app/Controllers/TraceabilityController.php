<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AuditRepository;
use App\Repositories\UserRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;
use App\Services\AuditLogService;

final class TraceabilityController extends Controller
{
    public function __construct(
        private ActivityLogRepository $logs,
        private AuditLogService $log,
        private AuditRepository $audits,
        private UserRepository $users,
        private AccessPolicy $policy,
        private Auth $auth
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['audit_id', 'user_id', 'action', 'entity_type', 'result', 'date_from', 'date_to']);
        foreach (['date_from', 'date_to'] as $d) {
            if (!empty($filters[$d]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters[$d])) {
                $filters[$d] = null;
            }
        }
        $scope = $this->policy->accessibleAuditIds();
        return $this->view('traceability/index', [
            'title' => 'Trazabilidad',
            'breadcrumbs' => [['Trazabilidad', null]],
            'filters' => $filters,
            'page' => $this->logs->search($filters + ['viewer_id' => $this->auth->id()], $scope, $this->page($request), 25),
            'actions' => $this->logs->distinctActions(),
            'auditOptions' => $this->audits->options($scope, false),
            'users' => $this->auth->isAdmin() ? $this->users->all() : [],
        ]);
    }

    public function verify(Request $request): Response
    {
        $result = $this->log->verifyChain();
        $this->log->log('security.log_verified', 'activity_logs', null, null, $result, $result['valid'] ? 'success' : 'failure');
        $result['valid']
            ? $this->success("Integridad verificada: {$result['checked']} eventos encadenados correctamente (SHA-256).")
            : $this->error("¡Alerta! La cadena de trazabilidad está rota en el evento #{$result['broken_at']}. Posible manipulación del registro.");
        return $this->redirect('/traceability');
    }
}
