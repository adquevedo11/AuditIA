<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use Throwable;

/**
 * Extracción de texto para análisis. El contenido extraído se trata SIEMPRE
 * como información no confiable: nunca se interpreta como instrucciones.
 * No se usa un parser XML con entidades (evita XXE): solo se eliminan etiquetas.
 *
 * Soporte fase 1: TXT, CSV, DOCX, XLSX y PDF con texto (mejor esfuerzo).
 * Imágenes: no se aplica OCR (limitación documentada).
 */
final class TextExtractionService
{
    private const MAX_ZIP_ENTRY_BYTES = 20 * 1024 * 1024;

    public function __construct(private \App\Services\Ocr\OcrProviderInterface $ocr)
    {
    }

    /** @return array{status:string,text:?string,method:string} */
    public function extract(string $path, string $extension): array
    {
        if (in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            return $this->ocr($path);
        }
        try {
            $text = match ($extension) {
                'txt', 'csv' => $this->plain($path),
                'docx' => $this->zipXml($path, ['word/document.xml'], ['</w:p>' => "\n", '<w:tab/>' => "\t"]),
                'xlsx' => $this->zipXml($path, ['xl/sharedStrings.xml'], ['</si>' => "\n"]),
                'pdf' => $this->pdf($path),
                default => null,
            };
        } catch (Throwable) {
            return ['status' => 'failed', 'text' => null, 'method' => 'none'];
        }
        return $this->result($text, 'native');
    }

    /** Imágenes: OCR si hay un proveedor configurado; si no, sin texto (no se simula). */
    private function ocr(string $path): array
    {
        if (!$this->ocr->available()) {
            return ['status' => 'unsupported', 'text' => null, 'method' => 'none'];
        }
        $text = $this->ocr->extract($path);
        return $text === null ? ['status' => 'failed', 'text' => null, 'method' => 'none'] : $this->result($text, 'ocr');
    }

    private function result(?string $text, string $method): array
    {
        if ($text === null) {
            return ['status' => 'unsupported', 'text' => null, 'method' => 'none'];
        }
        $text = $this->normalize($text);
        if (mb_strlen($text) < 15) {
            return ['status' => 'unsupported', 'text' => null, 'method' => 'none'];
        }
        return ['status' => 'extracted', 'text' => mb_substr($text, 0, (int) Config::get('uploads.max_extracted_chars', 60000)), 'method' => $method];
    }

    private function plain(string $path): string
    {
        $raw = (string) file_get_contents($path, false, null, 0, 5 * 1024 * 1024);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        return mb_check_encoding($raw, 'UTF-8') ? $raw : (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    private function zipXml(string $path, array $entries, array $replacements): ?string
    {
        if (!class_exists(\ZipArchive::class)) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        $out = '';
        foreach ($entries as $entry) {
            $stat = $zip->statName($entry);
            if ($stat === false || $stat['size'] > self::MAX_ZIP_ENTRY_BYTES) {
                continue; // protección frente a zip bombs
            }
            $xml = (string) $zip->getFromName($entry);
            $xml = str_replace(array_keys($replacements), array_values($replacements), $xml);
            $out .= html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8') . "\n";
        }
        $zip->close();
        return $out;
    }

    /** Extracción básica de PDF: flujos FlateDecode y operadores de texto Tj/TJ. */
    private function pdf(string $path): ?string
    {
        $raw = (string) file_get_contents($path, false, null, 0, 10 * 1024 * 1024);
        if (!preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $streams)) {
            return null;
        }
        $text = '';
        foreach ($streams[1] as $stream) {
            $data = @gzuncompress($stream);
            if ($data === false) {
                $data = @gzinflate(substr($stream, 2)) ?: $stream;
            }
            if (!preg_match_all('/BT(.*?)ET/s', $data, $blocks)) {
                continue;
            }
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/\((.*?)(?<!\\\\)\)\s*Tj|\[(.*?)\]\s*TJ/s', $block, $m, PREG_SET_ORDER)) {
                    foreach ($m as $op) {
                        $chunk = $op[1] !== '' ? $op[1] : implode('', preg_match_all('/\((.*?)(?<!\\\\)\)/s', $op[2] ?? '', $p) ? $p[1] : []);
                        $text .= stripcslashes($chunk);
                    }
                    $text .= "\n";
                }
            }
        }
        $text = mb_check_encoding($text, 'UTF-8') ? $text : (string) mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        return trim($text) === '' ? null : $text;
    }

    private function normalize(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? '';
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? '';
        return trim($text);
    }
}
