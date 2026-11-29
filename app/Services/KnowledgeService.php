<?php

declare(strict_types=1);

namespace App\Services;

use App\AI\Retrieval\TextAnalyzer;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Catalog;
use App\Repositories\ChunkRepository;
use App\Repositories\SourceRepository;
use App\Security\Auth;
use App\Validators\Validator;

/**
 * Base de conocimiento: registro de fuentes y preparación de contenido
 * autorizado (fragmentación + metadatos) para la recuperación contextual.
 * Flujo: registrar fuente → versión/referencia → contenido autorizado →
 * fragmentar → extraer palabras clave → disponible para el Retriever.
 */
final class KnowledgeService
{
    public const LABELS = [
        'code' => 'Código', 'name' => 'Nombre', 'source_type' => 'Tipo de fuente', 'version' => 'Versión',
        'publisher' => 'Editor / emisor', 'description' => 'Descripción', 'reference_location' => 'Ubicación de consulta',
        'license_note' => 'Nota de derechos / licencia', 'status' => 'Estado', 'content' => 'Contenido autorizado',
        'criterion_id' => 'Criterio', 'section' => 'Sección',
    ];

    /** Tamaño objetivo de fragmento (palabras) y solapamiento. */
    private const CHUNK_WORDS = 120;
    private const CHUNK_OVERLAP = 20;

    public function __construct(
        private SourceRepository $sources,
        private ChunkRepository $chunks,
        private Auth $auth,
        private AuditLogService $log,
        private \App\AI\Retrieval\Embeddings\EmbeddingProviderInterface $embedder
    ) {
    }

    private function rules(): array
    {
        return [
            'code' => 'required|string|max:40|regex:/^[A-Za-z0-9][A-Za-z0-9._\-]*$/',
            'name' => 'required|string|min:3|max:200',
            'source_type' => 'required|in:' . implode(',', Catalog::keys(Catalog::SOURCE_TYPES)),
            'version' => 'nullable|string|max:40',
            'publisher' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:5000',
            'reference_location' => 'nullable|string|max:500',
            'license_note' => 'nullable|string|max:500',
            'status' => 'required|in:active,inactive',
        ];
    }

    public function getSource(int $id): array
    {
        $s = $this->sources->find($id);
        if (!$s) {
            throw new NotFoundException();
        }
        return $s;
    }

    public function createSource(array $input): int
    {
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        if ($this->sources->codeExists($data['code'])) {
            throw new ValidationException(['code' => 'Ya existe una fuente con ese código.']);
        }
        $id = $this->sources->insert($data + ['created_by' => $this->auth->id()]);
        $this->log->log('knowledge.source_created', 'source', $id, null, ['code' => $data['code']]);
        return $id;
    }

    public function updateSource(int $id, array $input): void
    {
        $this->getSource($id);
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        if ($this->sources->codeExists($data['code'], $id)) {
            throw new ValidationException(['code' => 'Ya existe una fuente con ese código.']);
        }
        $this->sources->update($id, $data);
        $this->log->log('knowledge.source_updated', 'source', $id, null, ['code' => $data['code'], 'estado' => $data['status']]);
    }

    /** Valida y fragmenta un contenido autorizado. @return int fragmentos creados */
    public function addFragmentFromInput(int $sourceId, array $input): int
    {
        $data = Validator::validate($input, [
            'content' => 'required|string|min:20|max:20000',
            'criterion_id' => 'nullable|integer|min:1',
            'section' => 'nullable|string|max:120',
        ], self::LABELS);
        if ($data['criterion_id']) {
            $owned = array_column($this->sources->criteriaOf($sourceId), 'id');
            if (!in_array((int) $data['criterion_id'], array_map('intval', $owned), true)) {
                throw new ValidationException(['criterion_id' => 'El criterio debe pertenecer a la fuente.']);
            }
        }
        $count = $this->addFragment($sourceId, $data['content'], $data['criterion_id'] ? (int) $data['criterion_id'] : null, $data['section']);
        if ($count === 0) {
            throw new BusinessRuleException('El contenido ya estaba registrado en la fuente.');
        }
        return $count;
    }

    public function addFragment(int $sourceId, string $content, ?int $criterionId = null, ?string $section = null): int
    {
        $this->getSource($sourceId);
        $created = 0;
        foreach ($this->split($content) as $piece) {
            $hash = hash('sha256', mb_strtolower($piece));
            if ($this->chunks->hashExists($sourceId, $hash)) {
                continue;
            }
            $this->chunks->insert([
                'source_id' => $sourceId,
                'criterion_id' => $criterionId,
                'chunk_index' => $this->chunks->nextIndex($sourceId, $criterionId),
                'section' => $section,
                'content' => $piece,
                'keywords' => mb_substr(implode(' ', TextAnalyzer::topTerms($piece, 12)), 0, 500),
                'content_hash' => $hash,
                'token_count' => count(TextAnalyzer::tokenize($piece, false)),
                'embedding' => json_encode($this->embedder->embed($piece)),
                'embedding_model' => $this->embedder->model(),
                'created_by' => $this->auth->id(),
            ]);
            $created++;
        }
        if ($created) {
            $this->log->log('knowledge.fragment_added', 'source', $sourceId, null, ['fragmentos' => $created, 'criterion_id' => $criterionId]);
        }
        return $created;
    }

    public function deleteFragment(int $chunkId): int
    {
        $chunk = $this->chunks->find($chunkId);
        if (!$chunk) {
            throw new NotFoundException();
        }
        $this->chunks->delete($chunkId);
        $this->log->log('knowledge.fragment_deleted', 'source', (int) $chunk['source_id'], null, ['chunk_id' => $chunkId]);
        return (int) $chunk['source_id'];
    }

    /** Recalcula los vectores de fragmentos sin vector o generados con otro modelo. */
    public function reindex(): int
    {
        $n = 0;
        foreach ($this->chunks->needingEmbedding($this->embedder->model()) as $row) {
            $this->chunks->update((int) $row['id'], ['embedding' => json_encode($this->embedder->embed($row['content'] . ' ' . $row['keywords'])), 'embedding_model' => $this->embedder->model()]);
            $n++;
        }
        if ($n) {
            $this->log->log('knowledge.reindexed', 'knowledge_chunks', null, null, ['fragmentos' => $n, 'modelo' => $this->embedder->model()]);
        }
        return $n;
    }

    /** Fragmentación por palabras con solapamiento, respetando párrafos cortos. */
    public function split(string $content): array
    {
        $content = trim(preg_replace("/\r\n?/", "\n", $content) ?? '');
        $words = preg_split('/\s+/u', $content) ?: [];
        if (count($words) <= self::CHUNK_WORDS) {
            return $content === '' ? [] : [$content];
        }
        $pieces = [];
        $step = self::CHUNK_WORDS - self::CHUNK_OVERLAP;
        for ($i = 0; $i < count($words); $i += $step) {
            $pieces[] = implode(' ', array_slice($words, $i, self::CHUNK_WORDS));
            if ($i + self::CHUNK_WORDS >= count($words)) {
                break;
            }
        }
        return $pieces;
    }
}
