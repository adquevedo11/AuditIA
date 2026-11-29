<?php

declare(strict_types=1);

namespace App\Exceptions;

class TooManyRequestsException extends HttpException
{
    public function __construct(string $message = 'Se superó el límite de solicitudes. Inténtelo más tarde.')
    {
        parent::__construct(429, $message);
    }
}
