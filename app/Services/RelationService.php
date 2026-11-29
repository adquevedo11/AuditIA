<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Catalog;
use App\Models\RelationStatus;
use App\Repositories\AuditRepository;
use App\Repositories\CriterionRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RelationRepository;
use App\Repositories\RiskRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;

/**
 * Gestión de relaciones Riesgo↔Criterio, Riesgo↔Evidencia y Evidencia↔Criterio.
 * Garantiza que ambos extremos pertenecen a la misma auditoría y que el usuario
 * tiene acceso a ella. Distingue el origen (manual / sugerida por IA) y el estado.
 */
final class RelationService
{
    public function __construct(
        private RelationRepository $relations,
        private RiskRepository $risks,
        private EvidenceRepository $evidence,
        private CriterionRepository $criteria,
        private AuditRepository $audits,
        private AccessPolicy $policy,
        private Auth $auth,
        private AuditLogService $log,
        private Database $db
    ) {
    }

    /**
     * Crea una relación. Devuelve el ID creado.
     * @param array{relation_type?:string,rationale?:?string,origin?:string,status?:string,analysis_id?:?int} $opts
     */
    public function create(string $table, int $leftId, int $rightId, array $opts = []): int
    {
        if (!isset(RelationRepository::TABLES[$table])) {
            throw new ValidationException(['relation' => 'Tipo de relación no válido.']);
        }
        $auditId = $this->resolveAudit($table, $leftId, $rightId);
        $audit = $this->audits->findActive($auditId);
        $this->policy->authorizeAuditWritable($audit ?? ['id' => $auditId, 'status' => 'archived']);

        $type = $opts['relation_type'] ?? array_key_first(Catalog::RELATION_TYPES[$table]);
        if (!isset(Catalog::RELATION_TYPES[$table][$type])) {
            throw new ValidationException(['relation_type' => 'Tipo de relación no válido.']);
        }
        $existing = $this->relations->findPair($table, $leftId, $rightId);
        if ($existing) {
            throw new BusinessRuleException('La relación ya existe (estado: ' . RelationStatus::label($existing['status']) . ').');
        }
        $origin = $opts['origin'] ?? 'manual';
        $status = $opts['status'] ?? 'accepted';
        $id = $this->relations->insertInto($table, $leftId, $rightId, [
            'relation_type' => $type,
            'origin' => $origin,
            'status' => $status,
            'rationale' => isset($opts['rationale']) ? mb_substr((string) $opts['rationale'], 0, 2000) : null,
            'analysis_id' => $opts['analysis_id'] ?? null,
            'created_by' => (int) $this->auth->id(),
            'reviewed_by' => $origin === 'ai_suggested' ? $this->auth->id() : null,
            'reviewed_at' => $origin === 'ai_suggested' ? date('Y-m-d H:i:s') : null,
        ]);
        $this->log->log('relation.created', $table, $id, $auditId, [
            'izquierda' => $leftId, 'derecha' => $rightId, 'tipo' => $type, 'origen' => $origin, 'estado' => $status,
            'analysis_id' => $opts['analysis_id'] ?? null,
        ]);
        return $id;
    }

    public function changeStatus(string $table, int $id, string $newStatus, ?string $note): array
    {
        $rel = $this->getAccessible($table, $id);
        $from = (string) $rel['status'];
        if (!RelationStatus::canTransition($from, $newStatus)) {
            throw new BusinessRuleException('Transición no permitida: «' . RelationStatus::label($from) . '» → «' . RelationStatus::label($newStatus) . '».');
        }
        if (in_array($newStatus, ['validated', 'rejected'], true) && !$this->auth->can('relations.validate')) {
            throw new ForbiddenException('No tiene permiso para validar o rechazar relaciones.');
        }
        $this->relations->updateIn($table, $id, [
            'status' => $newStatus,
            'reviewed_by' => $this->auth->id(),
            'reviewed_at' => date('Y-m-d H:i:s'),
        ]);
        $this->log->log('relation.status_changed', $table, $id, (int) $rel['audit_id'], [
            'estado_anterior' => $from, 'estado_nuevo' => $newStatus, 'comentario' => $note,
        ]);
        return $rel;
    }

    public function delete(string $table, int $id): array
    {
        $rel = $this->getAccessible($table, $id);
        if ($rel['status'] === 'validated') {
            throw new BusinessRuleException('Una relación validada no puede eliminarse; cambie primero su estado.');
        }
        $this->relations->deleteFrom($table, $id);
        $this->log->log('relation.deleted', $table, $id, (int) $rel['audit_id'], [
            'estado' => $rel['status'], 'origen' => $rel['origin'],
        ]);
        return $rel;
    }

    private function getAccessible(string $table, int $id): array
    {
        if (!isset(RelationRepository::TABLES[$table])) {
            throw new NotFoundException();
        }
        $rel = $this->relations->findInTable($table, $id);
        if (!$rel) {
            throw new NotFoundException();
        }
        $audit = $this->audits->findActive((int) $rel['audit_id']);
        $this->policy->authorizeAuditWritable($audit ?? ['id' => $rel['audit_id'], 'status' => 'archived']);
        return $rel;
    }

    /** Verifica existencia de ambos extremos y que pertenezcan a la misma auditoría. */
    private function resolveAudit(string $table, int $leftId, int $rightId): int
    {
        [, $leftType, , $rightType] = RelationRepository::TABLES[$table];
        $left = $leftType === 'risk' ? $this->risks->findWithDetails($leftId) : $this->evidence->findWithDetails($leftId);
        if (!$left) {
            throw new ValidationException(['relation' => 'El elemento de origen no existe.']);
        }
        $auditId = (int) $left['audit_id'];
        if ($rightType === 'criterion') {
            if (!$this->criteria->findWithSource($rightId)) {
                throw new ValidationException(['relation' => 'El criterio no existe.']);
            }
        } else {
            $right = $this->evidence->findWithDetails($rightId);
            if (!$right || (int) $right['audit_id'] !== $auditId) {
                throw new ValidationException(['relation' => 'La evidencia no pertenece a la misma auditoría.']);
            }
        }
        return $auditId;
    }
}
