<?php

declare(strict_types=1);

namespace App\Repositories;

final class EvidenceRepository extends BaseRepository
{
    protected string $table = 'evidence';
    protected array $fillable = [
        'audit_id', 'code', 'name', 'description', 'evidence_type', 'source_origin', 'obtained_at', 'responsible_id',
        'storage_name', 'original_name', 'mime_type', 'file_size', 'file_hash', 'external_url', 'text_content',
        'extracted_text', 'extraction_status', 'extraction_method', 'classification', 'status', 'observations', 'is_demo', 'created_by', 'deleted_at',
    ];

    /** Columnas de listado: nunca se cargan los textos completos en tablas. */
    private const LIST_SELECT = 'SELECT e.id, e.audit_id, e.code, e.name, e.evidence_type, e.source_origin, e.obtained_at,
            e.original_name, e.mime_type, e.file_size, e.external_url, e.classification, e.status, e.extraction_status,
            e.created_at, e.updated_at, a.code AS audit_code, a.name AS audit_name, u.name AS responsible_name
        FROM evidence e JOIN audits a ON a.id = e.audit_id LEFT JOIN users u ON u.id = e.responsible_id';

    private const SORTS = [
        'code' => 'e.code', 'name' => 'e.name', 'type' => 'e.evidence_type', 'status' => 'e.status',
        'obtained' => 'e.obtained_at', 'audit' => 'a.code', 'created' => 'e.created_at',
    ];

    /** @param int[]|null $auditIds */
    public function search(array $f, ?array $auditIds, int $page, int $perPage): array
    {
        $clauses = ['e.deleted_at IS NULL', 'a.deleted_at IS NULL'];
        $params = [];
        $this->scope('e.audit_id', $auditIds, $clauses, $params);
        foreach (['audit_id' => 'e.audit_id', 'status' => 'e.status', 'type' => 'e.evidence_type', 'classification' => 'e.classification'] as $key => $col) {
            if (!empty($f[$key])) {
                $clauses[] = "{$col} = ?";
                $params[] = $f[$key];
            }
        }
        if (!empty($f['q'])) {
            $clauses[] = '(e.name LIKE ? OR e.code LIKE ? OR e.original_name LIKE ? OR e.source_origin LIKE ?)';
            $like = $this->like((string) $f['q']);
            array_push($params, $like, $like, $like, $like);
        }
        $where = $this->whereSql($clauses);
        $order = $this->orderBy($f['sort'] ?? null, $f['dir'] ?? null, self::SORTS, 'e.created_at');
        $count = "SELECT COUNT(*) FROM evidence e JOIN audits a ON a.id = e.audit_id {$where}";
        return $this->paginate(self::LIST_SELECT . " {$where}{$order}", $count, $params, $page, $perPage);
    }

    public function findWithDetails(int $id): ?array
    {
        return $this->db->first(
            'SELECT e.*, a.code AS audit_code, a.name AS audit_name, a.status AS audit_status,
                    u.name AS responsible_name, c.name AS creator_name
             FROM evidence e JOIN audits a ON a.id = e.audit_id
             LEFT JOIN users u ON u.id = e.responsible_id JOIN users c ON c.id = e.created_by
             WHERE e.id = ? AND e.deleted_at IS NULL',
            [$id]
        );
    }

    public function forAudit(int $auditId): array
    {
        return $this->db->select(self::LIST_SELECT . ' WHERE e.audit_id = ? AND e.deleted_at IS NULL ORDER BY e.code', [$auditId]);
    }

    /** Evidencias con texto disponible para correlación (texto truncado). */
    public function textsForAudit(int $auditId, int $maxChars): array
    {
        return $this->db->select(
            'SELECT id, code, name, description, evidence_type, LEFT(COALESCE(extracted_text, text_content, \'\'), ' . (int) $maxChars . ') AS body
             FROM evidence WHERE audit_id = ? AND deleted_at IS NULL AND status <> \'archived\' ORDER BY code',
            [$auditId]
        );
    }

    public function codeExists(int $auditId, string $code, ?int $exceptId = null): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM evidence WHERE audit_id = ? AND code = ? AND id <> ?', [$auditId, $code, $exceptId ?? 0]);
    }

    public function nextCode(int $auditId): string
    {
        $n = (int) $this->db->scalar('SELECT COUNT(*) FROM evidence WHERE audit_id = ?', [$auditId]) + 1;
        do {
            $code = 'EV-' . str_pad((string) $n++, 3, '0', STR_PAD_LEFT);
        } while ($this->codeExists($auditId, $code));
        return $code;
    }

    /** @param int[]|null $auditIds */
    public function countByType(?array $auditIds): array
    {
        $clauses = ['deleted_at IS NULL'];
        $params = [];
        $this->scope('audit_id', $auditIds, $clauses, $params);
        $rows = $this->db->select('SELECT evidence_type, COUNT(*) AS n FROM evidence' . $this->whereSql($clauses) . ' GROUP BY evidence_type ORDER BY n DESC', $params);
        return array_column($rows, 'n', 'evidence_type');
    }

    /** @param int[]|null $auditIds */
    public function countByStatus(?array $auditIds, ?int $auditId = null): array
    {
        $clauses = ['deleted_at IS NULL'];
        $params = [];
        $this->scope('audit_id', $auditIds, $clauses, $params);
        if ($auditId) {
            $clauses[] = 'audit_id = ?';
            $params[] = $auditId;
        }
        $rows = $this->db->select('SELECT status, COUNT(*) AS n FROM evidence' . $this->whereSql($clauses) . ' GROUP BY status', $params);
        return array_column($rows, 'n', 'status');
    }

    public function optionsForAudit(int $auditId): array
    {
        return $this->db->select("SELECT id, code, name FROM evidence WHERE audit_id = ? AND deleted_at IS NULL AND status <> 'archived' ORDER BY code", [$auditId]);
    }
}
