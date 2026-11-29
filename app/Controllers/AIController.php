<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AI\AgentRegistry;
use App\AI\Orchestrator;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AgentRepository;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RiskRepository;
use App\Security\AccessPolicy;
use App\Services\ReviewService;

final class AIController extends Controller
{
    public function __construct(
        private Orchestrator $orchestrator,
        private ReviewService $reviews,
        private AgentRegistry $registry,
        private AgentRepository $agentRepo,
        private AnalysisRepository $analyses,
        private AuditRepository $audits,
        private RiskRepository $risks,
        private EvidenceRepository $evidence,
        private AccessPolicy $policy
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['audit_id', 'status', 'type', 'mode']);
        $scope = $this->policy->accessibleAuditIds();
        $writable = $this->audits->options($scope, true);
        // Elementos analizables agrupados por auditoría (solo auditorías que admiten cambios)
        $targets = [];
        foreach ($writable as $a) {
            $targets[] = [
                'audit' => $a,
                'risks' => $this->risks->optionsForAudit((int) $a['id']),
                'evidence' => $this->evidence->optionsForAudit((int) $a['id']),
            ];
        }
        return $this->view('ai/index', [
            'title' => 'Centro de análisis IA',
            'breadcrumbs' => [['Centro de análisis IA', null]],
            'filters' => $filters,
            'page' => $this->analyses->search($filters, $scope, $this->page($request), 12),
            'agents' => $this->registry->all(),
            'agentRows' => array_column($this->agentRepo->all(), null, 'slug'),
            'targets' => $targets,
            'auditOptions' => $this->audits->options($scope, false),
            'stats' => $this->analyses->countByStatus($scope),
            'pendingSuggestions' => $this->analyses->pendingSuggestionsTotal($scope),
            'preselect' => $request->only(['agent', 'target_id']),
        ]);
    }

    public function run(Request $request): Response
    {
        $agent = (string) $request->input('agent');
        $target = $request->input('target_id');
        if ($agent === '' || !ctype_digit((string) $target)) {
            throw new ValidationException(['target_id' => 'Seleccione el agente y el elemento a analizar.']);
        }
        // Se encola y se ejecuta en una petición separada con progreso visible
        $id = $this->orchestrator->queue($agent, (int) $target);
        return $this->redirect('/ai/analyses/' . $id);
    }

    /**
     * Ejecuta un análisis pendiente. Libera el bloqueo de sesión antes de la
     * ejecución para que la interfaz pueda consultar el progreso en paralelo.
     */
    public function execute(Request $request, int $id): Response
    {
        $this->reviews->getAnalysis($id); // autorización por recurso
        \App\Core\Session::close();
        ignore_user_abort(true);
        @set_time_limit(max(60, (int) \App\Core\Config::get('ai.timeout', 60) * 3));
        $this->orchestrator->execute($id);
        $analysis = $this->analyses->find($id);
        if ($request->wantsJson()) {
            return Response::json(['status' => $analysis['status']]);
        }
        return $this->redirect('/ai/analyses/' . $id);
    }

    /** Estado y progreso del análisis (consulta periódica desde la interfaz). */
    public function status(Request $request, int $id): Response
    {
        $analysis = $this->reviews->getAnalysis($id);
        return Response::json([
            'status' => $analysis['status'],
            'current_step' => $analysis['current_step'],
            'progress' => json_decode((string) $analysis['progress'], true) ?: [],
            'error' => $analysis['status'] === 'failed' ? $analysis['error_message'] : null,
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $analysis = $this->reviews->getAnalysis($id);
        $result = json_decode((string) $analysis['result'], true) ?: [];
        return $this->view('ai/show', [
            'title' => 'Análisis #' . $id,
            'breadcrumbs' => [['Centro de análisis IA', url('/ai')], ['Análisis #' . $id, null]],
            'analysis' => $analysis,
            'result' => $result,
            'snapshot' => json_decode((string) $analysis['input_snapshot'], true) ?: [],
            'suggestions' => $this->analyses->suggestions($id),
            'references' => $this->analyses->references($id),
            'reviews' => $this->analyses->reviews($id),
            'targetUrl' => match ($analysis['target_type']) {
                'risk' => url('/risks/' . $analysis['target_id']),
                'evidence' => url('/evidence/' . $analysis['target_id']),
                default => url('/audits/' . $analysis['target_id']),
            },
            'writable' => \App\Models\AuditStatus::isEditable($analysis['audit_status']),
        ]);
    }

    public function decide(Request $request, int $id): Response
    {
        $s = $this->analyses->findSuggestion($id);
        $result = $this->reviews->decide($id, (string) $request->input('action'), $request->input('note'), [
            'relation_type' => $request->input('relation_type'),
            'text' => $request->input('text'),
        ]);
        $messages = ['accepted' => 'Sugerencia aceptada.', 'modified' => 'Sugerencia aceptada con modificaciones.', 'rejected' => 'Sugerencia rechazada.'];
        $this->success($messages[$result['status']] . ($result['relation_id'] ? ' Se creó la relación correspondiente (origen: sugerida por IA).' : '') . ' Decisión registrada.');
        return $this->redirect('/ai/analyses/' . ($s['analysis_id'] ?? ''), []);
    }

    public function comment(Request $request, int $id): Response
    {
        $this->reviews->comment($id, (string) $request->input('comment'));
        $this->success('Observación registrada.');
        return $this->redirect('/ai/analyses/' . $id);
    }

    public function markReviewed(Request $request, int $id): Response
    {
        $this->reviews->markReviewed($id, $request->input('comment'));
        $this->success('Análisis marcado como revisado por el auditor.');
        return $this->redirect('/ai/analyses/' . $id);
    }

    public function rerun(Request $request, int $id): Response
    {
        $analysis = $this->reviews->getAnalysis($id);
        $newId = $this->orchestrator->queue((string) $analysis['agent_slug'], (int) $analysis['target_id'], $id);
        $this->reviews->recordRerun($id, $newId);
        $this->success('Nuevo análisis solicitado y vinculado al anterior.');
        return $this->redirect('/ai/analyses/' . $newId);
    }
}
