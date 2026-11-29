<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AI\AgentRegistry;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\CriterionRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RelationRepository;
use App\Repositories\RiskRepository;
use App\Repositories\UserRepository;
use App\Security\AccessPolicy;
use App\Services\AuditService;
use App\Services\ProgressService;
use App\Services\ReportService;
use App\Services\RiskMatrixService;

final class AuditController extends Controller
{
    private const TABS = ['summary', 'risks', 'evidence', 'criteria', 'analyses', 'relations', 'history'];

    public function __construct(
        private AuditService $service,
        private AuditRepository $audits,
        private RiskRepository $risks,
        private EvidenceRepository $evidence,
        private CriterionRepository $criteria,
        private RelationRepository $relations,
        private AnalysisRepository $analyses,
        private ActivityLogRepository $logs,
        private UserRepository $users,
        private ProgressService $progress,
        private RiskMatrixService $matrix,
        private AgentRegistry $agents,
        private AccessPolicy $policy,
        private ReportService $reports,
        private \App\Repositories\OrganizationRepository $organizations
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'status', 'type', 'organization_id', 'sort', 'dir']);
        $page = $this->audits->search($filters, $this->policy->accessibleAuditIds(), $this->page($request), (int) Config::get('app.per_page', 10));
        return $this->view('audits/index', [
            'title' => 'Auditorías',
            'breadcrumbs' => [['Auditorías', null]],
            'page' => $page,
            'filters' => $filters,
            'progress' => $this->progress->forAudits(array_column($page['items'], 'id')),
            'organizations' => $this->organizations->activeOptions(),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form('Nueva auditoría', ['code' => $this->audits->nextCode(), 'status' => 'planning', 'audit_type' => 'it_security'], [], []);
    }

    public function store(Request $request): Response
    {
        $id = $this->service->create($request->all());
        $this->success('Auditoría creada. Ya puede registrar riesgos, evidencias y criterios en su espacio de trabajo.');
        return $this->redirect('/audits/' . $id);
    }

    public function edit(Request $request, int $id): Response
    {
        $audit = $this->service->getAccessible($id);
        $this->policy->authorizeAuditWritable($audit);
        $members = array_column(array_filter($this->audits->members($id), static fn ($m) => $m['member_role'] !== 'lead'), 'user_id');
        return $this->form('Editar auditoría', $audit, $this->audits->criterionIds($id), array_map('intval', $members));
    }

    public function update(Request $request, int $id): Response
    {
        $this->service->update($id, $request->all());
        $this->success('Auditoría actualizada.');
        return $this->redirect('/audits/' . $id);
    }

    public function status(Request $request, int $id): Response
    {
        $this->service->changeStatus($id, (string) $request->input('status'), $request->input('comment'));
        $this->success('Estado de la auditoría actualizado.');
        return $this->redirect('/audits/' . $id);
    }

    public function attachCriterion(Request $request, int $id): Response
    {
        $this->service->attachCriterion($id, (int) $request->input('criterion_id'));
        $this->success('Criterio asociado a la auditoría.');
        return $this->redirect('/audits/' . $id, ['tab' => 'criteria']);
    }

    public function detachCriterion(Request $request, int $id, int $criterionId): Response
    {
        $this->service->detachCriterion($id, $criterionId);
        $this->success('Criterio desvinculado.');
        return $this->redirect('/audits/' . $id, ['tab' => 'criteria']);
    }

    public function show(Request $request, int $id): Response
    {
        $audit = $this->service->getAccessible($id);
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'summary';
        $risks = $this->risks->forAudit($id);
        $evidence = $this->evidence->forAudit($id);
        $criteria = $this->audits->criteria($id);
        $relations = $this->relations->forAudit($id, $request->only(['status', 'origin', 'table']));
        $analyses = $this->analyses->forAudit($id);

        return $this->view('audits/show', [
            'title' => $audit['code'] . ' · ' . $audit['name'],
            'breadcrumbs' => [['Auditorías', url('/audits')], [$audit['code'], null]],
            'audit' => $audit,
            'tab' => $tab,
            'progress' => $this->progress->forAudit($id),
            'members' => $this->audits->members($id),
            'risks' => $risks,
            'evidence' => $evidence,
            'criteria' => $criteria,
            'relations' => $relations,
            'allRelationsCount' => count($this->relations->forAudit($id)),
            'analyses' => $analyses,
            'activity' => $this->logs->recent($tab === 'history' ? 100 : 8, null, $id),
            'matrix' => $this->matrix->grid($this->risks->matrix(['audit_id' => $id], null)),
            'levels' => $this->matrix->levels(),
            'riskStatus' => $this->risks->countByStatus(null, $id),
            'evidenceStatus' => $this->evidence->countByStatus(null, $id),
            'pendingSuggestions' => $this->analyses->pendingSuggestionsTotal(null, $id),
            'criteriaOptions' => $this->criteria->activeOptions(),
            'auditAgents' => $this->agents->forTarget('audit'),
            'writable' => \App\Models\AuditStatus::isEditable($audit['status']),
        ]);
    }

    public function report(Request $request, int $id): Response
    {
        $data = $this->reports->build($id);
        return new Response(View::render('audits/report', $data + ['title' => 'Reporte preliminar ' . $data['audit']['code']], 'layouts/print'));
    }

    public function reportPdf(Request $request, int $id): Response
    {
        $file = \App\Core\Container::getInstance()->get(\App\Services\ReportPdfService::class)->generate($id);
        return new Response($file['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $file['filename'] . '"',
            'Content-Length' => (string) strlen($file['content']),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function form(string $title, array $audit, array $criteriaIds, array $memberIds): Response
    {
        $isEdit = isset($audit['id']);
        return $this->view('audits/form', [
            'title' => $title,
            'breadcrumbs' => $isEdit
                ? [['Auditorías', url('/audits')], [$audit['code'], url('/audits/' . $audit['id'])], ['Editar', null]]
                : [['Auditorías', url('/audits')], ['Nueva', null]],
            'audit' => $audit,
            'isEdit' => $isEdit,
            'users' => $this->users->activeOptions(),
            'criteriaOptions' => $this->criteria->activeOptions(),
            'organizations' => $this->organizations->activeOptions(),
            'selectedCriteria' => $criteriaIds,
            'selectedMembers' => $memberIds,
        ]);
    }
}
