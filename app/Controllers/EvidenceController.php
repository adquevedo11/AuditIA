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
use App\Security\UploadValidator;
use App\Services\EvidenceService;

final class EvidenceController extends Controller
{
    public function __construct(
        private EvidenceService $service,
        private EvidenceRepository $evidence,
        private AuditRepository $audits,
        private RiskRepository $risks,
        private CriterionRepository $criteria,
        private RelationRepository $relations,
        private AnalysisRepository $analyses,
        private ActivityLogRepository $logs,
        private UserRepository $users,
        private UploadValidator $uploads,
        private AgentRegistry $agents,
        private AccessPolicy $policy
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'audit_id', 'status', 'type', 'classification', 'sort', 'dir']);
        $scope = $this->policy->accessibleAuditIds();
        return $this->view('evidence/index', [
            'title' => 'Evidencias',
            'breadcrumbs' => [['Evidencias', null]],
            'filters' => $filters,
            'page' => $this->evidence->search($filters, $scope, $this->page($request), (int) Config::get('app.per_page', 10) + 5),
            'auditOptions' => $this->audits->options($scope, false),
            'byStatus' => $this->evidence->countByStatus($scope),
        ]);
    }

    public function create(Request $request): Response
    {
        $auditId = (int) $request->query('audit_id', 0);
        return $this->form(['audit_id' => $auditId ?: null, 'code' => $auditId ? $this->evidence->nextCode($auditId) : '', 'obtained_at' => date('Y-m-d'), 'classification' => 'internal', 'evidence_type' => 'document']);
    }

    public function store(Request $request): Response
    {
        $input = $request->all();
        if (empty($input['code']) && !empty($input['audit_id']) && ctype_digit((string) $input['audit_id'])) {
            $input['code'] = $this->evidence->nextCode((int) $input['audit_id']);
        }
        $id = $this->service->create($input, $request->file('file'));
        $this->success('Evidencia registrada. El archivo se almacenó de forma segura con su huella SHA-256.');
        return $this->redirect('/evidence/' . $id);
    }

    public function show(Request $request, int $id): Response
    {
        $item = $this->service->getAccessible($id);
        $auditId = (int) $item['audit_id'];
        return $this->view('evidence/show', [
            'title' => $item['code'] . ' · ' . $item['name'],
            'breadcrumbs' => [['Auditorías', url('/audits')], [$item['audit_code'], url('/audits/' . $auditId . '?tab=evidence')], [$item['code'], null]],
            'item' => $item,
            'relations' => $this->relations->forEvidence($id),
            'analyses' => $this->analyses->forTarget('evidence', $id),
            'activity' => $this->logs->forEntity('evidence', $id, 20),
            'riskOptions' => $this->risks->optionsForAudit($auditId),
            'criteriaOptions' => $this->criteria->activeOptions(),
            'agents' => $this->agents->forTarget('evidence'),
            'writable' => \App\Models\AuditStatus::isEditable($item['audit_status']),
        ]);
    }

    public function edit(Request $request, int $id): Response
    {
        $item = $this->service->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $item['audit_id'], 'status' => $item['audit_status']]);
        return $this->form($item);
    }

    public function update(Request $request, int $id): Response
    {
        $this->service->update($id, $request->all());
        $this->success('Evidencia actualizada.');
        return $this->redirect('/evidence/' . $id);
    }

    public function status(Request $request, int $id): Response
    {
        if (!can('evidence.manage') && !can('evidence.validate')) {
            throw new NotFoundException();
        }
        $this->service->changeStatus($id, (string) $request->input('status'), $request->input('comment'));
        $this->success('Estado de la evidencia actualizado.');
        return $this->redirect('/evidence/' . $id);
    }

    public function download(Request $request, int $id): Response
    {
        return $this->service->download($id);
    }

    public function destroy(Request $request, int $id): Response
    {
        $item = $this->service->getAccessible($id);
        $this->service->delete($id, $request->input('reason'));
        $this->success('Evidencia eliminada (eliminación lógica; el archivo se conserva según la política de retención).');
        return $this->redirect('/audits/' . $item['audit_id'], ['tab' => 'evidence']);
    }

    private function form(array $item): Response
    {
        $isEdit = isset($item['id']);
        if (!$isEdit && $item['audit_id']) {
            $audit = $this->audits->findActive((int) $item['audit_id']);
            if (!$audit) {
                throw new NotFoundException();
            }
            $this->policy->authorizeAuditWritable($audit);
        }
        $allowed = array_keys(Config::get('uploads.allowed', []));
        return $this->view('evidence/form', [
            'title' => $isEdit ? 'Editar evidencia' : 'Cargar evidencia',
            'breadcrumbs' => $isEdit
                ? [['Evidencias', url('/evidence')], [$item['code'], url('/evidence/' . $item['id'])], ['Editar', null]]
                : [['Evidencias', url('/evidence')], ['Nueva', null]],
            'item' => $item,
            'isEdit' => $isEdit,
            'auditOptions' => $this->audits->options($this->policy->accessibleAuditIds(), true),
            'users' => $this->users->activeOptions(),
            'maxBytes' => $this->uploads->maxBytes(),
            'allowed' => array_values(array_diff($allowed, ['jpeg'])),
        ]);
    }
}
