<?php

declare(strict_types=1);

namespace App\Services\Pdf;

/**
 * Generador PDF 1.4 mínimo y sin dependencias (A4, Helvetica estándar, WinAnsi).
 * Soporta párrafos con ajuste de línea, títulos, tablas con salto de página,
 * bloques con barra de color, encabezado, pie con "Página X de Y" y metadatos.
 * Las fuentes estándar no se incrustan: todos los lectores PDF las incluyen.
 */
final class PdfDocument
{
    public const W = 595.28;
    public const H = 841.89;
    private const MARGIN = 50.0;
    private const TOP = 72.0;
    private const BOTTOM = 60.0;
    private const PAGES_TOKEN = '{{NB_PAGES}}';

    /** Anchos Helvetica (1/1000 em) para ASCII 32..126. */
    private const WIDTHS = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015,
        667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
        278, 278, 278, 469, 556, 333,
        556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500,
        334, 260, 334, 584];

    /** @var string[] contenido de cada página */
    private array $pages = [];
    private string $buf = '';
    private float $y = 0.0;
    private string $header = '';
    private string $footer = '';

    public function __construct(private string $title, private string $author = 'AuditIA')
    {
    }

    public function setHeader(string $left, string $right = ''): void
    {
        $this->header = $left . "\t" . $right;
    }

    public function setFooter(string $text): void
    {
        $this->footer = $text;
    }

    public function addPage(): void
    {
        if ($this->buf !== '') {
            $this->pages[] = $this->buf;
        }
        $this->buf = '';
        $this->y = self::TOP;
        $n = count($this->pages) + 1;
        if ($this->header !== '') {
            [$l, $r] = explode("\t", $this->header) + ['', ''];
            $this->textAt(self::MARGIN, 40, $l, 8, true, [0.12, 0.48, 0.55]);
            $this->textAt(self::W - self::MARGIN - $this->width($r, 8, false), 40, $r, 8, false, [0.4, 0.45, 0.52]);
            $this->line(self::MARGIN, 48, self::W - self::MARGIN, 48, [0.88, 0.9, 0.93]);
        }
        $foot = trim($this->footer . '   ·   Página ' . $n . ' de ' . self::PAGES_TOKEN, ' ·');
        $this->textAt(self::MARGIN, self::H - 30, $foot, 7.5, false, [0.45, 0.5, 0.57]);
    }

    // ------------------------------------------------------------------ bloques

    public function title(string $text, float $size = 18): void
    {
        $this->paragraph($text, $size, true, [0.06, 0.11, 0.18], 4);
    }

    public function heading(string $text): void
    {
        $this->ensure(48);
        $this->space(10);
        $this->paragraph($text, 12.5, true, [0.06, 0.11, 0.18], 2);
        $this->line(self::MARGIN, $this->y, self::W - self::MARGIN, $this->y, [0.85, 0.88, 0.92]);
        $this->space(8);
    }

    /** @param float[] $color RGB 0..1 */
    public function paragraph(string $text, float $size = 9.5, bool $bold = false, array $color = [0.2, 0.25, 0.33], float $after = 6, float $indent = 0): void
    {
        $lead = $size * 1.38;
        foreach ($this->wrap($text, $size, $bold, self::W - 2 * self::MARGIN - $indent) as $line) {
            $this->ensure($lead);
            $this->textAt(self::MARGIN + $indent, $this->y + $size, $line, $size, $bold, $color);
            $this->y += $lead;
        }
        $this->y += $after;
    }

    /** Pares etiqueta/valor en dos columnas. @param array<string,string> $rows */
    public function definitionList(array $rows, float $labelWidth = 120): void
    {
        $size = 9;
        $lead = $size * 1.38;
        foreach ($rows as $label => $value) {
            $lines = $this->wrap($value === '' ? '—' : $value, $size, false, self::W - 2 * self::MARGIN - $labelWidth);
            $this->ensure($lead * min(3, count($lines)));
            $this->textAt(self::MARGIN, $this->y + $size, $label, $size, true, [0.39, 0.45, 0.55]);
            foreach ($lines as $line) {
                $this->ensure($lead);
                $this->textAt(self::MARGIN + $labelWidth, $this->y + $size, $line, $size, false, [0.06, 0.11, 0.18]);
                $this->y += $lead;
            }
            $this->y += 3;
        }
        $this->y += 4;
    }

    /**
     * Bloque con barra lateral de color (origen del contenido) y fondo suave.
     * @param float[] $bar
     */
    public function callout(string $title, string $text, array $bar, array $bg = [0.97, 0.98, 0.99]): void
    {
        $size = 9;
        $lead = $size * 1.38;
        $width = self::W - 2 * self::MARGIN - 18;
        $lines = array_merge($title !== '' ? [['b', $title]] : [], array_map(static fn ($l) => ['r', $l], $this->wrap($text, $size, false, $width)));
        $height = count($lines) * $lead + 12;
        $this->ensure(min($height, 200));
        $startY = $this->y;
        if ($startY + $height <= self::H - self::BOTTOM) {
            $this->rect(self::MARGIN, $startY, self::W - 2 * self::MARGIN, $height, $bg);
            $this->rect(self::MARGIN, $startY, 3, $height, $bar);
        }
        $this->y += 6;
        foreach ($lines as [$kind, $line]) {
            $this->ensure($lead);
            $this->textAt(self::MARGIN + 12, $this->y + $size, $line, $size, $kind === 'b', [0.06, 0.11, 0.18]);
            $this->y += $lead;
        }
        $this->y += 12;
    }

    /**
     * Tabla con ajuste de texto por celda y repetición de cabecera al saltar de página.
     * @param string[] $headers
     * @param array<int,array<int,string>> $rows
     * @param float[] $ratios proporción de ancho por columna
     */
    public function table(array $headers, array $rows, array $ratios): void
    {
        $size = 8.2;
        $lead = $size * 1.32;
        $total = self::W - 2 * self::MARGIN;
        $sum = array_sum($ratios);
        $widths = array_map(static fn ($r) => $total * $r / $sum, $ratios);
        $pad = 4;
        $drawHeader = function () use ($headers, $widths, $size, $pad): void {
            $h = $size + 2 * $pad + 2;
            $this->rect(self::MARGIN, $this->y, self::W - 2 * self::MARGIN, $h, [0.95, 0.96, 0.98]);
            $x = self::MARGIN;
            foreach ($headers as $i => $head) {
                $this->textAt($x + $pad, $this->y + $pad + $size, mb_strtoupper($head), $size - 0.6, true, [0.39, 0.45, 0.55]);
                $x += $widths[$i];
            }
            $this->y += $h;
        };
        $this->ensure(40);
        $drawHeader();
        if (!$rows) {
            $this->paragraph('Sin registros.', 8.5, false, [0.45, 0.5, 0.57], 6, $pad);
            return;
        }
        foreach ($rows as $row) {
            $cells = [];
            $maxLines = 1;
            foreach ($widths as $i => $w) {
                $cells[$i] = $this->wrap((string) ($row[$i] ?? ''), $size, false, $w - 2 * $pad);
                $maxLines = max($maxLines, count($cells[$i]));
            }
            $rowH = $maxLines * $lead + 2 * $pad;
            if ($this->y + $rowH > self::H - self::BOTTOM) {
                $this->addPage();
                $drawHeader();
            }
            $x = self::MARGIN;
            foreach ($cells as $i => $lines) {
                $ty = $this->y + $pad;
                foreach ($lines as $line) {
                    $this->textAt($x + $pad, $ty + $size, $line, $size, false, [0.12, 0.16, 0.23]);
                    $ty += $lead;
                }
                $x += $widths[$i];
            }
            $this->y += $rowH;
            $this->line(self::MARGIN, $this->y, self::W - self::MARGIN, $this->y, [0.9, 0.92, 0.95]);
        }
        $this->y += 8;
    }

    public function space(float $points): void
    {
        $this->y += $points;
    }

    // ------------------------------------------------------------------ salida

    public function output(): string
    {
        if ($this->buf !== '') {
            $this->pages[] = $this->buf;
            $this->buf = '';
        }
        $count = count($this->pages);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = sprintf('<< /Title %s /Author %s /Producer (AuditIA PdfDocument) /CreationDate (D:%s) >>', $this->pdfString($this->title), $this->pdfString($this->author), date('YmdHis'));
        $kids = [];
        $next = 6;
        foreach ($this->pages as $content) {
            $content = str_replace(self::PAGES_TOKEN, (string) $count, $content);
            $stream = gzcompress($content, 6);
            $contentId = $next++;
            $pageId = $next++;
            $objects[$contentId] = '<< /Length ' . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
            $objects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $contentId);
            $kids[] = $pageId . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        return $pdf;
    }

    // ------------------------------------------------------------------ primitivas

    private function ensure(float $needed): void
    {
        if ($this->buf === '' || $this->y + $needed > self::H - self::BOTTOM) {
            $this->addPage();
        }
    }

    /** @param float[] $color */
    private function textAt(float $x, float $yTop, string $text, float $size, bool $bold, array $color): void
    {
        $this->buf .= sprintf("BT %.3F %.3F %.3F rg /%s %.2F Tf %.2F %.2F Td %s Tj ET\n",
            $color[0], $color[1], $color[2], $bold ? 'F2' : 'F1', $size, $x, self::H - $yTop, $this->pdfString($text));
    }

    /** @param float[] $color */
    private function rect(float $x, float $yTop, float $w, float $h, array $color): void
    {
        $this->buf .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $color[0], $color[1], $color[2], $x, self::H - $yTop - $h, $w, $h);
    }

    /** @param float[] $color */
    private function line(float $x1, float $y1, float $x2, float $y2, array $color): void
    {
        $this->buf .= sprintf("%.3F %.3F %.3F RG 0.6 w %.2F %.2F m %.2F %.2F l S\n", $color[0], $color[1], $color[2], $x1, self::H - $y1, $x2, self::H - $y2);
    }

    /** @return string[] */
    private function wrap(string $text, float $size, bool $bold, float $maxWidth): array
    {
        $out = [];
        foreach (preg_split("/\r\n|\n|\r/", $this->normalize($text)) ?: [''] as $paragraph) {
            $line = '';
            foreach (preg_split('/ +/', $paragraph) ?: [] as $word) {
                // Palabras más largas que el ancho disponible se cortan
                while ($this->width($word, $size, $bold) > $maxWidth && mb_strlen($word) > 1) {
                    $cut = mb_strlen($word);
                    while ($cut > 1 && $this->width(mb_substr($word, 0, $cut), $size, $bold) > $maxWidth) {
                        $cut--;
                    }
                    if ($line !== '') {
                        $out[] = $line;
                        $line = '';
                    }
                    $out[] = mb_substr($word, 0, $cut);
                    $word = mb_substr($word, $cut);
                }
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if ($this->width($candidate, $size, $bold) <= $maxWidth) {
                    $line = $candidate;
                } else {
                    $out[] = $line;
                    $line = $word;
                }
            }
            $out[] = $line;
        }
        return $out;
    }

    private function width(string $text, float $size, bool $bold): float
    {
        $ascii = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', '«' => '<', '»' => '>', '¿' => '?', '¡' => '!', '—' => 'MM', '–' => 'N', '…' => '...', '·' => '.', '•' => 'o', '×' => 'x', '“' => '"', '”' => '"', '‘' => "'", '’' => "'"]);
        $units = 0;
        $len = strlen($ascii);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($ascii[$i]);
            $units += ($c >= 32 && $c <= 126) ? self::WIDTHS[$c - 32] : 556;
        }
        return $units * $size / 1000 * ($bold ? 1.07 : 1.0);
    }

    /** Sustituye símbolos fuera de WinAnsi por equivalentes legibles. */
    private function normalize(string $text): string
    {
        $text = strtr($text, ['→' => '->', '←' => '<-', '↔' => '<->', '≤' => '<=', '≥' => '>=', '✓' => 'Sí', '✔' => 'Sí', '✕' => 'x', "\t" => ' ']);
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';
    }

    private function pdfString(string $text): string
    {
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $this->normalize($text));
        if ($encoded === false) {
            $encoded = (string) mb_convert_encoding($this->normalize($text), 'Windows-1252', 'UTF-8');
        }
        return '(' . strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']) . ')';
    }
}
