<?php

declare(strict_types=1);

namespace App\Repositories;

/** Catálogo de organizaciones auditadas. */
final class OrganizationRepository extends BaseRepository
{
    protected string $table = 'organizations';
    protected array $fillable = ['name', 'identifier', 'sector', 'country', 'city', 'contact_name', 'contact_email', 'description', 'status', 'is_demo', 'created_by'];

    /**
     * Listado con conteos restringidos a las auditorías visibles por el usuario.
     * @param int[]|null $auditIds
     */
    public function search(array $f, ?array $auditIds, int $page, int $perPage): array
    {
        $clauses = [];
        $params = [];
        $visible = '';
        $visibleParams = [];
        if ($auditIds !== null) {
            $visible = $auditIds ? ' AND a.id IN (' . $this->placeholders($auditIds) . ')' : ' AND 1 = 0';
            $visibleParams = $auditIds;
        }
        if (!empty($f['q'])) {
            $clauses[] = '(o.name LIKE ? OR o.identifier LIKE ? OR o.sector LIKE ?)';
            $like = $this->like((string) $f['q']);
            array_push($params, $like, $like, $like);
        }
        if (!empty($f['status'])) {
            $clauses[] = 'o.status = ?';
            $params[] = $f['status'];
        }
        $where = $this->whereSql($clauses);
        $select = "SELECT o.*,
                (SELECT COUNT(*) FROM audits a WHERE a.organization_id = o.id AND a.deleted_at IS NULL{$visible}) AS audits_count,
                (SELECT COUNT(*) FROM audits a WHERE a.organization_id = o.id AND a.deleted_at IS NULL AND a.status IN ('planning','in_progress','in_review'){$visible}) AS active_count,
                (SELECT COUNT(*) FROM risks r JOIN audits a ON a.id = r.audit_id JOIN risk_levels l ON l.id = r.risk_level_id
                    WHERE a.organization_id = o.id AND r.deleted_at IS NULL AND l.code IN ('high','critical'){$visible}) AS high_risks
            FROM organizations o{$where} ORDER BY o.status, o.name";
        // Los parámetros de visibilidad aparecen tres veces en las subconsultas
        $selectParams = array_merge($visibleParams, $visibleParams, $visibleParams, $params);
        $total = (int) $this->db->scalar("SELECT COUNT(*) FROM organizations o{$where}", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $items = $this->db->select($select . ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage), $selectParams);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages];
    }

    public function activeOptions(): array
    {
        return $this->db->select("SELECT id, name, sector FROM organizations WHERE status = 'active' ORDER BY name");
    }

    public function findActive(int $id): ?array
    {
        return $this->db->first("SELECT * FROM organizations WHERE id = ? AND status = 'active'", [$id]);
    }

    public function findByName(string $name): ?array
    {
        return $this->db->first('SELECT * FROM organizations WHERE name = ?', [$name]);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM organizations WHERE name = ? AND id <> ?', [$name, $exceptId ?? 0]);
    }

    public function identifierExists(string $identifier, ?int $exceptId = null): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM organizations WHERE identifier = ? AND id <> ?', [$identifier, $exceptId ?? 0]);
    }

    /** @param int[]|null $auditIds */
    public function audits(int $orgId, ?array $auditIds): array
    {
        $clauses = ['a.organization_id = ?', 'a.deleted_at IS NULL'];
        $params = [$orgId];
        $this->scope('a.id', $auditIds, $clauses, $params);
        return $this->db->select(
            'SELECT a.*, u.name AS responsible_name FROM audits a JOIN users u ON u.id = a.responsible_id' . $this->whereSql($clauses) . ' ORDER BY a.start_date DESC',
            $params
        );
    }

    /** Riesgos por nivel en las auditorías visibles de la organización. @param int[]|null $auditIds */
    public function riskLevels(int $orgId, ?array $auditIds): array
    {
        $clauses = ['a.organization_id = ?', 'r.deleted_at IS NULL', 'a.deleted_at IS NULL'];
        $params = [$orgId];
        $this->scope('a.id', $auditIds, $clauses, $params);
        return $this->db->select(
            'SELECT l.code, l.label, l.color, COUNT(r.id) AS n FROM risk_levels l
             LEFT JOIN (risks r JOIN audits a ON a.id = r.audit_id AND ' . implode(' AND ', $clauses) . ') ON r.risk_level_id = l.id
             GROUP BY l.id, l.code, l.label, l.color, l.sort_order ORDER BY l.sort_order',
            $params
        );
    }

    public function totalAudits(int $orgId): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM audits WHERE organization_id = ? AND deleted_at IS NULL', [$orgId]);
    }
}
