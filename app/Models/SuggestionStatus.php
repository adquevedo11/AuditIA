<?php

declare(strict_types=1);

namespace App\Models;

final class SuggestionStatus extends AbstractStatus
{
    protected const STATES = [
        'pending' => ['Pendiente', 'warning', 'circle-dashed'],
        'accepted' => ['Aceptada', 'success', 'check'],
        'modified' => ['Modificada', 'info', 'pencil'],
        'rejected' => ['Rechazada', 'danger', 'x'],
    ];

    protected const TRANSITIONS = [
        'pending' => ['accepted', 'modified', 'rejected'],
        'accepted' => [],
        'modified' => [],
        'rejected' => [],
    ];
}
