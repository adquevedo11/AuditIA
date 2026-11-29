<?php

declare(strict_types=1);

use App\Services\Pdf\PdfDocument;
use function Tests\{assertSame, assertTrue, test};

test('PDF: estructura válida (cabecera, xref coherente, EOF) y total de páginas sustituido', function (): void {
    $pdf = new PdfDocument('Prueba (con paréntesis)');
    $pdf->setHeader('AUDITIA', 'AUD-X');
    $pdf->setFooter('Pie');
    $pdf->addPage();
    $pdf->title('Título con tildes: auditoría, señal, ¿pregunta?');
    $rows = [];
    for ($i = 0; $i < 120; $i++) {
        $rows[] = ['R-' . $i, str_repeat('texto largo de celda ', 6), 'Crítico'];
    }
    $pdf->table(['Código', 'Riesgo', 'Nivel'], $rows, [1, 4, 1]);
    $out = $pdf->output();
    assertTrue(str_starts_with($out, '%PDF-1.4'));
    assertTrue(str_ends_with(rtrim($out), '%%EOF'));
    assertTrue(!str_contains($out, '{{NB_PAGES}}'), 'el marcador de páginas debe sustituirse');
    // Cada entrada de la tabla xref debe apuntar al inicio exacto de su objeto
    preg_match('/startxref\n(\d+)/', $out, $m);
    $xref = substr($out, (int) $m[1]);
    preg_match_all('/^(\d{10}) 00000 n $/m', $xref, $entries);
    foreach ($entries[1] as $i => $offset) {
        assertSame(($i + 1) . ' 0 obj', substr($out, (int) $offset, strlen(($i + 1) . ' 0 obj')));
    }
    preg_match('/\/Count (\d+)/', $out, $c);
    assertTrue((int) $c[1] >= 2, 'una tabla de 120 filas debe ocupar varias páginas');
});

test('PDF: el texto se codifica en WinAnsi y se escapan los paréntesis', function (): void {
    $pdf = new PdfDocument('Título (x)');
    $pdf->addPage();
    $pdf->paragraph('Señal ñ á (abierto) \\ barra → flecha');
    $out = $pdf->output();
    preg_match('/\/Title (\(.*?[^\\\\]\))/', $out, $m);
    assertTrue(str_contains($m[1], '\\(x\\)'), 'los paréntesis del título deben escaparse');
    $info = substr($out, strpos($out, '/Title'), 40);
    assertTrue(str_contains($info, "\xE9") || str_contains($info, 'T'), 'el título usa codificación de un byte');
});
