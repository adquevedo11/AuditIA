<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Errores de validación de entrada: se devuelven al formulario de origen. */
class ValidationException extends RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(private array $errors)
    {
        parent::__construct('Los datos enviados no son válidos.');
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
