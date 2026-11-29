<?php

declare(strict_types=1);

namespace App\Models;

final class RiskStatus extends AbstractStatus
{
    protected const STATES = [
        'identified' => ['Identificado', 'info', 'flag'],
        'in_analysis' => ['En análisis', 'primary', 'search'],
        'in_treatment' => ['En tratamiento', 'warning', 'wrench'],
        'pending_review' => ['Pendiente de revisión', 'warning', 'clock'],
        'validated' => ['Validado', 'success', 'shield-check'],
        'closed' => ['Cerrado', 'neutral', 'lock'],
    ];

    protected const TRANSITIONS = [
        'identified' => ['in_analysis', 'in_treatment', 'pending_review'],
        'in_analysis' => ['in_treatment', 'pending_review', 'identified'],
        'in_treatment' => ['pending_review', 'in_analysis'],
        'pending_review' => ['validated', 'in_analysis', 'in_treatment'],
        'validated' => ['closed', 'pending_review'],
        'closed' => ['pending_review'],
    ];

    /** Transiciones que exigen el permiso de validación (revisión humana). */
    public static function requiresValidationPermission(string $to): bool
    {
        return in_array($to, ['validated', 'closed'], true);
    }
}
