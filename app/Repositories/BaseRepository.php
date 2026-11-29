<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Base de repositorios. Toda consulta usa parámetros enlazados; los nombres de
 * tabla/columna provienen siempre del código (listas blancas), nunca del usuario.
 */
abstract class BaseRepository
{
    /** Tabla principal del repositorio. */
    protected string $table = '';

    /** Columnas que pueden escribirse mediante insert()/update(). */
    protected array $fillable = [];

    public function __construct(protected Database $db)
    {
    }

    public function find(int $id): ?array
    {
        return $this->db->first("SELECT * FROM {$this->table} WHERE id = ?", [$id]);
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): int
    {
        $data = $this->filter($data);
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $this->table, implode(', ', $columns), $placeholders);
        $this->db->execute($sql, array_values($data));
        return $this->db->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): int
    {
        $data = $this->filter($data);
        if (!$data) {
            return 0;
        }
        $sets = implode(', ', array_map(static fn ($c) => "{$c} = ?", array_keys($data)));
        $params = array_values($data);
        $params[] = $id;
        return $this->db->execute("UPDATE {$this->table} SET {$sets} WHERE id = ?", $params);
    }

    /** @param array<string,mixed> $data */
    protected function filter(array $data): array
    {
        return array_intersect_key($data, array_flip($this->fillable));
    }

    /**
     * Construye una cláusula ORDER BY segura a partir de un mapa permitido.
     * @param array<string,string> $allowed clave pública => expresión SQL
     */
    protected function orderBy(?string $sort, ?string $direction, array $allowed, string $default): string
    {
        $column = $allowed[$sort ?? ''] ?? $default;
        $dir = strtolower((string) $direction) === 'asc' ? 'ASC' : 'DESC';
        return " ORDER BY {$column} {$dir}";
    }

    /**
     * Paginación genérica.
     * @return array{items:array,total:int,page:int,per_page:int,pages:int}
     */
    protected function paginate(string $selectSql, string $countSql, array $params, int $page, int $perPage): array
    {
        $total = (int) $this->db->scalar($countSql, $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;
        $items = $this->db->select($selectSql . ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset, $params);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages];
    }

    /**
     * Restringe una consulta a las auditorías accesibles (null = sin restricción).
     * @param int[]|null $auditIds
     */
    protected function scope(string $column, ?array $auditIds, array &$clauses, array &$params): void
    {
        if ($auditIds === null) {
            return;
        }
        if (!$auditIds) {
            $clauses[] = '1 = 0';
            return;
        }
        $clauses[] = "{$column} IN (" . $this->placeholders($auditIds) . ')';
        array_push($params, ...$auditIds);
    }

    protected function whereSql(array $clauses): string
    {
        return $clauses ? ' WHERE ' . implode(' AND ', $clauses) : '';
    }

    /** Escapa comodines de LIKE en la búsqueda del usuario. */
    protected function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }

    /** Genera "?, ?, ?" para cláusulas IN. */
    protected function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, max(1, count($values)), '?'));
    }
}
