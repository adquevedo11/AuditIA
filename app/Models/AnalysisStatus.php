<?php

declare(strict_types=1);

namespace App\Models;

final class AnalysisStatus extends AbstractStatus
{
    protected const STATES = [
        'pending' => ['Pendiente', 'neutral', 'hourglass'],
        'running' => ['En ejecución', 'primary', 'loader'],
        'completed' => ['Completado', 'info', 'check'],
        'failed' => ['Error', 'danger', 'alert-octagon'],
        'pending_review' => ['Pendiente de revisión', 'warning', 'user-check'],
        'reviewed' => ['Revisado', 'success', 'check-check'],
    ];

    protected const TRANSITIONS = [
        'pending' => ['running', 'failed'],
        'running' => ['completed', 'pending_review', 'failed'],
        'completed' => ['pending_review'],
        'pending_review' => ['reviewed'],
        'reviewed' => [],
        'failed' => [],
    ];
}
