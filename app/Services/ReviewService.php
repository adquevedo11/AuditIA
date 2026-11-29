<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Catalog;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;

/**
 * Revisión humana de los resultados de IA: el auditor acepta, modifica o
 * rechaza cada sugerencia, registra observaciones y marca el análisis como
 * revisado. Cada decisión queda registrada (usuario, fecha, acción, elemento,
 * estado anterior y posterior, observación) en ai_reviews y en la trazabilidad.
 */
final class ReviewService
{
    public function __construct(
        private AnalysisRepository $analyses,
        private AuditRepository $audits,
        private RelationService $relations,
        private AccessPolicy $policy,
        private Auth $auth,
        private AuditLogService $log,
        private Database $db
    ) {
    }

    public function getAnalysis(int $id): array
    {
        $a = $this->analyses->findWithDetails($id);
        if (!$a) {
            throw new NotFoundException();
        }
        $this->policy->authorizeAudit((int) $a['audit_id']);
        return $a;
    }

    /**
     * @param string $action accept | modify | reject
     * @param array<string,mixed> $modified campos modificados (relation_type, text)
     */
    public function decide(int $suggestionId, string $action, ?string $note, array $modified = []): array
    {
        $s = $this->analyses->findSuggestion($suggestionId);
        if (!$s) {
            throw new NotFoundException();
        }
        $audit = $this->audits->findActive((int) $s['audit_id']);
        $this->policy->authorizeAuditWritable($audit ?? ['id' => $s['audit_id'], 'status' => 'archived']);
        if (!in_array($action, ['accept', 'modify', 'reject'], true)) {
            throw new ValidationException(['action' => 'Acción no válida.']);
        }
        if ($s['status'] !== 'pending') {
            throw new BusinessRuleException('La sugerencia ya fue decidida.');
        }
        if ($s['analysis_status'] !== 'pending_review') {
            throw new BusinessRuleException('El análisis ya no admite decisiones.');
        }
        $note = $note !== null ? mb_substr(trim($note), 0, 2000) : null;
        if ($action === 'reject' && ($note === null || $note === '')) {
            throw new ValidationException(['note' => 'Indique el motivo del rechazo.']);
        }

        $payload = json_decode((string) $s['payload'], true) ?: [];
        $newStatus = ['accept' => 'accepted', 'modify' => 'modified', 'reject' => 'rejected'][$action];

        return $this->db->transaction(function () use ($s, $action, $note, $modified, $payload, $newStatus): array {
            $modifiedPayload = null;
            $relationId = null;

            if ($s['suggestion_type'] === 'relationship' && $action !== 'reject') {
                $type = $payload['relation_type'];
                if ($action === 'modify') {
                    $type = (string) ($modified['relation_type'] ?? '');
                    if (!isset(Catalog::RELATION_TYPES[$payload['relation']][$type])) {
                        throw new ValidationException(['relation_type' => 'Seleccione un tipo de relación válido.']);
                    }
                    $modifiedPayload = ['relation_type' => $type];
                }
                try {
                    $relationId = $this->relations->create($payload['relation'], (int) $payload['left_id'], (int) $payload['right_id'], [
                        'relation_type' => $type,
                        'rationale' => trim(($payload['rationale'] ?? '') . ($note ? "\nNota del auditor: {$note}" : '')),
                        'origin' => 'ai_suggested',
                        'status' => $action === 'modify' ? 'modified' : 'accepted',
                        'analysis_id' => (int) $s['analysis_id'],
                    ]);
                } catch (BusinessRuleException $e) {
                    throw new BusinessRuleException('No se pudo aplicar la sugerencia: ' . $e->getMessage());
                }
            }
            if ($s['suggestion_type'] === 'recommendation' && $action === 'modify') {
                $text = trim((string) ($modified['text'] ?? ''));
                if (mb_strlen($text) < 5) {
                    throw new ValidationException(['text' => 'Escriba el texto modificado de la recomendación.']);
                }
                $modifiedPayload = ['text' => mb_substr($text, 0, 2000)];
            }
            if ($relationId !== null) {
                $modifiedPayload = ($modifiedPayload ?? []) + ['relation_id' => $relationId];
            }

            $this->analyses->updateSuggestion((int) $s['id'], [
                'status' => $newStatus,
                'auditor_note' => $note,
                'modified_payload' => $modifiedPayload ? json_encode($modifiedPayload, JSON_UNESCAPED_UNICODE) : null,
                'decided_by' => $this->auth->id(),
                'decided_at' => date('Y-m-d H:i:s'),
            ]);
            $this->analyses->insertReview([
                'analysis_id' => (int) $s['analysis_id'], 'suggestion_id' => (int) $s['id'], 'user_id' => (int) $this->auth->id(),
                'action' => $action, 'element_label' => mb_substr($s['title'], 0, 255),
                'previous_state' => 'pending', 'new_state' => $newStatus, 'comment' => $note,
            ]);
            $this->log->log('ai.suggestion.' . $newStatus, 'suggestion', (int) $s['id'], (int) $s['audit_id'], [
                'analysis_id' => (int) $s['analysis_id'], 'tipo' => $s['suggestion_type'], 'relacion_creada' => $relationId,
                'estado_anterior' => 'pending', 'estado_nuevo' => $newStatus,
            ]);
            return ['status' => $newStatus, 'relation_id' => $relationId];
        });
    }

    public function comment(int $analysisId, string $comment): void
    {
        $a = $this->getAnalysis($analysisId);
        $comment = trim($comment);
        if (mb_strlen($comment) < 3) {
            throw new ValidationException(['comment' => 'Escriba la observación.']);
        }
        $this->analyses->insertReview([
            'analysis_id' => $analysisId, 'user_id' => (int) $this->auth->id(), 'action' => 'comment',
            'element_label' => 'Análisis', 'previous_state' => $a['status'], 'new_state' => $a['status'],
            'comment' => mb_substr($comment, 0, 2000),
        ]);
        $this->log->log('ai.analysis.commented', 'analysis', $analysisId, (int) $a['audit_id']);
    }

    public function markReviewed(int $analysisId, ?string $comment): void
    {
        $a = $this->getAnalysis($analysisId);
        $audit = $this->audits->findActive((int) $a['audit_id']);
        $this->policy->authorizeAuditWritable($audit ?? ['id' => $a['audit_id'], 'status' => 'archived']);
        if ($a['status'] !== 'pending_review') {
            throw new BusinessRuleException('Solo pueden marcarse como revisados los análisis pendientes de revisión.');
        }
        $pending = $this->analyses->pendingSuggestionCount($analysisId);
        if ($pending > 0) {
            throw new BusinessRuleException("Debe decidir las {$pending} sugerencia(s) pendientes antes de marcar el análisis como revisado.");
        }
        $this->analyses->update($analysisId, ['status' => 'reviewed', 'reviewed_by' => $this->auth->id(), 'reviewed_at' => date('Y-m-d H:i:s')]);
        $this->analyses->insertReview([
            'analysis_id' => $analysisId, 'user_id' => (int) $this->auth->id(), 'action' => 'mark_reviewed',
            'element_label' => 'Análisis', 'previous_state' => 'pending_review', 'new_state' => 'reviewed',
            'comment' => $comment ? mb_substr(trim($comment), 0, 2000) : null,
        ]);
        $this->log->log('ai.analysis.reviewed', 'analysis', $analysisId, (int) $a['audit_id'], ['estado_anterior' => 'pending_review', 'estado_nuevo' => 'reviewed']);
    }

    public function recordRerun(int $analysisId, int $newAnalysisId): void
    {
        $a = $this->getAnalysis($analysisId);
        $this->analyses->insertReview([
            'analysis_id' => $analysisId, 'user_id' => (int) $this->auth->id(), 'action' => 'rerun',
            'element_label' => 'Nuevo análisis #' . $newAnalysisId, 'previous_state' => $a['status'], 'new_state' => $a['status'],
        ]);
    }
}
