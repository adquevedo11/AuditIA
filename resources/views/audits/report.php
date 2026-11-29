<?php
use App\Core\View;
use App\Models\AnalysisStatus;
use App\Models\AuditStatus;
use App\Models\Catalog;
use App\Models\EvidenceStatus;
use App\Models\RelationStatus;
use App\Models\RiskStatus;
use App\Models\SuggestionStatus;
?>
<div class="report">
    <div class="row-between no-print mb-3">
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/audits/' . $audit['id'])) ?>"><?= icon('arrow-left') ?>Volver al espacio de trabajo</a>
        <a class="btn btn-primary btn-sm" href="<?= e(url('/audits/' . $audit['id'] . '/report/pdf')) ?>"><?= icon('file-down') ?>Descargar PDF</a>
    </div>

    <div class="row-between" style="align-items:flex-start">
        <div>
            <div class="eyebrow" style="color:var(--brand-500);font-weight:650;font-size:.75rem;text-transform:uppercase;letter-spacing:.06em"><?= e(app_name()) ?> · Reporte preliminar</div>
            <h1 class="mt-1"><?= e($audit['name']) ?></h1>
            <p class="muted mt-1"><?= e($audit['code']) ?> · <?= e($audit['auditee_organization']) ?> · <?= e(format_date($audit['start_date'])) ?> – <?= e(format_date($audit['end_date'])) ?></p>
        </div>
        <div style="text-align:right"><?= status_badge(AuditStatus::class, $audit['status']) ?><div class="text-xs muted mt-1">Generado: <?= e(format_datetime($generated_at)) ?></div></div>
    </div>

    <div class="alert alert-warning mt-3"><?= icon('alert-triangle') ?><div><strong>Documento preliminar — BORRADOR</strong><?= e(setting('report_disclaimer', '')) ?></div></div>

    <div class="report-legend text-xs">
        <span class="report-block origin-registered" style="margin:0">Información registrada</span>
        <span class="report-block origin-ai" style="margin:0">Generado por IA (propuesta)</span>
        <span class="report-block origin-auditor" style="margin:0">Decisión del auditor</span>
    </div>

    <h2><?= icon('info') ?>1. Información de la auditoría</h2>
    <div class="report-block origin-registered">
        <dl class="dl">
            <dt>Objetivo</dt><dd><?= e_nl($audit['objective'] ?: '—') ?></dd>
            <dt>Alcance</dt><dd><?= e_nl($audit['scope'] ?: '—') ?></dd>
            <dt>Responsable</dt><dd><?= e($audit['responsible_name']) ?></dd>
            <dt>Equipo</dt><dd><?= e(implode(', ', array_map(static fn ($m) => $m['name'] . ' (' . Catalog::label(Catalog::MEMBER_ROLES, $m['member_role']) . ')', $members))) ?></dd>
            <dt>Progreso</dt><dd><?= e($progress['percent']) ?>% (<?= e(implode('; ', array_map(static fn ($c) => $c['label'] . ': ' . ($c['applies'] ? (int) round($c['ratio'] * 100) . '%' : 'N/A'), $progress['components']))) ?>)</dd>
        </dl>
    </div>

    <h2><?= icon('list-checks') ?>2. Criterios de referencia</h2>
    <?php if (!$criteria): ?><p class="muted">Sin criterios asociados.</p><?php else: ?>
    <table class="table table-compact"><thead><tr><th>Fuente</th><th>Código</th><th>Criterio</th></tr></thead><tbody>
        <?php foreach ($criteria as $c): ?><tr><td><?= e($c['source_code'] ?? 'Interno') ?></td><td class="mono"><?= e($c['code']) ?></td><td><?= e($c['name']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>

    <h2><?= icon('shield-alert') ?>3. Riesgos evaluados</h2>
    <div class="grid" style="grid-template-columns: minmax(0,1fr) 280px; align-items:start">
        <table class="table table-compact"><thead><tr><th>Código</th><th>Riesgo</th><th>P×I</th><th>Nivel</th><th>Tratamiento</th><th>Estado</th></tr></thead><tbody>
            <?php foreach ($risks as $r): ?>
                <tr><td class="mono"><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td><td class="mono"><?= e($r['probability']) ?>×<?= e($r['impact']) ?></td><td><?= risk_level_badge($r['level_label'], $r['level_color'], (int) $r['score']) ?></td><td><?= e(Catalog::label(Catalog::TREATMENTS, $r['treatment'])) ?></td><td><?= e(RiskStatus::label($r['status'])) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$risks): ?><tr><td colspan="6" class="muted">Sin riesgos registrados.</td></tr><?php endif; ?>
        </tbody></table>
        <div><?= View::partial('components/risk-matrix', ['grid' => $matrix, 'levels' => $levels]) ?></div>
    </div>

    <h2><?= icon('folder-open') ?>4. Evidencias</h2>
    <table class="table table-compact"><thead><tr><th>Código</th><th>Evidencia</th><th>Tipo</th><th>Obtenida</th><th>Estado</th></tr></thead><tbody>
        <?php foreach ($evidence as $ev): ?>
            <tr><td class="mono"><?= e($ev['code']) ?></td><td><?= e($ev['name']) ?></td><td><?= e(Catalog::label(Catalog::EVIDENCE_TYPES, $ev['evidence_type'])) ?></td><td><?= e(format_date($ev['obtained_at'])) ?></td><td><?= e(EvidenceStatus::label($ev['status'])) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$evidence): ?><tr><td colspan="5" class="muted">Sin evidencias.</td></tr><?php endif; ?>
    </tbody></table>

    <h2><?= icon('git-compare-arrows') ?>5. Cobertura riesgo–evidencia–criterio (relaciones confirmadas)</h2>
    <table class="table table-compact"><thead><tr><th>Riesgo</th><th>Evidencias que lo soportan</th><th>Criterios asociados</th></tr></thead><tbody>
        <?php foreach ($coverage as $row): ?>
            <tr>
                <td><strong class="mono"><?= e($row['risk']['code']) ?></strong> <?= e($row['risk']['name']) ?></td>
                <td><?= $row['evidence'] ? implode('<br>', array_map(static fn ($r) => e($r['right_code']) . ' · ' . e(Catalog::label(Catalog::RELATION_TYPES['risk_evidence'], $r['relation_type'])) . ' · ' . e(RelationStatus::label($r['status'])) . ($r['origin'] === 'ai_suggested' ? ' <span class="badge badge-ai">IA, aceptada por auditor</span>' : ''), $row['evidence'])) : '<span class="badge badge-warning">Sin evidencia</span>' ?></td>
                <td><?= $row['criteria'] ? e(implode(', ', array_column($row['criteria'], 'right_code'))) : '<span class="muted">—</span>' ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table>

    <h2><?= icon('sparkles') ?>6. Análisis asistidos por IA</h2>
    <?php if (!$analyses): ?><p class="muted">No se ejecutaron análisis.</p><?php else: ?>
    <table class="table table-compact"><thead><tr><th>#</th><th>Tipo</th><th>Elemento</th><th>Modo</th><th>Estado de revisión</th></tr></thead><tbody>
        <?php foreach ($analyses as $a): ?>
            <tr class="origin-ai"><td class="mono">#<?= e($a['id']) ?></td><td><?= e(Catalog::label(Catalog::ANALYSIS_TYPES, $a['analysis_type'])) ?></td><td><?= e($a['target_label']) ?></td><td><?= $a['execution_mode'] === 'demo' ? 'Demostración (simulación)' : e($a['model']) ?></td><td><?= e(AnalysisStatus::label($a['status'])) ?></td></tr>
        <?php endforeach; ?>
    </tbody></table>
    <?php if ($pending_suggestions): ?><div class="alert alert-warning mt-2"><?= icon('clock') ?><div><?= e($pending_suggestions) ?> sugerencias de IA siguen pendientes de decisión y NO se incluyen como resultados.</div></div><?php endif; ?>
    <?php endif; ?>

    <h2><?= icon('user-check') ?>7. Recomendaciones aceptadas por el auditor</h2>
    <?php if (!$accepted_recommendations): ?><p class="muted">El auditor no ha aceptado recomendaciones.</p><?php endif; ?>
    <?php foreach ($accepted_recommendations as $s): $mod = json_decode((string) $s['modified_payload'], true) ?: []; ?>
        <div class="report-block origin-auditor">
            <div><?= e($mod['text'] ?? $s['title']) ?></div>
            <div class="text-xs muted mt-1"><?= e(SuggestionStatus::label($s['status'])) ?> por <?= e($s['decided_by_name']) ?> el <?= e(format_datetime($s['decided_at'])) ?> · propuesta original del análisis #<?= e($s['analysis_id']) ?><?= $s['auditor_note'] ? ' · Nota: ' . e($s['auditor_note']) : '' ?></div>
        </div>
    <?php endforeach; ?>

    <h2><?= icon('x-circle') ?>8. Sugerencias rechazadas</h2>
    <?php if (!$rejected_suggestions): ?><p class="muted">Ninguna.</p><?php else: ?>
    <table class="table table-compact"><thead><tr><th>Sugerencia</th><th>Motivo del rechazo</th><th>Auditor</th></tr></thead><tbody>
        <?php foreach ($rejected_suggestions as $s): ?><tr><td><?= e($s['title']) ?></td><td><?= e($s['auditor_note']) ?></td><td><?= e($s['decided_by_name']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>

    <p class="text-xs muted mt-4">Este reporte consolida información registrada y decisiones del auditor. Las propuestas generadas por IA se identifican como tales y no constituyen hallazgos definitivos, conclusiones de cumplimiento ni certificaciones.</p>
</div>
