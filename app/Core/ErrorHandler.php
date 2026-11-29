<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use ErrorException;
use Throwable;

/**
 * Manejo centralizado de errores. Nunca expone trazas, SQL, rutas internas
 * ni secretos al usuario; el detalle técnico se registra en storage/logs.
 */
final class ErrorHandler
{
    public static function register(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
    }

    public static function toResponse(Throwable $e, Request $request): Response
    {
        if ($e instanceof ValidationException) {
            Session::flash('errors', $e->errors());
            Session::flash('old', self::safeOldInput($request));
            // Con un único error se muestra el motivo concreto (útil en formularios de modales y acciones rápidas)
            $errors = $e->errors();
            Session::flash('error', count($errors) === 1 ? (string) reset($errors) : 'Revise los campos marcados en el formulario.');
            return Response::redirect(self::backUrl($request));
        }
        if ($e instanceof BusinessRuleException) {
            Session::flash('error', $e->getMessage());
            Session::flash('old', self::safeOldInput($request));
            return Response::redirect(self::backUrl($request));
        }
        if ($e instanceof HttpException) {
            return self::errorPage($e->status(), $e->getMessage(), $request);
        }

        $ref = strtoupper(bin2hex(random_bytes(4)));
        Logger::error('Excepción no controlada [' . $ref . ']', [
            'type' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile() . ':' . $e->getLine(),
            'path' => $request->path(),
        ]);
        $message = 'Se produjo un error interno. Referencia: ' . $ref;
        if (Config::get('app.debug')) {
            $message .= ' — ' . get_class($e) . ': ' . $e->getMessage();
        }
        return self::errorPage(500, $message, $request);
    }

    private static function errorPage(int $status, string $message, Request $request): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['error' => $message], $status);
        }
        $template = in_array($status, [403, 404, 419, 429], true) ? 'errors/' . $status : 'errors/generic';
        try {
            $html = View::render($template, ['status' => $status, 'message' => $message, 'title' => 'Error ' . $status], 'layouts/error');
        } catch (Throwable) {
            $html = '<h1>Error ' . $status . '</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        return new Response($html, $status);
    }

    /** Vuelve a la página anterior solo si pertenece al mismo host (evita open redirect). */
    public static function backUrl(Request $request): string
    {
        $referer = $request->referer();
        $host = (string) ($request->server()['HTTP_HOST'] ?? '');
        if ($referer !== null && parse_url($referer, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
            return $referer;
        }
        return url('/');
    }

    /** El "old input" nunca conserva contraseñas ni tokens. */
    private static function safeOldInput(Request $request): array
    {
        $data = $request->all();
        foreach (array_keys($data) as $key) {
            if (preg_match('/pass|token|secret|_csrf/i', (string) $key)) {
                unset($data[$key]);
            }
        }
        return $data;
    }
}
