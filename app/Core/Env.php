<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Cargador mínimo de variables de entorno (.env) sin dependencias externas.
 * Las variables reales del sistema tienen prioridad sobre el archivo.
 */
final class Env
{
    /** @var array<string,string> */
    private static array $values = [];

    public static function load(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                continue;
            }
            $value = self::stripQuotes($value);
            self::$values[$key] = $value;
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $system = getenv($key);
        $value = $system !== false ? $system : (self::$values[$key] ?? null);
        if ($value === null || $value === '') {
            return $default;
        }
        return match (strtolower((string) $value)) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => $value,
        };
    }

    private static function stripQuotes(string $value): string
    {
        $len = strlen($value);
        if ($len >= 2 && (($value[0] === '"' && $value[$len - 1] === '"') || ($value[0] === "'" && $value[$len - 1] === "'"))) {
            return substr($value, 1, -1);
        }
        // Quitar comentarios en línea no entrecomillados
        $hash = strpos($value, ' #');
        return $hash !== false ? rtrim(substr($value, 0, $hash)) : $value;
    }
}
