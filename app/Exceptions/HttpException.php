<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Excepción con código HTTP y mensaje seguro para el usuario. */
class HttpException extends RuntimeException
{
    public function __construct(private int $status, string $message = '')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
