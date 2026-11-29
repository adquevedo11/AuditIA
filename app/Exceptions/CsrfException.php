<?php

declare(strict_types=1);

namespace App\Exceptions;

class CsrfException extends HttpException
{
    public function __construct()
    {
        // 403 en lugar de 419: algunos servidores (Apache + mod_php) convierten códigos no estándar en 500.
        parent::__construct(403,'La sesión del formulario expiró o el token de seguridad no es válido. Recargue la página e inténtelo de nuevo.');
    }
}
