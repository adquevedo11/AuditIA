<?php

declare(strict_types=1);

namespace App\Repositories;

/** Acceso de solo inserción/lectura al registro de trazabilidad. */
final class ActivityLogRepository extends BaseRepository
{
    protected string $table = 'activity_logs';
    protected array $fillable = ['user_id', 'action', 'entity_type', 'entity_id', 'audit_id', 'result', 'ip_address', 'user_agent', 'metadata', 'prev_hash', 'hash', 'created_at'];

    /** Último hash con bloqueo para serializar la cadena. */
    public function lastHashForUpdate(): string
    {
        $hash = $this->db->scalar('SELECT hash FROM activity_logs ORDER BY id DESC LIMIT 1 FOR UPDATE');
        return $hash ? (string) $hash : str_repeat('0', 64);
    }

    /**
     * @param array<string,mixed> $filters
     * @param int[]|null $auditIds null = sin restricción (administrador)
     */
    public function search(array $filters, ?array $auditIds, int $page, int $perPage): array
    {
        [$where, $params] = $this->where($filters, $auditIds);
        $select = "SELECT l.*, u.name AS user_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id {$where} ORDER BY l.id DESC";
        $count = "SELECT COUNT(*) FROM activity_logs l {$where}";
        return $this->paginate($select, $count, $params, $page, $perPage);
    }

    /** @param int[]|null $auditIds */
    public function recent(int $limit, ?array $auditIds = null, ?int $auditId = null, ?int $viewerId = null): array
    {
        [$where, $params] = $this->where(['audit_id' => $auditId, 'viewer_id' => $viewerId], $auditIds);
        return $this->db->select(
            "SELECT l.*, u.name AS user_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id {$where} ORDER BY l.id DESC LIMIT " . (int) $limit,
            $params
        );
    }

    /**
     * Eventos por día en los últimos $days días (serie completa, con ceros).
     * @param int[]|null $auditIds
     * @return array<string,int> fecha (Y-m-d) => eventos
     */
    public function dailyCounts(int $days, ?array $auditIds, ?int $viewerId): array
    {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        [$where, $params] = $this->where(['date_from' => $from, 'viewer_id' => $viewerId], $auditIds);
        $rows = $this->db->select("SELECT DATE(l.created_at) AS d, COUNT(*) AS n FROM activity_logs l {$where} GROUP BY DATE(l.created_at)", $params);
        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $series[date('Y-m-d', strtotime("-{$i} days"))] = 0;
        }
        foreach ($rows as $r) {
            if (isset($series[$r['d']])) {
                $series[$r['d']] = (int) $r['n'];
            }
        }
        return $series;
    }

    public function forEntity(string $entityType, int $entityId, int $limit = 50): array
    {
        return $this->db->select(
            'SELECT l.*, u.name AS user_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
             WHERE l.entity_type = ? AND l.entity_id = ? ORDER BY l.id DESC LIMIT ' . (int) $limit,
            [$entityType, $entityId]
        );
    }

    public function distinctActions(): array
    {
        return array_column($this->db->select('SELECT DISTINCT action FROM activity_logs ORDER BY action'), 'action');
    }

    /** Lectura secuencial por lotes para verificar la cadena de hashes. */
    public function chunkFrom(int $afterId, int $size): array
    {
        return $this->db->select('SELECT * FROM activity_logs WHERE id > ? ORDER BY id ASC LIMIT ' . (int) $size, [$afterId]);
    }

    /** @param int[]|null $auditIds */
    private function where(array $filters, ?array $auditIds): array
    {
        $clauses = [];
        $params = [];
        if ($auditIds !== null) {
            // Usuarios no administradores: solo eventos propios o de auditorías a las que tienen acceso.
            $clauses[] = $auditIds
                ? '(l.audit_id IN (' . $this->placeholders($auditIds) . ') OR l.user_id = ?)'
                : 'l.user_id = ?';
            array_push($params, ...$auditIds);
            $params[] = (int) ($filters['viewer_id'] ?? 0);
        }
        if (!empty($filters['audit_id'])) {
            $clauses[] = 'l.audit_id = ?';
            $params[] = (int) $filters['audit_id'];
        }
        if (!empty($filters['user_id'])) {
            $clauses[] = 'l.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['action'])) {
            $clauses[] = 'l.action = ?';
            $params[] = (string) $filters['action'];
        }
        if (!empty($filters['entity_type'])) {
            $clauses[] = 'l.entity_type = ?';
            $params[] = (string) $filters['entity_type'];
        }
        if (!empty($filters['result'])) {
            $clauses[] = 'l.result = ?';
            $params[] = (string) $filters['result'];
        }
        if (!empty($filters['date_from'])) {
            $clauses[] = 'l.created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $clauses[] = 'l.created_at <= ?';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }
}
