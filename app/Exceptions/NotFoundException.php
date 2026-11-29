<?php

declare(strict_types=1);

namespace App\Exceptions;

class NotFoundException extends HttpException
{
    public function __construct(string $message = 'El recurso solicitado no existe o no está disponible.')
    {
        parent::__construct(404, $message);
    }
}
