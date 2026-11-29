<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Error en la capa de IA. $errorCode clasifica el fallo
 * (provider_unavailable, timeout, invalid_response, rate_limited, config).
 * $retryable indica si el orquestador puede reintentar.
 */
class AIException extends RuntimeException
{
    public function __construct(string $message, private string $errorCode = 'ai_error', private bool $retryable = false)
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}
