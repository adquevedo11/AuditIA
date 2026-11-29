<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\OrganizationRepository;
use App\Security\AccessPolicy;
use App\Services\OrganizationService;
use App\Services\ProgressService;

final class OrganizationController extends Controller
{
    public function __construct(
        private OrganizationService $service,
        private OrganizationRepository $orgs,
        private ProgressService $progress,
        private AccessPolicy $policy
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'status']);
        return $this->view('organizations/index', [
            'title' => 'Organizaciones',
            'breadcrumbs' => [['Organizaciones', null]],
            'filters' => $filters,
            'page' => $this->orgs->search($filters, $this->policy->accessibleAuditIds(), $this->page($request), 15),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(['status' => 'active']);
    }

    public function store(Request $request): Response
    {
        $id = $this->service->create($request->all());
        $this->success('Organización registrada en el catálogo.');
        return $this->redirect('/organizations/' . $id);
    }

    public function show(Request $request, int $id): Response
    {
        $org = $this->service->get($id);
        $scope = $this->policy->accessibleAuditIds();
        $audits = $this->orgs->audits($id, $scope);
        return $this->view('organizations/show', [
            'title' => $org['name'],
            'breadcrumbs' => [['Organizaciones', url('/organizations')], [$org['name'], null]],
            'org' => $org,
            'audits' => $audits,
            'progress' => $this->progress->forAudits(array_column($audits, 'id')),
            'levels' => $this->orgs->riskLevels($id, $scope),
            'hiddenAudits' => $this->orgs->totalAudits($id) - count($audits),
        ]);
    }

    public function edit(Request $request, int $id): Response
    {
        return $this->form($this->service->get($id));
    }

    public function update(Request $request, int $id): Response
    {
        $this->service->update($id, $request->all());
        $this->success('Organización actualizada.');
        return $this->redirect('/organizations/' . $id);
    }

    private function form(array $org): Response
    {
        $isEdit = isset($org['id']);
        return $this->view('organizations/form', [
            'title' => $isEdit ? 'Editar organización' : 'Nueva organización',
            'breadcrumbs' => $isEdit
                ? [['Organizaciones', url('/organizations')], [$org['name'], url('/organizations/' . $org['id'])], ['Editar', null]]
                : [['Organizaciones', url('/organizations')], ['Nueva', null]],
            'org' => $org,
            'isEdit' => $isEdit,
        ]);
    }
}
