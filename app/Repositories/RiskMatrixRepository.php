<?php

declare(strict_types=1);

namespace App\Repositories;

/** Parámetros de la metodología de evaluación de riesgos (matriz 5x5). */
final class RiskMatrixRepository extends BaseRepository
{
    protected string $table = 'risk_levels';
    protected array $fillable = ['code', 'label', 'min_score', 'max_score', 'color', 'description', 'sort_order'];

    public function levels(): array
    {
        return $this->db->select('SELECT * FROM risk_levels ORDER BY sort_order');
    }

    public function scales(string $dimension): array
    {
        return $this->db->select('SELECT value, label, description FROM risk_scale_levels WHERE dimension = ? ORDER BY value', [$dimension]);
    }
}
