<?php

declare(strict_types=1);

namespace App\AI;

use App\AI\Context\AnalysisContext;
use App\AI\Context\ContextBuilder;
use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Exceptions\AIException;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\NotFoundException;
use App\Exceptions\TooManyRequestsException;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RiskRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;
use App\Services\AuditLogService;
use Throwable;

/**
 * Orquestador de análisis asistidos.
 * Recibe la solicitud → valida → selecciona agente → construye contexto
 * (incluida la recuperación RAG) → ejecuta el proveedor → valida la respuesta →
 * persiste resultado, referencias y sugerencias → deja el análisis
 * PENDIENTE DE REVISIÓN. No asume nunca la función de revisión del auditor.
 */
final class Orchestrator
{
    public function __construct(
        private AgentRegistry $registry,
        private ContextBuilder $contextBuilder,
        private ProviderFactory $providers,
        private ResponseValidator $validator,
        private PromptGuard $guard,
        private AnalysisRepository $analyses,
        private AuditRepository $audits,
        private RiskRepository $risks,
        private EvidenceRepository $evidence,
        private AccessPolicy $policy,
        private Auth $auth,
        private AuditLogService $log,
        private Database $db
    ) {
    }

    /** Pasos visibles de la ejecución (progreso real registrado en ai_analyses.progress). */
    public const STEPS = [
        'validate' => 'Validación de la solicitud y permisos',
        'context' => 'Construcción del contexto mínimo',
        'retrieval' => 'Recuperación de referencias (RAG)',
        'generate' => 'Ejecución del agente',
        'validate_output' => 'Validación de la respuesta',
        'persist' => 'Registro de resultados y sugerencias',
    ];

    /** Ejecución síncrona completa (consola, seeders, pruebas). Devuelve el ID del análisis. */
    public function run(string $agentSlug, int $targetId, ?int $parentId = null): int
    {
        $analysisId = $this->queue($agentSlug, $targetId, $parentId);
        $this->execute($analysisId);
        return $analysisId;
    }

    /**
     * Valida la solicitud (agente activo, acceso, estado de la auditoría,
     * límite de uso) y registra el análisis en estado 'pending'.
     */
    public function queue(string $agentSlug, int $targetId, ?int $parentId = null): int
    {
        [$agent, $agentRow] = $this->registry->getActive($agentSlug);
        $meta = $agent->meta();
        $auditId = $this->resolveAudit($meta['target_type'], $targetId);
        $audit = $this->audits->findActive($auditId);
        $this->policy->authorizeAuditWritable($audit ?? ['id' => $auditId, 'status' => 'archived']);
        $this->enforceRateLimit();

        $provider = $this->providers->make();
        $analysisId = $this->analyses->insert([
            'uuid' => $this->uuid(),
            'audit_id' => $auditId,
            'agent_id' => (int) $agentRow['id'],
            'analysis_type' => $meta['agent_type'],
            'target_type' => $meta['target_type'],
            'target_id' => $targetId,
            'status' => 'pending',
            'execution_mode' => $provider->mode(),
            'provider' => $provider->name(),
            'model' => $provider->model(),
            'agent_version' => $meta['version'],
            'parent_id' => $parentId,
            'requested_by' => (int) $this->auth->id(),
            'progress' => json_encode($this->initialProgress(), JSON_UNESCAPED_UNICODE),
            'current_step' => null,
        ]);
        $this->log->log('ai.analysis.requested', 'analysis', $analysisId, $auditId, [
            'agente' => $meta['slug'], 'objetivo' => $meta['target_type'] . ':' . $targetId, 'modo' => $provider->mode(), 'reanalisis_de' => $parentId,
        ]);
        return $analysisId;
    }

    /**
     * Ejecuta un análisis pendiente. El reclamo es atómico: si otro proceso
     * (navegador o worker) ya lo tomó, no hace nada y devuelve false.
     */
    public function execute(int $analysisId): bool
    {
        $analysis = $this->analyses->findWithDetails($analysisId);
        if (!$analysis) {
            throw new NotFoundException();
        }
        $this->policy->authorizeAudit((int) $analysis['audit_id']);
        if (!$this->analyses->claim($analysisId)) {
            return false;
        }
        $auditId = (int) $analysis['audit_id'];
        $targetId = (int) $analysis['target_id'];
        $start = microtime(true);
        $progress = $this->initialProgress();
        try {
            $this->step($analysisId, $progress, 'validate');
            [$agent] = $this->registry->getActive((string) $analysis['agent_slug']);
            $audit = $this->audits->findActive($auditId);
            $this->policy->authorizeAuditWritable($audit ?? ['id' => $auditId, 'status' => 'archived']);
            $provider = $this->providers->make();
            $this->analyses->update($analysisId, ['execution_mode' => $provider->mode(), 'provider' => $provider->name(), 'model' => $provider->model()]);

            $this->step($analysisId, $progress, 'context');
            $ctx = $this->contextBuilder->build($agent, $targetId, $provider->mode(), function (string $key) use ($analysisId, &$progress): void {
                $this->step($analysisId, $progress, $key);
            });
            $system = $agent->systemPrompt();
            $user = $agent->userPrompt($ctx, $this->guard);

            $this->step($analysisId, $progress, 'generate');
            $maxValidationRetries = $provider->mode() === 'live' ? 1 : 0;
            $attempts = 0;
            while (true) {
                $result = $provider->generate($agent, $ctx, $system, $user);
                $attempts += $result->attempts;
                $this->step($analysisId, $progress, 'validate_output');
                try {
                    $validated = $this->validator->validate($result->data, $ctx);
                    break;
                } catch (AIException $e) {
                    if ($maxValidationRetries-- <= 0) {
                        throw $e;
                    }
                    $this->step($analysisId, $progress, 'generate');
                }
            }
            $this->step($analysisId, $progress, 'persist');
            $durationMs = (int) round((microtime(true) - $start) * 1000);
            $this->persistSuccess($analysisId, $auditId, $agent->meta(), $provider, $ctx, $validated, $result, $attempts, $durationMs);
            $this->step($analysisId, $progress, null);
        } catch (Throwable $e) {
            $this->failStep($analysisId, $progress);
            $this->persistFailure($analysisId, $auditId, $e, (int) round((microtime(true) - $start) * 1000));
        }
        return true;
    }

    /** Marca como fallidas las ejecuciones interrumpidas (proceso terminado a mitad). */
    public function recoverStale(int $seconds = 300): int
    {
        $n = 0;
        foreach ($this->analyses->staleRunning($seconds) as $row) {
            $this->persistFailure((int) $row['id'], (int) $row['audit_id'], new AIException('La ejecución se interrumpió antes de completarse.', 'interrupted'), 0);
            $n++;
        }
        return $n;
    }

    private function initialProgress(): array
    {
        $steps = [];
        foreach (self::STEPS as $key => $label) {
            $steps[$key] = ['label' => $label, 'status' => 'pending', 'at' => null];
        }
        return $steps;
    }

    /** Cierra el paso en curso y abre el siguiente ($next = null finaliza). */
    private function step(int $analysisId, array &$progress, ?string $next): void
    {
        foreach ($progress as $key => $s) {
            if ($s['status'] === 'running') {
                $progress[$key]['status'] = 'done';
            }
        }
        if ($next !== null && isset($progress[$next])) {
            $progress[$next]['status'] = 'running';
            $progress[$next]['at'] = date('H:i:s');
        }
        $this->analyses->update($analysisId, ['progress' => json_encode($progress, JSON_UNESCAPED_UNICODE), 'current_step' => $next]);
    }

    private function failStep(int $analysisId, array &$progress): void
    {
        foreach ($progress as $key => $s) {
            if ($s['status'] === 'running') {
                $progress[$key]['status'] = 'failed';
            }
        }
        $this->analyses->update($analysisId, ['progress' => json_encode($progress, JSON_UNESCAPED_UNICODE)]);
    }

    private function persistSuccess(int $analysisId, int $auditId, array $meta, $provider, AnalysisContext $ctx, array $validated, ProviderResult $result, int $attempts, int $durationMs): void
    {
        $uuid = (string) $this->analyses->find($analysisId)['uuid'];
        $resultDoc = [
            'analysis_id' => $uuid,
            'agent_type' => $meta['agent_type'],
            'agent' => $meta['slug'],
            'agent_version' => $meta['version'],
            'execution_mode' => $provider->mode(),
            'status' => 'completed',
            'generated_at' => date('c'),
            'confidence_note' => 'No se presenta un indicador de confianza: el prototipo no dispone de una metodología validada para calcularlo.',
        ] + $validated;

        $this->db->transaction(function () use ($analysisId, $auditId, $meta, $ctx, $validated, $resultDoc, $result, $attempts, $durationMs): void {
            $this->analyses->update($analysisId, [
                'status' => 'pending_review',
                'result' => json_encode($resultDoc, JSON_UNESCAPED_UNICODE),
                'input_snapshot' => json_encode($ctx->snapshot(), JSON_UNESCAPED_UNICODE),
                'model' => $result->model,
                'attempts' => $attempts,
                'duration_ms' => $durationMs,
                'tokens_in' => $result->tokensIn,
                'tokens_out' => $result->tokensOut,
                'metadata' => json_encode($result->meta + ['retrieval' => $ctx->retrievalStrategy], JSON_UNESCAPED_UNICODE),
                'completed_at' => date('Y-m-d H:i:s'),
            ]);

            // Trazabilidad contextual: todas las referencias recuperadas, marcando las citadas
            foreach ($ctx->references as $ref) {
                $this->analyses->insertReference([
                    'analysis_id' => $analysisId, 'source_id' => $ref->sourceId, 'criterion_id' => $ref->criterionId,
                    'chunk_id' => $ref->chunkId, 'reference_label' => $ref->refId . ' · ' . mb_substr($ref->label, 0, 230),
                    'source_version' => $ref->sourceVersion, 'fragment' => $ref->content, 'relevance_score' => $ref->score,
                    'cited_by_agent' => in_array($ref->refId, $validated['source_references'], true),
                ]);
            }

            // Sugerencias accionables (cada una se decide individualmente)
            foreach ($validated['suggested_relationships'] as $rel) {
                [, $lt, , $rt] = \App\Repositories\RelationRepository::TABLES[$rel['relation']];
                $this->analyses->insertSuggestion([
                    'analysis_id' => $analysisId,
                    'suggestion_type' => 'relationship',
                    'title' => mb_substr('Relacionar ' . $ctx->label($lt, $rel['left_id']) . ' ↔ ' . $ctx->label($rt, $rel['right_id']), 0, 255),
                    'detail' => $rel['rationale'],
                    'payload' => json_encode($rel, JSON_UNESCAPED_UNICODE),
                ]);
            }
            foreach ($validated['recommendations'] as $rec) {
                $this->analyses->insertSuggestion([
                    'analysis_id' => $analysisId,
                    'suggestion_type' => 'recommendation',
                    'title' => mb_substr($rec['text'], 0, 255),
                    'detail' => $rec['rationale'],
                    'payload' => json_encode(['text' => $rec['text']], JSON_UNESCAPED_UNICODE),
                ]);
            }

            $statusChange = $this->advanceTargetStatus($meta['target_type'], $ctx->targetId);
            $this->log->log('ai.analysis.completed', 'analysis', $analysisId, $auditId, [
                'agente' => $meta['slug'], 'duracion_ms' => $durationMs, 'referencias' => count($ctx->references),
                'sugerencias' => count($validated['suggested_relationships']) + count($validated['recommendations']),
                'descartes_validacion' => $validated['validation'], 'inyeccion_detectada' => count($ctx->injectionFindings),
                'cambio_estado_objetivo' => $statusChange,
            ]);
        });
    }

    private function persistFailure(int $analysisId, int $auditId, Throwable $e, int $durationMs): void
    {
        $code = $e instanceof AIException ? $e->errorCode() : 'internal_error';
        $message = $e instanceof AIException || $e instanceof BusinessRuleException || $e instanceof NotFoundException
            ? $e->getMessage()
            : 'Error interno durante el análisis. Consulte el registro técnico.';
        if (!$e instanceof AIException) {
            Logger::error('Fallo en análisis IA', ['analysis_id' => $analysisId, 'error' => get_class($e) . ': ' . $e->getMessage()]);
        }
        $this->analyses->update($analysisId, [
            'status' => 'failed', 'error_code' => $code, 'error_message' => mb_substr($message, 0, 500),
            'duration_ms' => $durationMs, 'completed_at' => date('Y-m-d H:i:s'),
        ]);
        $this->log->log('ai.analysis.failed', 'analysis', $analysisId, $auditId, ['codigo' => $code, 'mensaje' => $message], 'failure');
    }

    /** Avance mínimo del flujo del elemento analizado (registrado en trazabilidad). */
    private function advanceTargetStatus(string $targetType, int $targetId): ?array
    {
        if ($targetType === 'evidence') {
            $item = $this->evidence->find($targetId);
            if ($item && in_array($item['status'], ['registered', 'pending_analysis'], true)) {
                $this->evidence->update($targetId, ['status' => 'pending_review']);
                return ['de' => $item['status'], 'a' => 'pending_review'];
            }
        }
        if ($targetType === 'risk') {
            $item = $this->risks->find($targetId);
            if ($item && $item['status'] === 'identified') {
                $this->risks->update($targetId, ['status' => 'in_analysis']);
                return ['de' => 'identified', 'a' => 'in_analysis'];
            }
        }
        return null;
    }

    private function resolveAudit(string $targetType, int $targetId): int
    {
        $row = match ($targetType) {
            'risk' => $this->risks->findWithDetails($targetId),
            'evidence' => $this->evidence->findWithDetails($targetId),
            default => $this->audits->findActive($targetId),
        };
        if (!$row) {
            throw new NotFoundException('El elemento a analizar no existe.');
        }
        return $targetType === 'audit' ? (int) $row['id'] : (int) $row['audit_id'];
    }

    private function enforceRateLimit(): void
    {
        $limit = (int) Config::get('ai.rate_limit_per_10min', 20);
        if (PHP_SAPI !== 'cli' && $this->analyses->countRecentByUser((int) $this->auth->id(), 10) >= $limit) {
            $this->log->log('ai.rate_limited', 'analysis', null, null, ['limite' => $limit], 'denied');
            throw new TooManyRequestsException("Ha alcanzado el límite de {$limit} análisis cada 10 minutos. Inténtelo más tarde.");
        }
    }

    private function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
