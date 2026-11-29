<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Database;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\AuditStatus;

/**
 * Autorización a nivel de recurso (protección contra IDOR).
 * Un usuario accede a una auditoría si es administrador, responsable,
 * creador o miembro asignado. Los recursos hijos (riesgos, evidencias,
 * análisis) heredan el acceso de su auditoría.
 */
final class AccessPolicy
{
    /** @var array<int,bool> */
    private array $cache = [];

    public function __construct(private Auth $auth, private Database $db)
    {
    }

    public function canAccessAudit(int $auditId): bool
    {
        $userId = $this->auth->id();
        if ($userId === null) {
            return false;
        }
        $key = $userId . ':' . $auditId;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        if ($this->auth->isAdmin()) {
            return $this->cache[$key] = true;
        }
        $allowed = (bool) $this->db->scalar(
            'SELECT 1 FROM audits a
             WHERE a.id = ? AND a.deleted_at IS NULL
               AND (a.responsible_id = ? OR a.created_by = ?
                    OR EXISTS (SELECT 1 FROM audit_members m WHERE m.audit_id = a.id AND m.user_id = ?))',
            [$auditId, $userId, $userId, $userId]
        );
        return $this->cache[$key] = $allowed;
    }

    /**
     * Lanza 404 (no 403) cuando no hay acceso, para no revelar la existencia del recurso.
     */
    public function authorizeAudit(int $auditId): void
    {
        if (!$this->canAccessAudit($auditId)) {
            throw new NotFoundException();
        }
    }

    /** Exige que la auditoría admita modificaciones (no finalizada/archivada). */
    public function authorizeAuditWritable(array $audit): void
    {
        $this->authorizeAudit((int) $audit['id']);
        if (!AuditStatus::isEditable((string) $audit['status'])) {
            throw new ForbiddenException('La auditoría está ' . mb_strtolower(AuditStatus::label($audit['status'])) . ' y no admite modificaciones.');
        }
    }

    public function authorizePermission(string $permission): void
    {
        if (!$this->auth->can($permission)) {
            throw new ForbiddenException();
        }
    }

    /**
     * IDs de auditorías accesibles por el usuario. null = todas (administrador).
     * @return int[]|null
     */
    public function accessibleAuditIds(): ?array
    {
        if ($this->auth->isAdmin()) {
            return null;
        }
        $userId = (int) $this->auth->id();
        $rows = $this->db->select(
            'SELECT a.id FROM audits a
             WHERE a.deleted_at IS NULL AND (a.responsible_id = ? OR a.created_by = ?
                   OR EXISTS (SELECT 1 FROM audit_members m WHERE m.audit_id = a.id AND m.user_id = ?))',
            [$userId, $userId, $userId]
        );
        return array_map('intval', array_column($rows, 'id'));
    }
}
