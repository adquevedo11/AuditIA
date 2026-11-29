<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ValidationException;
use App\Repositories\RiskMatrixRepository;

/**
 * Metodología de evaluación: matriz probabilidad x impacto (5x5).
 * score = probabilidad × impacto (1..25); el nivel se deriva de bandas
 * configurables que deben cubrir 1..25 sin solapes ni huecos.
 */
final class RiskMatrixService
{
    private ?array $levels = null;

    public function __construct(private RiskMatrixRepository $repo, private AuditLogService $log)
    {
    }

    /** @return array{score:int,level:array} */
    public function evaluate(int $probability, int $impact): array
    {
        if ($probability < 1 || $probability > 5 || $impact < 1 || $impact > 5) {
            throw new ValidationException(['probability' => 'La probabilidad y el impacto deben estar entre 1 y 5.']);
        }
        $score = $probability * $impact;
        foreach ($this->levels() as $level) {
            if ($score >= (int) $level['min_score'] && $score <= (int) $level['max_score']) {
                return ['score' => $score, 'level' => $level];
            }
        }
        throw new BusinessRuleException('La matriz de riesgo no cubre el valor ' . $score . '. Revise la configuración de niveles.');
    }

    public function levels(): array
    {
        return $this->levels ??= $this->repo->levels();
    }

    public function probabilityScale(): array
    {
        return $this->repo->scales('probability');
    }

    public function impactScale(): array
    {
        return $this->repo->scales('impact');
    }

    /**
     * Rejilla 5x5 para la visualización: [impacto][probabilidad] => nivel.
     * @param array<int,array> $counts filas {probability, impact, n, codes}
     */
    public function grid(array $counts = []): array
    {
        $index = [];
        foreach ($counts as $c) {
            $index[(int) $c['probability'] . 'x' . (int) $c['impact']] = $c;
        }
        $grid = [];
        for ($impact = 5; $impact >= 1; $impact--) {
            $row = [];
            for ($prob = 1; $prob <= 5; $prob++) {
                $eval = $this->evaluate($prob, $impact);
                $cell = $index[$prob . 'x' . $impact] ?? null;
                $row[] = [
                    'probability' => $prob,
                    'impact' => $impact,
                    'score' => $eval['score'],
                    'level' => $eval['level'],
                    'count' => $cell ? (int) $cell['n'] : 0,
                    'codes' => $cell['codes'] ?? '',
                ];
            }
            $grid[] = $row;
        }
        return $grid;
    }

    /** Datos para el cálculo en vivo del formulario (JS). */
    public function clientConfig(): array
    {
        return array_map(static fn ($l) => [
            'code' => $l['code'], 'label' => $l['label'], 'min' => (int) $l['min_score'],
            'max' => (int) $l['max_score'], 'color' => $l['color'], 'description' => $l['description'],
        ], $this->levels());
    }

    /**
     * Actualiza las bandas validando cobertura completa y sin solapes.
     * @param array<int,array{id:int,min_score:int,max_score:int,label:string,color:string,description:?string}> $levels
     */
    public function updateLevels(array $levels): void
    {
        usort($levels, static fn ($a, $b) => $a['min_score'] <=> $b['min_score']);
        $expected = 1;
        foreach ($levels as $l) {
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $l['color'])) {
                throw new ValidationException(['levels' => 'Los colores deben tener formato hexadecimal (#RRGGBB).']);
            }
            if ($l['label'] === '' || mb_strlen($l['label']) > 40) {
                throw new ValidationException(['levels' => 'Cada nivel necesita una etiqueta de hasta 40 caracteres.']);
            }
            if ($l['min_score'] !== $expected || $l['max_score'] < $l['min_score']) {
                throw new ValidationException(['levels' => 'Las bandas deben ser contiguas, sin solapes, comenzando en 1.']);
            }
            $expected = $l['max_score'] + 1;
        }
        if ($expected !== 26) {
            throw new ValidationException(['levels' => 'Las bandas deben cubrir exactamente los valores del 1 al 25.']);
        }
        $before = $this->repo->levels();
        foreach ($levels as $l) {
            $this->repo->update($l['id'], [
                'label' => $l['label'], 'min_score' => $l['min_score'], 'max_score' => $l['max_score'],
                'color' => strtolower($l['color']), 'description' => $l['description'],
            ]);
        }
        $this->levels = null;
        $this->log->log('settings.risk_matrix_updated', 'risk_levels', null, null, [
            'antes' => array_map(static fn ($l) => $l['code'] . ':' . $l['min_score'] . '-' . $l['max_score'], $before),
            'despues' => array_map(static fn ($l) => $l['min_score'] . '-' . $l['max_score'], $levels),
        ]);
    }
}
