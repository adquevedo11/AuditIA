<?php

declare(strict_types=1);

namespace App\Models;

final class EvidenceStatus extends AbstractStatus
{
    protected const STATES = [
        'registered' => ['Registrada', 'info', 'file-plus-2'],
        'pending_analysis' => ['Pendiente de análisis', 'neutral', 'hourglass'],
        'analyzed' => ['Analizada', 'primary', 'scan-search'],
        'pending_review' => ['Pendiente de revisión', 'warning', 'clock'],
        'validated' => ['Validada', 'success', 'badge-check'],
        'rejected' => ['Rechazada', 'danger', 'x-circle'],
        'archived' => ['Archivada', 'neutral', 'archive'],
    ];

    protected const TRANSITIONS = [
        'registered' => ['pending_analysis', 'pending_review', 'archived'],
        'pending_analysis' => ['analyzed', 'pending_review', 'registered'],
        'analyzed' => ['pending_review', 'validated', 'rejected'],
        'pending_review' => ['validated', 'rejected', 'pending_analysis'],
        'validated' => ['archived', 'pending_review'],
        'rejected' => ['pending_review', 'archived'],
        'archived' => [],
    ];

    public static function requiresValidationPermission(string $to): bool
    {
        return in_array($to, ['validated', 'rejected'], true);
    }
}
