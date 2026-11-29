<?php

declare(strict_types=1);

namespace App\Services\Ocr;

use App\Core\Config;
use App\Core\Logger;
use Throwable;

/**
 * Adaptador para Tesseract OCR (motor de código abierto) ejecutado como proceso
 * externo: `tesseract <imagen> stdout -l <idiomas>`.
 * La ruta del ejecutable proviene de la configuración (OCR_TESSERACT_PATH),
 * nunca del usuario; la imagen es un archivo del almacenamiento seguro.
 */
final class TesseractOcr implements OcrProviderInterface
{
    public function __construct(private ProcessRunner $runner)
    {
    }

    public function name(): string
    {
        return 'tesseract';
    }

    public function available(): bool
    {
        $bin = $this->binary();
        return $bin !== '' && is_file($bin);
    }

    public function extract(string $path): ?string
    {
        if (!$this->available() || !is_file($path)) {
            return null;
        }
        $lang = (string) Config::get('ocr.languages', 'spa+eng');
        if (!preg_match('/^[a-z_]{3,8}(\+[a-z_]{3,8})*$/', $lang)) {
            $lang = 'spa';
        }
        try {
            $result = $this->runner->run([$this->binary(), $path, 'stdout', '-l', $lang], (int) Config::get('ocr.timeout', 30));
        } catch (Throwable $e) {
            Logger::warning('OCR: no se pudo ejecutar Tesseract', ['error' => $e->getMessage()]);
            return null;
        }
        if ($result['timed_out'] || $result['exit'] !== 0) {
            Logger::warning('OCR: Tesseract terminó con error', ['exit' => $result['exit'], 'timeout' => $result['timed_out'], 'stderr' => mb_substr($result['stderr'], 0, 300)]);
            return null;
        }
        $text = trim($result['stdout']);
        return $text === '' ? null : $text;
    }

    private function binary(): string
    {
        return (string) Config::get('ocr.tesseract_path', '');
    }
}
