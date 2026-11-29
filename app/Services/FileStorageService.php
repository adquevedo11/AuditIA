<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use RuntimeException;

/**
 * Almacenamiento seguro de evidencias fuera del directorio público.
 * Nombres aleatorios de 240 bits; el nombre original nunca se usa en disco.
 */
final class FileStorageService
{
    private const NAME_PATTERN = '/^[a-f0-9]{60}\.(pdf|docx|xlsx|txt|csv|png|jpg)$/';

    public function store(string $tmpPath, string $extension, bool $isUpload = true): array
    {
        $dir = $this->directory();
        $name = bin2hex(random_bytes(30)) . '.' . $extension;
        $target = $dir . DIRECTORY_SEPARATOR . $name;
        $moved = $isUpload && PHP_SAPI !== 'cli' ? move_uploaded_file($tmpPath, $target) : copy($tmpPath, $target);
        if (!$moved) {
            throw new RuntimeException('No fue posible almacenar el archivo.');
        }
        @chmod($target, 0640);
        return ['storage_name' => $name, 'hash' => hash_file('sha256', $target)];
    }

    /** Ruta absoluta validada: protege contra path traversal. */
    public function path(string $storageName): string
    {
        if (!preg_match(self::NAME_PATTERN, $storageName)) {
            throw new RuntimeException('Identificador de archivo no válido.');
        }
        $dir = realpath($this->directory());
        $path = realpath($dir . DIRECTORY_SEPARATOR . $storageName);
        if ($path === false || $dir === false || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Archivo no encontrado en el almacenamiento.');
        }
        return $path;
    }

    public function exists(string $storageName): bool
    {
        try {
            return is_file($this->path($storageName));
        } catch (RuntimeException) {
            return false;
        }
    }

    public function verifyIntegrity(string $storageName, ?string $expectedHash): bool
    {
        return $expectedHash !== null && hash_equals($expectedHash, (string) hash_file('sha256', $this->path($storageName)));
    }

    private function directory(): string
    {
        $dir = (string) Config::get('uploads.path');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Directorio de almacenamiento no disponible.');
        }
        return $dir;
    }
}
