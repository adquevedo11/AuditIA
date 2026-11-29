<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\ErrorHandler;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Validators\Validator;

/**
 * Controlador base. Los controladores solo reciben la petición, validan,
 * delegan en servicios y devuelven una respuesta: no contienen lógica de negocio.
 */
abstract class Controller
{
    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        return new Response(View::render($template, $data), $status);
    }

    protected function redirect(string $path, array $query = []): Response
    {
        return Response::redirect(url($path, $query));
    }

    protected function back(Request $request): Response
    {
        return Response::redirect(ErrorHandler::backUrl($request));
    }

    protected function success(string $message): void
    {
        Session::flash('success', $message);
    }

    protected function error(string $message): void
    {
        Session::flash('error', $message);
    }

    /**
     * @param array<string,string> $rules
     * @param array<string,string> $labels
     */
    protected function validate(Request $request, array $rules, array $labels = []): array
    {
        return Validator::validate($request->all(), $rules, $labels);
    }

    protected function page(Request $request): int
    {
        $page = $request->query('page', '1');
        return is_string($page) && ctype_digit($page) ? max(1, (int) $page) : 1;
    }
}
