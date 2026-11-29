<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AI\Retrieval\RetrieverInterface;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ChunkRepository;
use App\Repositories\SourceRepository;
use App\Services\KnowledgeService;

final class KnowledgeController extends Controller
{
    public function __construct(
        private KnowledgeService $service,
        private SourceRepository $sources,
        private ChunkRepository $chunks,
        private RetrieverInterface $retriever
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'type']);
        return $this->view('knowledge/index', [
            'title' => 'Base de conocimiento',
            'breadcrumbs' => [['Base de conocimiento', null]],
            'filters' => $filters,
            'sources' => $this->sources->allWithCounts($filters),
            'stats' => $this->sources->stats(),
        ]);
    }

    /** Prueba de recuperación contextual: muestra qué fragmentos recibiría un agente. */
    public function search(Request $request): Response
    {
        $q = mb_substr((string) $request->query('q', ''), 0, 500);
        $c = \App\Core\Container::getInstance();
        $retrievers = [
            'hybrid' => ['Híbrida (RRF)', $c->get(\App\AI\Retrieval\HybridRetriever::class)],
            'lexical' => ['Léxica (BM25 simplificado)', $c->get(\App\AI\Retrieval\KeywordRetriever::class)],
            'vector' => ['Vectorial (hash local, no semántica)', $c->get(\App\AI\Retrieval\VectorRetriever::class)],
        ];
        $results = [];
        if ($q !== '') {
            foreach ($retrievers as $key => [$label, $r]) {
                $results[$key] = ['label' => $label, 'strategy' => $r->strategy(), 'items' => $r->retrieve($q, ['limit' => 6])];
            }
        }
        return $this->view('knowledge/search', [
            'title' => 'Prueba de recuperación contextual',
            'breadcrumbs' => [['Base de conocimiento', url('/knowledge')], ['Prueba de recuperación', null]],
            'q' => $q,
            'results' => $results,
            'active' => (string) \App\Core\Config::get('ai.rag_strategy', 'hybrid'),
            'strategy' => $this->retriever->strategy(),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(['status' => 'active', 'source_type' => 'policy']);
    }

    public function store(Request $request): Response
    {
        $id = $this->service->createSource($request->all());
        $this->success('Fuente registrada. Puede incorporar fragmentos de contenido autorizado.');
        return $this->redirect('/knowledge/sources/' . $id);
    }

    public function show(Request $request, int $id): Response
    {
        $source = $this->service->getSource($id);
        return $this->view('knowledge/show', [
            'title' => $source['code'],
            'breadcrumbs' => [['Base de conocimiento', url('/knowledge')], [$source['code'], null]],
            'source' => $source,
            'chunks' => $this->chunks->forSource($id),
            'criteria' => $this->sources->criteriaOf($id),
        ]);
    }

    public function edit(Request $request, int $id): Response
    {
        return $this->form($this->service->getSource($id));
    }

    public function update(Request $request, int $id): Response
    {
        $this->service->updateSource($id, $request->all());
        $this->success('Fuente actualizada.');
        return $this->redirect('/knowledge/sources/' . $id);
    }

    public function addFragment(Request $request, int $id): Response
    {
        $n = $this->service->addFragmentFromInput($id, $request->all());
        $this->success("Contenido autorizado incorporado en {$n} fragmento(s), disponibles para la recuperación contextual.");
        return $this->redirect('/knowledge/sources/' . $id);
    }

    public function deleteFragment(Request $request, int $id): Response
    {
        $sourceId = $this->service->deleteFragment($id);
        $this->success('Fragmento eliminado.');
        return $this->redirect('/knowledge/sources/' . $sourceId);
    }

    private function form(array $source): Response
    {
        $isEdit = isset($source['id']);
        return $this->view('knowledge/form', [
            'title' => $isEdit ? 'Editar fuente' : 'Nueva fuente de referencia',
            'breadcrumbs' => $isEdit
                ? [['Base de conocimiento', url('/knowledge')], [$source['code'], url('/knowledge/sources/' . $source['id'])], ['Editar', null]]
                : [['Base de conocimiento', url('/knowledge')], ['Nueva fuente', null]],
            'source' => $source,
            'isEdit' => $isEdit,
        ]);
    }
}
