<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Violación de una regla de negocio (transición de estado no permitida,
 * relación duplicada, etc.). El mensaje es seguro para mostrar al usuario.
 */
class BusinessRuleException extends RuntimeException
{
}
