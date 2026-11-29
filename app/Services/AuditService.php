<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AuditStatus;
use App\Models\Catalog;
use App\Repositories\AuditRepository;
use App\Repositories\CriterionRepository;
use App\Repositories\UserRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;
use App\Validators\Validator;

/** Casos de uso del módulo de auditorías. */
final class AuditService
{
    public const LABELS = [
        'code' => 'Código', 'name' => 'Nombre', 'description' => 'Descripción', 'auditee_organization' => 'Organización auditada', 'organization_id' => 'Organización auditada',
        'objective' => 'Objetivo', 'scope' => 'Alcance', 'audit_type' => 'Tipo de auditoría', 'start_date' => 'Fecha de inicio',
        'end_date' => 'Fecha de finalización', 'responsible_id' => 'Responsable', 'status' => 'Estado',
        'reference_notes' => 'Criterios de referencia (notas)', 'observations' => 'Observaciones',
        'criteria_ids' => 'Criterios de referencia', 'member_ids' => 'Equipo auditor',
    ];

    public function __construct(
        private AuditRepository $audits,
        private UserRepository $users,
        private CriterionRepository $criteria,
        private AccessPolicy $policy,
        private Auth $auth,
        private AuditLogService $log,
        private Database $db,
        private OrganizationService $organizations
    ) {
    }

    public function rules(): array
    {
        return [
            'code' => 'required|string|max:40|regex:/^[A-Za-z0-9][A-Za-z0-9._\-]*$/',
            'name' => 'required|string|min:3|max:200',
            'description' => 'nullable|string|max:5000',
            'auditee_organization' => 'nullable|string|max:200',
            'organization_id' => 'nullable|integer|min:1',
            'objective' => 'nullable|string|max:5000',
            'scope' => 'nullable|string|max:5000',
            'audit_type' => 'required|in:' . implode(',', Catalog::keys(Catalog::AUDIT_TYPES)),
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'responsible_id' => 'required|integer|min:1',
            'reference_notes' => 'nullable|string|max:3000',
            'observations' => 'nullable|string|max:5000',
            'criteria_ids' => 'nullable|array|max:200',
            'member_ids' => 'nullable|array|max:50',
        ];
    }

    /** Obtiene una auditoría verificando el acceso del usuario (anti-IDOR). */
    public function getAccessible(int $id): array
    {
        $audit = $this->audits->findWithDetails($id);
        if (!$audit) {
            throw new NotFoundException();
        }
        $this->policy->authorizeAudit($id);
        return $audit;
    }

    public function create(array $input): int
    {
        $data = Validator::validate($input, $this->rules() + ['status' => 'nullable|in:planning,in_progress'], self::LABELS);
        $data = $this->withOrganization($data);
        $this->assertBusinessRules($data);

        return $this->db->transaction(function () use ($data): int {
            $userId = (int) $this->auth->id();
            $id = $this->audits->insert($this->payload($data) + [
                'status' => $data['status'] ?? AuditStatus::PLANNING,
                'created_by' => $userId,
            ]);
            $this->syncCriteria($id, $data['criteria_ids'] ?? [], $userId);
            $this->syncMembers($id, (int) $data['responsible_id'], $data['member_ids'] ?? [], $userId);
            $this->log->log('audit.created', 'audit', $id, $id, ['code' => $data['code'], 'name' => $data['name']]);
            return $id;
        });
    }

    public function update(int $id, array $input): void
    {
        $audit = $this->getAccessible($id);
        $this->policy->authorizeAuditWritable($audit);
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $data = $this->withOrganization($data);
        $this->assertBusinessRules($data, $id);

        $this->db->transaction(function () use ($id, $data, $audit): void {
            $userId = (int) $this->auth->id();
            $payload = $this->payload($data);
            $this->audits->update($id, $payload);
            $this->syncCriteria($id, $data['criteria_ids'] ?? [], $userId);
            $this->syncMembers($id, (int) $data['responsible_id'], $data['member_ids'] ?? [], $userId);
            $changed = [];
            foreach ($payload as $k => $v) {
                if ((string) ($audit[$k] ?? '') !== (string) $v) {
                    $changed[] = $k;
                }
            }
            $this->log->log('audit.updated', 'audit', $id, $id, ['campos' => $changed]);
        });
    }

    public function changeStatus(int $id, string $newStatus, ?string $comment): void
    {
        $audit = $this->getAccessible($id);
        $from = (string) $audit['status'];
        if (!AuditStatus::exists($newStatus) || !AuditStatus::canTransition($from, $newStatus)) {
            throw new BusinessRuleException('No se permite cambiar la auditoría de «' . AuditStatus::label($from) . '» a «' . AuditStatus::label($newStatus) . '».');
        }
        // Regla: no se puede finalizar con análisis de IA sin revisión humana.
        if ($newStatus === AuditStatus::COMPLETED) {
            $pending = (int) $this->db->scalar("SELECT COUNT(*) FROM ai_analyses WHERE audit_id = ? AND status = 'pending_review'", [$id]);
            if ($pending > 0) {
                throw new BusinessRuleException("No se puede finalizar: hay {$pending} análisis de IA pendientes de revisión por el auditor.");
            }
        }
        $this->audits->update($id, ['status' => $newStatus]);
        $this->log->log('audit.status_changed', 'audit', $id, $id, [
            'estado_anterior' => $from, 'estado_nuevo' => $newStatus, 'comentario' => $comment,
        ]);
    }

    public function attachCriterion(int $auditId, int $criterionId): void
    {
        $audit = $this->getAccessible($auditId);
        $this->policy->authorizeAuditWritable($audit);
        if (!$this->criteria->findWithSource($criterionId)) {
            throw new NotFoundException('El criterio no existe.');
        }
        if (!$this->audits->attachCriterion($auditId, $criterionId, (int) $this->auth->id())) {
            throw new BusinessRuleException('El criterio ya está asociado a la auditoría.');
        }
        $this->log->log('audit.criterion_attached', 'audit', $auditId, $auditId, ['criterion_id' => $criterionId]);
    }

    public function detachCriterion(int $auditId, int $criterionId): void
    {
        $audit = $this->getAccessible($auditId);
        $this->policy->authorizeAuditWritable($audit);
        if ($this->audits->detachCriterion($auditId, $criterionId)) {
            $this->log->log('audit.criterion_detached', 'audit', $auditId, $auditId, ['criterion_id' => $criterionId]);
        }
    }

    /** Resuelve la organización del catálogo y guarda su nombre como instantánea histórica. */
    private function withOrganization(array $data): array
    {
        $org = $this->organizations->resolveForAudit($data['organization_id'] ?? null, $data['auditee_organization'] ?? null);
        $data['organization_id'] = $org['id'];
        $data['auditee_organization'] = $org['name'];
        return $data;
    }

    private function assertBusinessRules(array $data, ?int $exceptId = null): void
    {
        if ($this->audits->codeExists($data['code'], $exceptId)) {
            throw new ValidationException(['code' => 'Ya existe una auditoría con ese código.']);
        }
        if (!$this->users->isActive((int) $data['responsible_id'])) {
            throw new ValidationException(['responsible_id' => 'El responsable seleccionado no es un usuario activo.']);
        }
        foreach ($data['member_ids'] ?? [] as $memberId) {
            if (!ctype_digit((string) $memberId) || !$this->users->isActive((int) $memberId)) {
                throw new ValidationException(['member_ids' => 'El equipo contiene usuarios no válidos.']);
            }
        }
        $ids = array_map('intval', array_filter($data['criteria_ids'] ?? [], 'ctype_digit'));
        if (count($this->criteria->findMany($ids)) !== count(array_unique($ids))) {
            throw new ValidationException(['criteria_ids' => 'Uno o más criterios seleccionados no existen.']);
        }
    }

    private function payload(array $d): array
    {
        return [
            'code' => strtoupper($d['code']), 'name' => $d['name'], 'description' => $d['description'],
            'auditee_organization' => $d['auditee_organization'], 'organization_id' => $d['organization_id'], 'objective' => $d['objective'], 'scope' => $d['scope'],
            'audit_type' => $d['audit_type'], 'start_date' => $d['start_date'], 'end_date' => $d['end_date'],
            'responsible_id' => (int) $d['responsible_id'], 'reference_notes' => $d['reference_notes'],
            'observations' => $d['observations'],
        ];
    }

    private function syncCriteria(int $auditId, array $criteriaIds, int $userId): void
    {
        $wanted = array_unique(array_map('intval', $criteriaIds));
        $current = $this->audits->criterionIds($auditId);
        foreach (array_diff($current, $wanted) as $cid) {
            $this->audits->detachCriterion($auditId, $cid);
        }
        foreach (array_diff($wanted, $current) as $cid) {
            $this->audits->attachCriterion($auditId, $cid, $userId);
        }
    }

    /** El responsable siempre forma parte del equipo como auditor líder. */
    private function syncMembers(int $auditId, int $responsibleId, array $memberIds, int $userId): void
    {
        $members = [$responsibleId => 'lead'];
        foreach ($memberIds as $mid) {
            $mid = (int) $mid;
            if ($mid !== $responsibleId) {
                $user = $this->users->findActiveWithRole($mid);
                $members[$mid] = ($user['role_slug'] ?? '') === 'reviewer' ? 'reviewer' : 'auditor';
            }
        }
        $this->audits->syncMembers($auditId, $members, $userId);
    }
}
