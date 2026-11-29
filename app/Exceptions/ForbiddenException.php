<?php

declare(strict_types=1);

namespace App\Exceptions;

class ForbiddenException extends HttpException
{
    public function __construct(string $message = 'No tiene permisos para realizar esta acción.')
    {
        parent::__construct(403, $message);
    }
}
