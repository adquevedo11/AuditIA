<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Motor de plantillas PHP simple. Las vistas solo presentan datos:
 * no contienen consultas SQL ni lógica de negocio. Todo dato dinámico
 * se imprime con e() (escape contextual HTML).
 */
final class View
{
    private static string $basePath = '';

    public static function setBasePath(string $path): void
    {
        self::$basePath = rtrim($path, '/');
    }

    /** @param array<string,mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = self::renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::renderFile($layout, array_merge($data, ['content' => $content]));
    }

    /** Renderiza un fragmento reutilizable (componente). */
    public static function partial(string $template, array $data = []): string
    {
        return self::renderFile($template, $data);
    }

    /** @param array<string,mixed> $__data */
    private static function renderFile(string $__template, array $__data): string
    {
        if (!preg_match('#^[a-z0-9_\-/]+$#i', $__template)) {
            throw new RuntimeException('Nombre de plantilla no válido.');
        }
        $__file = self::$basePath . '/' . $__template . '.php';
        if (!is_file($__file)) {
            throw new RuntimeException('Plantilla no encontrada: ' . $__template);
        }
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            include $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
