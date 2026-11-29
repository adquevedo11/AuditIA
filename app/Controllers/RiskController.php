<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AI\AgentRegistry;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\NotFoundException;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\CriterionRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RelationRepository;
use App\Repositories\RiskRepository;
use App\Repositories\UserRepository;
use App\Security\AccessPolicy;
use App\Services\RiskMatrixService;
use App\Services\RiskService;

final class RiskController extends Controller
{
    public function __construct(
        private RiskService $service,
        private RiskRepository $risks,
        private AuditRepository $audits,
        private EvidenceRepository $evidence,
        private CriterionRepository $criteria,
        private RelationRepository $relations,
        private AnalysisRepository $analyses,
        private ActivityLogRepository $logs,
        private UserRepository $users,
        private RiskMatrixService $matrix,
        private AgentRegistry $agents,
        private AccessPolicy $policy
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'audit_id', 'status', 'level', 'category', 'sort', 'dir']);
        $scope = $this->policy->accessibleAuditIds();
        $view = $request->query('view') === 'matrix' ? 'matrix' : 'table';
        return $this->view('risks/index', [
            'title' => 'Riesgos',
            'breadcrumbs' => [['Riesgos', null]],
            'filters' => $filters,
            'viewMode' => $view,
            'page' => $this->risks->search($filters, $scope, $this->page($request), (int) Config::get('app.per_page', 10) + 5),
            'grid' => $this->matrix->grid($this->risks->matrix($filters, $scope)),
            'levels' => $this->matrix->levels(),
            'byLevel' => $this->risks->countByLevel($scope),
            'auditOptions' => $this->audits->options($scope, false),
        ]);
    }

    public function create(Request $request): Response
    {
        $auditId = (int) $request->query('audit_id', 0);
        return $this->form(['audit_id' => $auditId ?: null, 'code' => $auditId ? $this->risks->nextCode($auditId) : '', 'identified_at' => date('Y-m-d'), 'treatment' => 'pending', 'probability' => 3, 'impact' => 3]);
    }

    public function store(Request $request): Response
    {
        $input = $request->all();
        if (empty($input['code']) && !empty($input['audit_id']) && ctype_digit((string) $input['audit_id'])) {
            $input['code'] = $this->risks->nextCode((int) $input['audit_id']);
        }
        $id = $this->service->create($input);
        $this->success('Riesgo registrado y evaluado con la matriz de probabilidad e impacto.');
        return $this->redirect('/risks/' . $id);
    }

    public function show(Request $request, int $id): Response
    {
        $risk = $this->service->getAccessible($id);
        $auditId = (int) $risk['audit_id'];
        return $this->view('risks/show', [
            'title' => $risk['code'] . ' · ' . $risk['name'],
            'breadcrumbs' => [['Auditorías', url('/audits')], [$risk['audit_code'], url('/audits/' . $auditId . '?tab=risks')], [$risk['code'], null]],
            'risk' => $risk,
            'relations' => $this->relations->forRisk($id),
            'analyses' => $this->analyses->forTarget('risk', $id),
            'activity' => $this->logs->forEntity('risk', $id, 20),
            'criteriaOptions' => $this->criteria->activeOptions(),
            'evidenceOptions' => $this->evidence->optionsForAudit($auditId),
            'grid' => $this->matrix->grid([['probability' => $risk['probability'], 'impact' => $risk['impact'], 'n' => 1, 'codes' => $risk['code']]]),
            'levels' => $this->matrix->levels(),
            'agents' => $this->agents->forTarget('risk'),
            'writable' => \App\Models\AuditStatus::isEditable($risk['audit_status']),
        ]);
    }

    public function edit(Request $request, int $id): Response
    {
        $risk = $this->service->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $risk['audit_id'], 'status' => $risk['audit_status']]);
        return $this->form($risk);
    }

    public function update(Request $request, int $id): Response
    {
        $this->service->update($id, $request->all());
        $this->success('Riesgo actualizado. El nivel se recalculó con la matriz vigente.');
        return $this->redirect('/risks/' . $id);
    }

    public function status(Request $request, int $id): Response
    {
        if (!can('risks.manage') && !can('risks.validate')) {
            throw new NotFoundException();
        }
        $this->service->changeStatus($id, (string) $request->input('status'), $request->input('comment'));
        $this->success('Estado del riesgo actualizado.');
        return $this->redirect('/risks/' . $id);
    }

    public function destroy(Request $request, int $id): Response
    {
        $risk = $this->service->getAccessible($id);
        $this->service->delete($id);
        $this->success('Riesgo eliminado (eliminación lógica registrada en la trazabilidad).');
        return $this->redirect('/audits/' . $risk['audit_id'], ['tab' => 'risks']);
    }

    private function form(array $risk): Response
    {
        $isEdit = isset($risk['id']);
        if (!$isEdit && $risk['audit_id']) {
            $audit = $this->audits->findActive((int) $risk['audit_id']);
            if (!$audit) {
                throw new NotFoundException();
            }
            $this->policy->authorizeAuditWritable($audit);
        }
        return $this->view('risks/form', [
            'title' => $isEdit ? 'Editar riesgo' : 'Registrar riesgo',
            'breadcrumbs' => $isEdit
                ? [['Riesgos', url('/risks')], [$risk['code'], url('/risks/' . $risk['id'])], ['Editar', null]]
                : [['Riesgos', url('/risks')], ['Nuevo', null]],
            'risk' => $risk,
            'isEdit' => $isEdit,
            'auditOptions' => $this->audits->options($this->policy->accessibleAuditIds(), true),
            'users' => $this->users->activeOptions(),
            'probability' => $this->matrix->probabilityScale(),
            'impact' => $this->matrix->impactScale(),
            'levelsConfig' => $this->matrix->clientConfig(),
        ]);
    }
}
