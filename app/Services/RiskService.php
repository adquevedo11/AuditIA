<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Catalog;
use App\Models\RiskStatus;
use App\Repositories\AuditRepository;
use App\Repositories\RiskRepository;
use App\Repositories\UserRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;
use App\Validators\Validator;

/** Casos de uso del módulo de riesgos. */
final class RiskService
{
    public const LABELS = [
        'audit_id' => 'Auditoría', 'code' => 'Código', 'name' => 'Nombre', 'description' => 'Descripción',
        'category' => 'Categoría', 'asset_process' => 'Activo o proceso', 'threat' => 'Amenaza',
        'vulnerability' => 'Vulnerabilidad', 'consequence' => 'Consecuencia', 'probability' => 'Probabilidad',
        'impact' => 'Impacto', 'treatment' => 'Tratamiento', 'treatment_plan' => 'Plan de tratamiento',
        'responsible_id' => 'Responsable', 'risk_owner' => 'Propietario del riesgo', 'identified_at' => 'Fecha de identificación',
        'observations' => 'Observaciones',
    ];

    public function __construct(
        private RiskRepository $risks,
        private AuditRepository $audits,
        private UserRepository $users,
        private RiskMatrixService $matrix,
        private AccessPolicy $policy,
        private Auth $auth,
        private AuditLogService $log
    ) {
    }

    private function rules(): array
    {
        return [
            'code' => 'required|string|max:40|regex:/^[A-Za-z0-9][A-Za-z0-9._\-]*$/',
            'name' => 'required|string|min:3|max:200',
            'description' => 'nullable|string|max:5000',
            'category' => 'required|string|max:80',
            'asset_process' => 'nullable|string|max:200',
            'threat' => 'nullable|string|max:3000',
            'vulnerability' => 'nullable|string|max:3000',
            'consequence' => 'nullable|string|max:3000',
            'probability' => 'required|integer|min:1|max:5',
            'impact' => 'required|integer|min:1|max:5',
            'treatment' => 'required|in:' . implode(',', Catalog::keys(Catalog::TREATMENTS)),
            'treatment_plan' => 'nullable|string|max:5000',
            'responsible_id' => 'nullable|integer|min:1',
            'risk_owner' => 'nullable|string|max:150',
            'identified_at' => 'required|date',
            'observations' => 'nullable|string|max:5000',
        ];
    }

    public function getAccessible(int $id): array
    {
        $risk = $this->risks->findWithDetails($id);
        if (!$risk) {
            throw new NotFoundException();
        }
        $this->policy->authorizeAudit((int) $risk['audit_id']);
        return $risk;
    }

    public function create(array $input): int
    {
        $auditId = (int) ($input['audit_id'] ?? 0);
        $audit = $this->audits->findActive($auditId);
        if (!$audit) {
            throw new ValidationException(['audit_id' => 'Seleccione una auditoría válida.']);
        }
        $this->policy->authorizeAuditWritable($audit);
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertRules($auditId, $data);

        $eval = $this->matrix->evaluate((int) $data['probability'], (int) $data['impact']);
        $id = $this->risks->insert($this->payload($data, $eval) + [
            'audit_id' => $auditId,
            'status' => 'identified',
            'created_by' => (int) $this->auth->id(),
        ]);
        $this->log->log('risk.created', 'risk', $id, $auditId, [
            'code' => $data['code'], 'score' => $eval['score'], 'nivel' => $eval['level']['code'],
        ]);
        return $id;
    }

    public function update(int $id, array $input): void
    {
        $risk = $this->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $risk['audit_id'], 'status' => $risk['audit_status']]);
        if ($risk['status'] === 'closed') {
            throw new BusinessRuleException('Un riesgo cerrado no puede modificarse. Reábralo primero (pendiente de revisión).');
        }
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertRules((int) $risk['audit_id'], $data, $id);
        $eval = $this->matrix->evaluate((int) $data['probability'], (int) $data['impact']);
        $payload = $this->payload($data, $eval);
        $this->risks->update($id, $payload);

        $changed = [];
        foreach ($payload as $k => $v) {
            if ((string) ($risk[$k] ?? '') !== (string) $v) {
                $changed[] = $k;
            }
        }
        $meta = ['campos' => $changed];
        if ((int) $risk['score'] !== $eval['score']) {
            $meta['reevaluacion'] = ['de' => (int) $risk['score'], 'a' => $eval['score']];
        }
        $this->log->log('risk.updated', 'risk', $id, (int) $risk['audit_id'], $meta);
    }

    public function changeStatus(int $id, string $newStatus, ?string $comment): void
    {
        $risk = $this->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $risk['audit_id'], 'status' => $risk['audit_status']]);
        $from = (string) $risk['status'];
        if (!RiskStatus::exists($newStatus) || !RiskStatus::canTransition($from, $newStatus)) {
            throw new BusinessRuleException('Transición no permitida: «' . RiskStatus::label($from) . '» → «' . RiskStatus::label($newStatus) . '».');
        }
        if (RiskStatus::requiresValidationPermission($newStatus) && !$this->auth->can('risks.validate')) {
            throw new ForbiddenException('Solo un usuario con permiso de validación puede validar o cerrar riesgos.');
        }
        if ($newStatus === 'closed' && $risk['treatment'] === 'pending') {
            throw new BusinessRuleException('No se puede cerrar un riesgo sin tratamiento definido.');
        }
        $this->risks->update($id, ['status' => $newStatus]);
        $this->log->log('risk.status_changed', 'risk', $id, (int) $risk['audit_id'], [
            'estado_anterior' => $from, 'estado_nuevo' => $newStatus, 'comentario' => $comment,
        ]);
    }

    /** Eliminación lógica: el registro se conserva para trazabilidad. */
    public function delete(int $id): void
    {
        $risk = $this->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $risk['audit_id'], 'status' => $risk['audit_status']]);
        if (in_array($risk['status'], ['validated', 'closed'], true)) {
            throw new BusinessRuleException('No se puede eliminar un riesgo validado o cerrado.');
        }
        $this->risks->update($id, ['deleted_at' => date('Y-m-d H:i:s')]);
        $this->log->log('risk.deleted', 'risk', $id, (int) $risk['audit_id'], ['code' => $risk['code'], 'tipo' => 'eliminacion_logica']);
    }

    private function assertRules(int $auditId, array $data, ?int $exceptId = null): void
    {
        if ($this->risks->codeExists($auditId, $data['code'], $exceptId)) {
            throw new ValidationException(['code' => 'Ya existe un riesgo con ese código en la auditoría.']);
        }
        if ($data['responsible_id'] && !$this->users->isActive((int) $data['responsible_id'])) {
            throw new ValidationException(['responsible_id' => 'El responsable no es un usuario activo.']);
        }
    }

    private function payload(array $d, array $eval): array
    {
        return [
            'code' => strtoupper($d['code']), 'name' => $d['name'], 'description' => $d['description'],
            'category' => $d['category'], 'asset_process' => $d['asset_process'], 'threat' => $d['threat'],
            'vulnerability' => $d['vulnerability'], 'consequence' => $d['consequence'],
            'probability' => (int) $d['probability'], 'impact' => (int) $d['impact'],
            'score' => $eval['score'], 'risk_level_id' => (int) $eval['level']['id'],
            'treatment' => $d['treatment'], 'treatment_plan' => $d['treatment_plan'],
            'responsible_id' => $d['responsible_id'] ?: null, 'risk_owner' => $d['risk_owner'],
            'identified_at' => $d['identified_at'], 'observations' => $d['observations'],
        ];
    }
}
