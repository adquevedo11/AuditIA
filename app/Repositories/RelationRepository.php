<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;

/**
 * Interfaz común sobre las tres tablas de enlace con integridad referencial:
 * risk_criteria, risk_evidence y evidence_criteria.
 * El nombre de la tabla se valida contra una lista blanca fija.
 */
final class RelationRepository extends BaseRepository
{
    /** tabla => [columna izquierda, tipo izq., columna derecha, tipo der.] */
    public const TABLES = [
        'risk_criteria' => ['risk_id', 'risk', 'criterion_id', 'criterion'],
        'risk_evidence' => ['risk_id', 'risk', 'evidence_id', 'evidence'],
        'evidence_criteria' => ['evidence_id', 'evidence', 'criterion_id', 'criterion'],
    ];

    private const COLUMNS = ['relation_type', 'origin', 'status', 'rationale', 'analysis_id', 'created_by', 'reviewed_by', 'reviewed_at'];

    public static function assertTable(string $table): void
    {
        if (!isset(self::TABLES[$table])) {
            throw new InvalidArgumentException('Tipo de relación no válido.');
        }
    }

    /** Resuelve la auditoría propietaria a través del lado izquierdo (riesgo o evidencia). */
    public function findInTable(string $table, int $id): ?array
    {
        self::assertTable($table);
        [$left, $leftType] = self::TABLES[$table];
        $join = $leftType === 'risk' ? 'JOIN risks x ON x.id = t.risk_id' : 'JOIN evidence x ON x.id = t.evidence_id';
        $row = $this->db->first("SELECT t.*, x.audit_id FROM {$table} t {$join} WHERE t.id = ?", [$id]);
        if ($row) {
            $row['table'] = $table;
        }
        return $row;
    }

    public function findPair(string $table, int $leftId, int $rightId): ?array
    {
        self::assertTable($table);
        [$left, , $right] = self::TABLES[$table];
        return $this->db->first("SELECT * FROM {$table} WHERE {$left} = ? AND {$right} = ?", [$leftId, $rightId]);
    }

    public function insertInto(string $table, int $leftId, int $rightId, array $data): int
    {
        self::assertTable($table);
        [$left, , $right] = self::TABLES[$table];
        $data = array_intersect_key($data, array_flip(self::COLUMNS));
        $data = [$left => $leftId, $right => $rightId] + $data;
        $cols = implode(', ', array_keys($data));
        $ph = $this->placeholders($data);
        $this->db->execute("INSERT INTO {$table} ({$cols}) VALUES ({$ph})", array_values($data));
        return $this->db->lastInsertId();
    }

    public function updateIn(string $table, int $id, array $data): int
    {
        self::assertTable($table);
        $data = array_intersect_key($data, array_flip(self::COLUMNS));
        if (!$data) {
            return 0;
        }
        $sets = implode(', ', array_map(static fn ($c) => "{$c} = ?", array_keys($data)));
        return $this->db->execute("UPDATE {$table} SET {$sets} WHERE id = ?", [...array_values($data), $id]);
    }

    public function deleteFrom(string $table, int $id): int
    {
        self::assertTable($table);
        return $this->db->execute("DELETE FROM {$table} WHERE id = ?", [$id]);
    }

    /** Todas las relaciones de una auditoría, normalizadas para presentación. */
    public function forAudit(int $auditId, array $f = []): array
    {
        $parts = [];
        $params = [];
        foreach ($this->unionSelects() as $table => $sql) {
            $parts[] = $sql . ' WHERE ' . ($table === 'evidence_criteria' ? 'le.audit_id' : 'lr.audit_id') . ' = ?';
            $params[] = $auditId;
        }
        $sql = 'SELECT * FROM (' . implode(' UNION ALL ', $parts) . ') rel';
        $clauses = [];
        if (!empty($f['status'])) {
            $clauses[] = 'rel.status = ?';
            $params[] = $f['status'];
        }
        if (!empty($f['origin'])) {
            $clauses[] = 'rel.origin = ?';
            $params[] = $f['origin'];
        }
        if (!empty($f['table']) && isset(self::TABLES[$f['table']])) {
            $clauses[] = 'rel.rel_table = ?';
            $params[] = $f['table'];
        }
        return $this->db->select($sql . $this->whereSql($clauses) . ' ORDER BY rel.created_at DESC', $params);
    }

    public function forRisk(int $riskId): array
    {
        $s = $this->unionSelects();
        return $this->db->select(
            '(' . $s['risk_criteria'] . ' WHERE t.risk_id = ?) UNION ALL (' . $s['risk_evidence'] . ' WHERE t.risk_id = ?) ORDER BY created_at DESC',
            [$riskId, $riskId]
        );
    }

    public function forEvidence(int $evidenceId): array
    {
        $s = $this->unionSelects();
        return $this->db->select(
            '(' . $s['risk_evidence'] . ' WHERE t.evidence_id = ?) UNION ALL (' . $s['evidence_criteria'] . ' WHERE t.evidence_id = ?) ORDER BY created_at DESC',
            [$evidenceId, $evidenceId]
        );
    }

    /** @return array<string,int> conteos por estado para una auditoría */
    public function countByStatus(int $auditId): array
    {
        $out = [];
        foreach ($this->forAudit($auditId) as $r) {
            $out[$r['status']] = ($out[$r['status']] ?? 0) + 1;
        }
        return $out;
    }

    /** Pares existentes (para que los agentes no sugieran relaciones ya registradas). */
    public function existingPairs(int $auditId): array
    {
        $pairs = [];
        foreach ($this->forAudit($auditId) as $r) {
            $pairs[$r['rel_table'] . ':' . $r['left_id'] . ':' . $r['right_id']] = $r['status'];
        }
        return $pairs;
    }

    /** SELECT normalizado por tabla: lado izquierdo/derecho con código y nombre. */
    private function unionSelects(): array
    {
        $common = 't.id, t.relation_type, t.origin, t.status, t.rationale, t.analysis_id, t.created_at, t.reviewed_at, cu.name AS created_by_name, ru.name AS reviewed_by_name';
        $users = ' LEFT JOIN users cu ON cu.id = t.created_by LEFT JOIN users ru ON ru.id = t.reviewed_by';
        return [
            'risk_criteria' => "SELECT 'risk_criteria' AS rel_table, {$common}, t.risk_id AS left_id, 'risk' AS left_type, lr.code AS left_code, lr.name AS left_name,
                    t.criterion_id AS right_id, 'criterion' AS right_type, rc.code AS right_code, rc.name AS right_name
                FROM risk_criteria t JOIN risks lr ON lr.id = t.risk_id JOIN criteria rc ON rc.id = t.criterion_id{$users}",
            'risk_evidence' => "SELECT 'risk_evidence' AS rel_table, {$common}, t.risk_id AS left_id, 'risk' AS left_type, lr.code AS left_code, lr.name AS left_name,
                    t.evidence_id AS right_id, 'evidence' AS right_type, re.code AS right_code, re.name AS right_name
                FROM risk_evidence t JOIN risks lr ON lr.id = t.risk_id JOIN evidence re ON re.id = t.evidence_id{$users}",
            'evidence_criteria' => "SELECT 'evidence_criteria' AS rel_table, {$common}, t.evidence_id AS left_id, 'evidence' AS left_type, le.code AS left_code, le.name AS left_name,
                    t.criterion_id AS right_id, 'criterion' AS right_type, rc.code AS right_code, rc.name AS right_name
                FROM evidence_criteria t JOIN evidence le ON le.id = t.evidence_id JOIN criteria rc ON rc.id = t.criterion_id{$users}",
        ];
    }
}
