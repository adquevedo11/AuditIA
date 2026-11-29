<?php

declare(strict_types=1);

namespace App\AI\Context;

use App\Agents\AgentInterface;
use App\AI\PromptGuard;
use App\AI\Retrieval\RetrieverInterface;
use App\Core\Config;
use App\Core\Database;
use App\Exceptions\NotFoundException;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RelationRepository;
use App\Repositories\RiskRepository;

/**
 * Construye el contexto de un análisis: recupera solo la información relevante
 * del elemento y su auditoría, aplica minimización y redacción (modo real),
 * detecta inyección de instrucciones y recupera fragmentos de la base de conocimiento.
 */
final class ContextBuilder
{
    public function __construct(
        private AuditRepository $audits,
        private RiskRepository $risks,
        private EvidenceRepository $evidence,
        private RelationRepository $relations,
        private AnalysisRepository $analyses,
        private RetrieverInterface $retriever,
        private PromptGuard $guard,
        private Database $db
    ) {
    }

    /** @param callable(string):void|null $onStep notificación de progreso (p. ej. 'retrieval') */
    public function build(AgentInterface $agent, int $targetId, string $mode, ?callable $onStep = null): AnalysisContext
    {
        $meta = $agent->meta();
        $ctx = new AnalysisContext();
        $ctx->agentSlug = $meta['slug'];
        $ctx->targetType = $meta['target_type'];
        $ctx->targetId = $targetId;
        $ctx->mode = $mode;
        $ctx->retrievalStrategy = $this->retriever->strategy();

        $cfg = Config::get('ai.context');
        $redact = $mode === 'live' && Config::get('ai.redact_pii', true);
        $sendContent = $mode === 'demo' || Config::get('ai.send_evidence_content', false);

        $target = match ($ctx->targetType) {
            'risk' => $this->risks->findWithDetails($targetId),
            'evidence' => $this->evidence->findWithDetails($targetId),
            default => $this->audits->findWithDetails($targetId),
        };
        if (!$target) {
            throw new NotFoundException('El elemento a analizar no existe.');
        }
        $auditId = $ctx->targetType === 'audit' ? (int) $target['id'] : (int) $target['audit_id'];
        $audit = $this->audits->findWithDetails($auditId);

        $t = fn (?string $v, int $max = 1500) => $redact ? $this->guard->redact($this->guard->clean($v, $max)) : $this->guard->clean($v, $max);

        $ctx->audit = [
            'id' => $auditId, 'code' => $audit['code'], 'name' => $t($audit['name'], 200),
            'organization' => $t($audit['auditee_organization'], 200), 'type' => $audit['audit_type'],
            'objective' => $t($audit['objective'], 1200), 'scope' => $t($audit['scope'], 1200),
            'start_date' => $audit['start_date'], 'end_date' => $audit['end_date'], 'status' => $audit['status'],
        ];

        // Elementos de la auditoría (acotados)
        foreach (array_slice($this->risks->forAudit($auditId), 0, (int) $cfg['max_related_items']) as $r) {
            $ctx->risks[(int) $r['id']] = [
                'id' => (int) $r['id'], 'code' => $r['code'], 'name' => $t($r['name'], 200), 'category' => $r['category'],
                'description' => $t($r['description'], 600), 'asset' => $t($r['asset_process'], 200),
                'threat' => $t($r['threat'], 400), 'vulnerability' => $t($r['vulnerability'], 400),
                'level' => $r['level_label'], 'score' => (int) $r['score'], 'status' => $r['status'],
            ];
        }
        foreach (array_slice($this->evidence->textsForAudit($auditId, 1500), 0, (int) $cfg['max_related_items']) as $e) {
            $ctx->evidence[(int) $e['id']] = [
                'id' => (int) $e['id'], 'code' => $e['code'], 'name' => $t($e['name'], 200), 'type' => $e['evidence_type'],
                'description' => $t($e['description'], 600),
                // El cuerpo solo se usa si está autorizado; nunca se incluye como instrucción.
                'body' => $sendContent ? $t($e['body'], 1500) : '',
            ];
        }
        $ctx->auditCriterionIds = array_map('intval', array_column($this->audits->criteria($auditId), 'id'));
        foreach ($this->audits->criteria($auditId) as $c) {
            $ctx->criteria[(int) $c['id']] = $this->criterionItem($c);
        }
        $ctx->existingPairs = $this->relations->existingPairs($auditId);

        // Elemento objetivo y contenido no confiable
        $ctx->target = $this->targetData($ctx->targetType, $target, $t);
        if ($ctx->targetType === 'evidence') {
            $raw = (string) ($target['extracted_text'] ?? $target['text_content'] ?? '');
            $ctx->injectionFindings = $raw !== '' ? $this->guard->detectInjection($raw) : [];
            if ($raw === '') {
                $ctx->notes[] = $target['extraction_status'] === 'unsupported'
                    ? 'No fue posible extraer texto del archivo (formato sin texto o imagen sin OCR): el análisis se basa en metadatos.'
                    : 'La evidencia no tiene contenido textual disponible: el análisis se basa en metadatos.';
            } elseif (!$sendContent) {
                $ctx->notes[] = 'Por configuración (AI_SEND_EVIDENCE_CONTENT=false) el contenido de la evidencia no se envió al proveedor externo; se analizaron solo metadatos.';
            } else {
                if (($target['extraction_method'] ?? '') === 'ocr') {
                    $ctx->notes[] = 'El texto de la evidencia procede de reconocimiento óptico (OCR) y puede contener errores de reconocimiento.';
                }
                $max = (int) $cfg['max_evidence_chars'];
                $ctx->untrustedText = $t($raw, $max);
                if (mb_strlen($raw) > $max) {
                    $ctx->notes[] = "Se analizaron los primeros {$max} caracteres del contenido extraído (" . mb_strlen($raw) . ' en total).';
                }
            }
        }
        if ($redact) {
            $ctx->notes[] = 'Se redactaron correos electrónicos y números largos antes de enviar el contexto al proveedor.';
        }

        // Recuperación contextual (RAG)
        if ($onStep !== null) {
            $onStep('retrieval');
        }
        $ctx->references = $this->retriever->retrieve($this->query($ctx), [
            'boost_criteria' => $ctx->auditCriterionIds,
            'limit' => (int) $cfg['max_references'],
        ]);
        foreach ($ctx->references as $ref) {
            if ($ref->criterionId !== null && !isset($ctx->criteria[$ref->criterionId])) {
                $row = $this->db->first('SELECT c.*, s.code AS source_code FROM criteria c LEFT JOIN knowledge_sources s ON s.id = c.source_id WHERE c.id = ?', [$ref->criterionId]);
                if ($row) {
                    $ctx->criteria[$ref->criterionId] = $this->criterionItem($row);
                }
            }
        }
        if (!$ctx->references) {
            $ctx->notes[] = 'No se recuperaron referencias suficientemente relevantes de la base de conocimiento.';
        }

        if ($ctx->targetType === 'audit') {
            $ctx->extra = $this->auditExtra($auditId);
        }
        return $ctx;
    }

    private function targetData(string $type, array $row, callable $t): array
    {
        return match ($type) {
            'risk' => [
                'id' => (int) $row['id'], 'code' => $row['code'], 'name' => $t($row['name'], 200), 'category' => $row['category'],
                'description' => $t($row['description']), 'asset' => $t($row['asset_process'], 200), 'threat' => $t($row['threat']),
                'vulnerability' => $t($row['vulnerability']), 'consequence' => $t($row['consequence']),
                'probability' => (int) $row['probability'], 'impact' => (int) $row['impact'], 'score' => (int) $row['score'],
                'level' => $row['level_label'], 'level_code' => $row['level_code'], 'treatment' => $row['treatment'],
                'treatment_plan' => $t($row['treatment_plan']), 'has_responsible' => !empty($row['responsible_id']),
                'risk_owner' => $t($row['risk_owner'], 150), 'status' => $row['status'], 'identified_at' => $row['identified_at'],
            ],
            'evidence' => [
                'id' => (int) $row['id'], 'code' => $row['code'], 'name' => $t($row['name'], 200), 'type' => $row['evidence_type'],
                'description' => $t($row['description']), 'origin' => $t($row['source_origin'], 200), 'obtained_at' => $row['obtained_at'],
                'classification' => $row['classification'], 'status' => $row['status'], 'has_file' => !empty($row['storage_name']),
                'mime' => $row['mime_type'], 'has_url' => !empty($row['external_url']), 'extraction_status' => $row['extraction_status'],
                'file_hash' => $row['file_hash'],
            ],
            default => ['id' => (int) $row['id'], 'code' => $row['code'], 'name' => $t($row['name'], 200)],
        };
    }

    private function criterionItem(array $c): array
    {
        return [
            'id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'],
            'source' => $c['source_code'] ?? null, 'description' => mb_substr((string) $c['description'], 0, 500),
            'type' => $c['criterion_type'],
        ];
    }

    private function query(AnalysisContext $ctx): string
    {
        $t = $ctx->target;
        return match ($ctx->targetType) {
            'risk' => implode(' ', [$t['name'], $t['name'], $t['category'], $t['description'], $t['asset'], $t['threat'], $t['vulnerability'], $t['consequence']]),
            'evidence' => implode(' ', [$t['name'], $t['name'], $t['description'], mb_substr((string) $ctx->untrustedText, 0, 3000)]),
            default => implode(' ', array_merge([$ctx->audit['objective'], $ctx->audit['scope']], array_column($ctx->risks, 'name'))),
        };
    }

    /** Estado revisado de la auditoría para consolidación (solo decisiones humanas). */
    private function auditExtra(int $auditId): array
    {
        $relations = $this->relations->forAudit($auditId);
        return [
            'risk_status' => $this->risks->countByStatus(null, $auditId),
            'evidence_status' => $this->evidence->countByStatus(null, $auditId),
            'analysis_status' => $this->analyses->countByStatus(null, $auditId),
            'relations_confirmed' => array_values(array_filter($relations, static fn ($r) => in_array($r['status'], ['accepted', 'modified', 'validated'], true))),
            'decided_suggestions' => $this->analyses->decidedSuggestionsForAudit($auditId),
            'pending_suggestions' => $this->analyses->pendingSuggestionsTotal(null, $auditId),
        ];
    }
}
