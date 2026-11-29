<?php

declare(strict_types=1);

namespace App\Models;

final class RelationStatus extends AbstractStatus
{
    protected const STATES = [
        'suggested' => ['Sugerida', 'ai', 'sparkles'],
        'accepted' => ['Aceptada', 'primary', 'check'],
        'modified' => ['Modificada', 'info', 'pencil'],
        'rejected' => ['Rechazada', 'danger', 'x'],
        'validated' => ['Validada', 'success', 'shield-check'],
    ];

    protected const TRANSITIONS = [
        'suggested' => ['accepted', 'modified', 'rejected'],
        'accepted' => ['validated', 'rejected'],
        'modified' => ['validated', 'rejected'],
        'rejected' => ['accepted'],
        'validated' => ['accepted'],
    ];
}
