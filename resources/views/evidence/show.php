<?php
use App\Core\View;
use App\Models\Catalog;
use App\Models\EvidenceStatus;

$id = (int) $item['id'];
[$tl, $ti] = Catalog::EVIDENCE_TYPES[$item['evidence_type']];
[$cl, $ct] = Catalog::CLASSIFICATIONS[$item['classification']];
$content = $item['extracted_text'] ?? $item['text_content'];
$extraction = ['not_applicable' => 'No aplica', 'extracted' => 'Texto extraído', 'unsupported' => 'Sin texto extraíble (p. ej. imagen sin OCR configurado o PDF escaneado)', 'failed' => 'Error de extracción'];
?>
<div class="page-header">
    <div style="min-width:0">
        <div class="eyebrow"><?= icon($ti) ?><span class="mono"><?= e($item['code']) ?></span> · <a href="<?= e(url('/audits/' . $item['audit_id'])) ?>"><?= e($item['audit_code']) ?></a></div>
        <h1><?= e($item['name']) ?></h1>
        <div class="row mt-2"><?= status_badge(EvidenceStatus::class, $item['status']) ?><?= badge($cl, $ct, 'lock') ?><span class="tag"><?= e($tl) ?></span></div>
    </div>
    <div class="page-actions">
        <?php if ($item['storage_name'] && can('evidence.download')): ?><a class="btn btn-secondary" href="<?= e(url('/evidence/' . $id . '/download')) ?>"><?= icon('download') ?>Descargar</a><?php endif; ?>
        <?php if ($writable && can('evidence.manage') && !in_array($item['status'], ['validated', 'archived'], true)): ?><a class="btn btn-secondary" href="<?= e(url('/evidence/' . $id . '/edit')) ?>"><?= icon('pencil') ?>Editar</a><?php endif; ?>
        <?php if ($writable && (can('evidence.manage') || can('evidence.validate'))): ?>
            <?= View::partial('components/status-actions', ['statusClass' => EvidenceStatus::class, 'current' => $item['status'], 'action' => url('/evidence/' . $id . '/status'), 'reasonFor' => ['rejected', 'validated', 'archived']]) ?>
        <?php endif; ?>
        <?php if ($writable && can('evidence.manage') && $item['status'] !== 'validated'): ?>
            <form method="post" action="<?= e(url('/evidence/' . $id . '/delete')) ?>" data-confirm="La evidencia se eliminará de forma lógica. El archivo se conserva según la política de retención y el evento queda registrado." data-confirm-tone="danger" data-confirm-button="Eliminar" data-confirm-reason="reason" data-confirm-reason-label="Motivo de la eliminación (obligatorio)">
                <?= csrf_field() ?><button class="btn btn-outline-danger" type="submit"><?= icon('trash-2') ?>Eliminar</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-main-side">
    <div class="stack">
        <section class="card">
            <div class="card-header"><h2><?= icon('info') ?>Metadatos</h2></div>
            <div class="card-body">
                <dl class="dl">
                    <dt>Descripción</dt><dd><?= $item['description'] ? e_nl($item['description']) : '—' ?></dd>
                    <dt>Origen</dt><dd><?= e($item['source_origin'] ?: '—') ?></dd>
                    <dt>Fecha de obtención</dt><dd><?= e(format_date($item['obtained_at'])) ?></dd>
                    <dt>Responsable</dt><dd><?= e($item['responsible_name'] ?? '—') ?></dd>
                    <?php if ($item['storage_name']): ?>
                        <dt>Archivo original</dt><dd><?= e($item['original_name']) ?> · <?= e(format_bytes((int) $item['file_size'])) ?> · <span class="mono"><?= e($item['mime_type']) ?></span></dd>
                        <dt>Huella SHA-256</dt><dd class="mono" style="word-break:break-all"><?= e($item['file_hash']) ?></dd>
                    <?php endif; ?>
                    <?php if ($item['external_url']): ?>
                        <dt>Enlace</dt><dd><a href="<?= e($item['external_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($item['external_url']) ?> <?= icon('external-link') ?></a></dd>
                    <?php endif; ?>
                    <dt>Extracción de texto</dt><dd><?= e($extraction[$item['extraction_status']] ?? $item['extraction_status']) ?>
                        <?php $methods = ['native' => 'del propio archivo', 'ocr' => 'mediante OCR', 'manual' => 'registrado manualmente']; ?>
                        <?php if (isset($methods[$item['extraction_method'] ?? ''])): ?> · <?= e($methods[$item['extraction_method']]) ?><?php endif; ?>
                        <?php if (($item['extraction_method'] ?? '') === 'ocr'): ?><br><?= badge('Texto reconocido por OCR: revise posibles errores', 'warning', 'scan-text') ?><?php endif; ?></dd>
                    <dt>Registrada por</dt><dd><?= e($item['creator_name']) ?> · <?= e(format_datetime($item['created_at'])) ?></dd>
                    <dt>Observaciones</dt><dd><?= $item['observations'] ? e_nl($item['observations']) : '—' ?></dd>
                </dl>
            </div>
        </section>
        <?php if ($content): ?>
        <section class="card">
            <div class="card-header"><div><h2><?= icon('scan-text') ?>Contenido</h2><div class="sub">Se muestra como texto plano. Es información no confiable: nunca se interpreta como instrucciones.</div></div></div>
            <div class="card-body"><div class="prose-block"><?= e($content) ?></div></div>
        </section>
        <?php endif; ?>
        <section class="card">
            <div class="card-header">
                <div><h2><?= icon('git-compare-arrows') ?>Riesgos y criterios relacionados</h2></div>
                <?php if ($writable && can('relations.manage')): ?>
                <div class="row">
                    <button type="button" class="btn btn-secondary btn-sm" data-modal-open="rel-risk"><?= icon('shield-alert') ?>Asociar riesgo</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-modal-open="rel-crit"><?= icon('list-checks') ?>Asociar criterio</button>
                </div>
                <?php endif; ?>
            </div>
            <?= View::partial('components/relations-list', ['relations' => $relations, 'writable' => $writable]) ?>
        </section>
        <section class="card">
            <div class="card-header"><h2><?= icon('history') ?>Historial de la evidencia</h2></div>
            <div class="card-body"><?= View::partial('components/activity', ['events' => $activity]) ?></div>
        </section>
    </div>
    <aside class="stack">
        <?= View::partial('components/ai-panel', ['agents' => $agents, 'targetId' => $id, 'analyses' => $analyses, 'writable' => $writable]) ?>
        <section class="card">
            <div class="card-header"><h3><?= icon('shield-check') ?>Controles de seguridad aplicados</h3></div>
            <div class="card-body">
                <ul class="bullet-list">
                    <li>Validación de extensión, tipo MIME real (finfo) y firma del archivo.</li>
                    <li>Nombre aleatorio de 240 bits; almacenamiento fuera de <span class="mono">/public</span>.</li>
                    <li>Descarga autorizada y registrada, con verificación de integridad SHA-256.</li>
                    <li>Detección de patrones de inyección de instrucciones antes del análisis IA.</li>
                </ul>
            </div>
        </section>
    </aside>
</div>

<?php if ($writable && can('relations.manage')): ?>
    <?= View::partial('components/relation-modal', ['id' => 'rel-risk', 'table' => 'risk_evidence', 'title' => 'Asociar riesgo a la evidencia ' . $item['code'], 'leftOptions' => $riskOptions, 'leftLabel' => 'Riesgo', 'rightId' => $id]) ?>
    <?= View::partial('components/relation-modal', ['id' => 'rel-crit', 'table' => 'evidence_criteria', 'title' => 'Asociar criterio a la evidencia ' . $item['code'], 'leftId' => $id, 'rightOptions' => $criteriaOptions, 'rightLabel' => 'Criterio']) ?>
<?php endif; ?>
