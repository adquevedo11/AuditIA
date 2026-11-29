<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\ChunkRepository;
use App\Repositories\CriterionRepository;
use App\Repositories\SourceRepository;
use App\Security\AccessPolicy;
use App\Services\CriterionService;

final class CriterionController extends Controller
{
    public function __construct(
        private CriterionService $service,
        private CriterionRepository $criteria,
        private SourceRepository $sources,
        private ChunkRepository $chunks,
        private AccessPolicy $policy
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'type', 'source_id', 'status', 'category']);
        return $this->view('criteria/index', [
            'title' => 'Criterios y controles',
            'breadcrumbs' => [['Criterios y controles', null]],
            'filters' => $filters,
            'page' => $this->criteria->search($filters, $this->page($request), 15),
            'sources' => $this->sources->options(),
            'categories' => $this->criteria->categories(),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(['status' => 'active', 'criterion_type' => 'control', 'source_id' => $request->query('source_id')]);
    }

    public function store(Request $request): Response
    {
        $id = $this->service->create($request->all());
        $this->success('Criterio registrado en el catálogo.');
        return $this->redirect('/criteria/' . $id);
    }

    public function show(Request $request, int $id): Response
    {
        $criterion = $this->service->get($id);
        return $this->view('criteria/show', [
            'title' => $criterion['code'] . ' · ' . $criterion['name'],
            'breadcrumbs' => [['Criterios y controles', url('/criteria')], [$criterion['code'], null]],
            'criterion' => $criterion,
            'chunks' => $this->chunks->forCriterion($id),
            'audits' => $this->criteria->auditsUsing($id, $this->policy->accessibleAuditIds()),
        ]);
    }

    public function edit(Request $request, int $id): Response
    {
        return $this->form($this->service->get($id));
    }

    public function update(Request $request, int $id): Response
    {
        $this->service->update($id, $request->all());
        $this->success('Criterio actualizado.');
        return $this->redirect('/criteria/' . $id);
    }

    private function form(array $criterion): Response
    {
        $isEdit = isset($criterion['id']);
        return $this->view('criteria/form', [
            'title' => $isEdit ? 'Editar criterio' : 'Nuevo criterio',
            'breadcrumbs' => $isEdit
                ? [['Criterios y controles', url('/criteria')], [$criterion['code'], url('/criteria/' . $criterion['id'])], ['Editar', null]]
                : [['Criterios y controles', url('/criteria')], ['Nuevo', null]],
            'criterion' => $criterion,
            'isEdit' => $isEdit,
            'sources' => $this->sources->options(),
        ]);
    }
}
