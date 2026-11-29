<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Config;
use App\Exceptions\ValidationException;
use finfo;

/**
 * Validación defensiva de archivos cargados. No se confía en el nombre
 * original ni en el Content-Type enviado por el navegador.
 */
final class UploadValidator
{
    /**
     * @param array<string,mixed> $file entrada de $_FILES
     * @return array{extension:string,mime:string,size:int,tmp:string,original:string}
     */
    public function validate(array $file, string $field = 'file'): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new ValidationException([$field => $this->uploadErrorMessage($error)]);
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp))) {
            throw new ValidationException([$field => 'El archivo recibido no es válido.']);
        }

        $maxBytes = $this->maxBytes();
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            throw new ValidationException([$field => 'El archivo está vacío.']);
        }
        if ($size > $maxBytes) {
            throw new ValidationException([$field => 'El archivo supera el tamaño máximo permitido (' . format_bytes($maxBytes) . ').']);
        }

        $original = $this->sanitizeOriginalName((string) ($file['name'] ?? 'archivo'));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $allowed = Config::get('uploads.allowed', []);
        if (!isset($allowed[$extension])) {
            throw new ValidationException([$field => 'Formato no permitido. Formatos aceptados: ' . strtoupper(implode(', ', array_keys($allowed))) . '.']);
        }
        // Doble extensión sospechosa (p. ej. informe.php.pdf)
        if (preg_match('/\.(php\d?|phtml|phar|exe|js|sh|bat|cmd|html?|svg)\./i', $original)) {
            throw new ValidationException([$field => 'El nombre del archivo contiene una extensión no permitida.']);
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!in_array($mime, $allowed[$extension], true)) {
            throw new ValidationException([$field => 'El contenido del archivo no corresponde con su extensión.']);
        }
        $this->assertContentSafe($tmp, $extension, $field);

        return ['extension' => $extension === 'jpeg' ? 'jpg' : $extension, 'mime' => $mime, 'size' => $size, 'tmp' => $tmp, 'original' => $original];
    }

    public function maxBytes(): int
    {
        $mb = (int) setting('upload_max_mb', Config::get('uploads.max_mb', 10));
        return max(1, min($mb, 50)) * 1024 * 1024;
    }

    /** Comprobaciones de contenido: firmas mágicas y código embebido. */
    private function assertContentSafe(string $tmp, string $extension, string $field): void
    {
        $head = (string) file_get_contents($tmp, false, null, 0, 4096);
        $signatures = [
            'pdf' => '%PDF-',
            'png' => "\x89PNG",
            'jpg' => "\xFF\xD8\xFF",
            'jpeg' => "\xFF\xD8\xFF",
            'docx' => "PK\x03\x04",
            'xlsx' => "PK\x03\x04",
        ];
        if (isset($signatures[$extension]) && !str_starts_with($head, $signatures[$extension])) {
            throw new ValidationException([$field => 'La firma del archivo no corresponde con su formato.']);
        }
        if (preg_match('/<\?php|<\?=|<script\b|#!\/bin\//i', $head)) {
            throw new ValidationException([$field => 'El archivo contiene código ejecutable y fue rechazado.']);
        }
        if (in_array($extension, ['docx', 'xlsx'], true) && class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new ValidationException([$field => 'El documento Office está dañado.']);
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                // Rechaza documentos con macros (vbaProject) o rutas peligrosas en el ZIP
                if (str_contains($name, '..') || stripos($name, 'vbaProject') !== false) {
                    $zip->close();
                    throw new ValidationException([$field => 'El documento contiene macros o rutas no permitidas.']);
                }
            }
            $zip->close();
        }
    }

    /** El nombre original solo se guarda como metadato saneado. */
    public function sanitizeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = preg_replace('/[^\p{L}\p{N}._\- ()]/u', '_', $name) ?? 'archivo';
        return mb_substr(trim($name, '. '), 0, 200) ?: 'archivo';
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el tamaño máximo permitido.',
            UPLOAD_ERR_PARTIAL => 'El archivo se cargó de forma incompleta.',
            UPLOAD_ERR_NO_FILE => 'Debe seleccionar un archivo.',
            default => 'No fue posible procesar el archivo.',
        };
    }
}
