<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Registro técnico en archivo (storage/logs). Separado del audit log funcional.
 * Redacta patrones de secretos antes de escribir.
 */
final class Logger
{
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        $dir = BASE_PATH . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = sprintf(
            "[%s] %s: %s %s\n",
            date('Y-m-d H:i:s'),
            $level,
            self::redact($message),
            $context ? self::redact((string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)) : ''
        );
        @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    public static function redact(string $text): string
    {
        $patterns = [
            '/(sk-[a-zA-Z0-9_\-]{8,})/' => '[REDACTED_KEY]',
            '/(x-api-key|authorization|password|passwd|secret|token)(["\']?\s*[:=]\s*["\']?)[^"\'\s,}]+/i' => '$1$2[REDACTED]',
        ];
        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }
}
