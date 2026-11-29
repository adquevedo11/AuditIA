<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AnalysisStatus;
use App\Models\AuditStatus;
use App\Models\Catalog;
use App\Models\EvidenceStatus;
use App\Models\RelationStatus;
use App\Models\RiskStatus;
use App\Models\SuggestionStatus;
use App\Services\Pdf\PdfDocument;

/**
 * Exportación del reporte preliminar a PDF. Reutiliza los datos de ReportService
 * y conserva la distinción visual entre información registrada, propuestas de IA
 * y decisiones del auditor.
 */
final class ReportPdfService
{
    private const REGISTERED = [0.12, 0.48, 0.55];
    private const AI = [0.42, 0.3, 0.9];
    private const AUDITOR = [0.08, 0.5, 0.24];
    private const WARNING = [0.71, 0.33, 0.04];

    public function __construct(private ReportService $reports, private AuditLogService $log)
    {
    }

    /** @return array{filename:string,content:string} */
    public function generate(int $auditId): array
    {
        $d = $this->reports->build($auditId);
        $a = $d['audit'];
        $pdf = new PdfDocument('Reporte preliminar ' . $a['code'] . ' - ' . $a['name'], app_name());
        $pdf->setHeader(mb_strtoupper(app_name()) . ' · REPORTE PRELIMINAR (BORRADOR)', $a['code']);
        $pdf->setFooter('Generado el ' . format_datetime($d['generated_at']) . ' · Documento preliminar sujeto a revisión del auditor');
        $pdf->addPage();

        $pdf->title($a['name']);
        $pdf->paragraph($a['code'] . ' · ' . $a['auditee_organization'] . ' · ' . format_date($a['start_date']) . ' – ' . format_date($a['end_date']) . ' · Estado: ' . AuditStatus::label($a['status']), 9.5, false, [0.39, 0.45, 0.55], 10);
        $pdf->callout('Documento preliminar — BORRADOR', (string) setting('report_disclaimer', ''), self::WARNING, [1.0, 0.97, 0.92]);
        $pdf->paragraph('Convención de origen del contenido: barra turquesa = información registrada · barra violeta = propuesta generada por IA · barra verde = decisión del auditor.', 8.2, false, [0.39, 0.45, 0.55], 4);

        $pdf->heading('1. Información de la auditoría');
        $pdf->definitionList([
            'Objetivo' => (string) $a['objective'],
            'Alcance' => (string) $a['scope'],
            'Responsable' => (string) $a['responsible_name'],
            'Equipo' => implode(', ', array_map(static fn ($m) => $m['name'] . ' (' . Catalog::label(Catalog::MEMBER_ROLES, $m['member_role']) . ')', $d['members'])),
            'Progreso' => $d['progress']['percent'] . '% — ' . implode('; ', array_map(static fn ($c) => $c['label'] . ': ' . ($c['applies'] ? (int) round($c['ratio'] * 100) . '%' : 'N/A'), $d['progress']['components'])),
        ]);

        $pdf->heading('2. Criterios de referencia');
        $pdf->table(['Fuente', 'Código', 'Criterio'], array_map(static fn ($c) => [$c['source_code'] ?? 'Interno', $c['code'], $c['name']], $d['criteria']), [1.2, 0.9, 4]);

        $pdf->heading('3. Riesgos evaluados (matriz probabilidad × impacto)');
        $pdf->table(['Código', 'Riesgo', 'P×I', 'Nivel', 'Tratamiento', 'Estado'], array_map(static fn ($r) => [
            $r['code'], $r['name'], $r['probability'] . '×' . $r['impact'] . ' = ' . $r['score'], $r['level_label'],
            Catalog::label(Catalog::TREATMENTS, $r['treatment']), RiskStatus::label($r['status']),
        ], $d['risks']), [0.8, 3.2, 1, 0.9, 1.1, 1.3]);
        $bands = implode(' · ', array_map(static fn ($l) => $l['label'] . ' ' . $l['min_score'] . '–' . $l['max_score'], $d['levels']));
        $pdf->paragraph('Bandas de nivel vigentes: ' . $bands . '.', 8, false, [0.39, 0.45, 0.55]);

        $pdf->heading('4. Evidencias');
        $pdf->table(['Código', 'Evidencia', 'Tipo', 'Obtenida', 'Estado'], array_map(static fn ($e) => [
            $e['code'], $e['name'], Catalog::label(Catalog::EVIDENCE_TYPES, $e['evidence_type']), format_date($e['obtained_at']), EvidenceStatus::label($e['status']),
        ], $d['evidence']), [0.8, 3.4, 1.4, 0.9, 1.4]);

        $pdf->heading('5. Cobertura riesgo – evidencia – criterio (relaciones confirmadas)');
        $pdf->table(['Riesgo', 'Evidencias que lo soportan', 'Criterios'], array_map(static function ($row) {
            $ev = array_map(static fn ($r) => $r['right_code'] . ' (' . Catalog::label(Catalog::RELATION_TYPES['risk_evidence'], $r['relation_type']) . ', ' . mb_strtolower(RelationStatus::label($r['status'])) . ($r['origin'] === 'ai_suggested' ? ', propuesta IA aceptada' : '') . ')', $row['evidence']);
            return [$row['risk']['code'] . ' ' . $row['risk']['name'], $ev ? implode("\n", $ev) : 'SIN EVIDENCIA', $row['criteria'] ? implode(', ', array_column($row['criteria'], 'right_code')) : '—'];
        }, $d['coverage']), [2.6, 3, 1.4]);

        $pdf->heading('6. Análisis asistidos por IA');
        $pdf->table(['#', 'Tipo', 'Elemento', 'Modo', 'Revisión'], array_map(static fn ($x) => [
            '#' . $x['id'], Catalog::label(Catalog::ANALYSIS_TYPES, $x['analysis_type']), (string) $x['target_label'],
            $x['execution_mode'] === 'demo' ? 'Demostración (simulación)' : (string) $x['model'], AnalysisStatus::label($x['status']),
        ], $d['analyses']), [0.5, 1.6, 3, 1.5, 1.3]);
        if ($d['pending_suggestions']) {
            $pdf->callout('Sugerencias pendientes', $d['pending_suggestions'] . ' sugerencias de IA siguen pendientes de decisión y NO se incluyen como resultados.', self::AI, [0.97, 0.96, 1.0]);
        }

        $pdf->heading('7. Recomendaciones aceptadas por el auditor');
        if (!$d['accepted_recommendations']) {
            $pdf->paragraph('El auditor no ha aceptado recomendaciones.', 9, false, [0.39, 0.45, 0.55]);
        }
        foreach ($d['accepted_recommendations'] as $s) {
            $mod = json_decode((string) $s['modified_payload'], true) ?: [];
            $meta = SuggestionStatus::label($s['status']) . ' por ' . $s['decided_by_name'] . ' el ' . format_datetime($s['decided_at']) . ' · propuesta original del análisis #' . $s['analysis_id'] . ($s['auditor_note'] ? ' · Nota: ' . $s['auditor_note'] : '');
            $pdf->callout('', ($mod['text'] ?? $s['title']) . "\n" . $meta, self::AUDITOR, [0.95, 0.99, 0.96]);
        }

        $pdf->heading('8. Sugerencias rechazadas');
        $pdf->table(['Sugerencia', 'Motivo del rechazo', 'Auditor'], array_map(static fn ($s) => [$s['title'], (string) $s['auditor_note'], (string) $s['decided_by_name']], $d['rejected_suggestions']), [3, 3, 1.2]);

        $pdf->space(6);
        $pdf->paragraph('Este reporte consolida información registrada y decisiones del auditor. Las propuestas generadas por IA se identifican como tales y no constituyen hallazgos definitivos, conclusiones de cumplimiento ni certificaciones.', 8, false, [0.45, 0.5, 0.57]);

        $this->log->log('report.exported', 'audit', $auditId, $auditId, ['formato' => 'pdf']);
        $safe = preg_replace('/[^A-Za-z0-9_-]+/', '_', $a['code']);
        return ['filename' => 'reporte-preliminar-' . $safe . '-' . date('Ymd') . '.pdf', 'content' => $pdf->output()];
    }
}
