<?php

declare(strict_types=1);

namespace App\Models;

final class AuditStatus extends AbstractStatus
{
    public const PLANNING = 'planning';
    public const IN_PROGRESS = 'in_progress';
    public const IN_REVIEW = 'in_review';
    public const COMPLETED = 'completed';
    public const ARCHIVED = 'archived';

    protected const STATES = [
        'planning' => ['Planificación', 'info', 'calendar-range'],
        'in_progress' => ['En ejecución', 'primary', 'play-circle'],
        'in_review' => ['En revisión', 'warning', 'eye'],
        'completed' => ['Finalizada', 'success', 'check-circle-2'],
        'archived' => ['Archivada', 'neutral', 'archive'],
    ];

    protected const TRANSITIONS = [
        'planning' => ['in_progress', 'archived'],
        'in_progress' => ['in_review', 'planning'],
        'in_review' => ['completed', 'in_progress'],
        'completed' => ['archived', 'in_review'],
        'archived' => [],
    ];

    /** Estados en los que la auditoría admite cambios en su contenido. */
    public static function isEditable(string $state): bool
    {
        return in_array($state, [self::PLANNING, self::IN_PROGRESS, self::IN_REVIEW], true);
    }
}
