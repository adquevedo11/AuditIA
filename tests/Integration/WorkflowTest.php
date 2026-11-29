<?php

declare(strict_types=1);

use App\AI\Orchestrator;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Models\Catalog;
use App\Repositories\AnalysisRepository;
use App\Repositories\RelationRepository;
use App\Services\AuditService;
use App\Services\EvidenceService;
use App\Services\ProgressService;
use App\Services\RelationService;
use App\Services\ReviewService;
use App\Services\RiskService;
use function Tests\{actAs, app, assertContains, assertSame, assertThrows, assertTrue, auditInput, db, evidenceInput, riskInput, test, tmpUpload};

/** Estado compartido del flujo (los casos se ejecutan en orden). */
final class Flow
{
    public static int $audit = 0;
    public static int $otherAudit = 0;
    public static int $risk = 0;
    public static int $evidence = 0;
    public static int $evidenceOther = 0;
    public static int $evAnalysis = 0;
}

const EVIDENCE_TEXT = "Registro de copias de seguridad del primer trimestre.\nLas copias de seguridad diarias del ERP se ejecutaron correctamente durante enero de 2026.\nLa prueba de restauración semestral está pendiente y no se ha documentado.\nLas copias se almacenan cifradas y una copia se mantiene fuera de línea.";

test('Crear auditoría con criterios y equipo (responsable = líder)', function (): void {
    actAs('auditor@auditia.test');
    $crit = (string) db()->scalar("SELECT c.id FROM criteria c JOIN knowledge_sources s ON s.id = c.source_id WHERE s.code = 'POL-SI-001' AND c.code = 'POL-7'");
    $member = (string) db()->scalar("SELECT id FROM users WHERE email = 'revisor@auditia.test'");
    Flow::$audit = app(AuditService::class)->create(auditInput(['criteria_ids' => [$crit], 'member_ids' => [$member]]));
    assertTrue(Flow::$audit > 0);
    assertSame('planning', db()->scalar('SELECT status FROM audits WHERE id = ?', [Flow::$audit]));
    assertSame(2, (int) db()->scalar('SELECT COUNT(*) FROM audit_members WHERE audit_id = ?', [Flow::$audit]));
    assertSame('lead', db()->scalar('SELECT member_role FROM audit_members m JOIN users u ON u.id = m.user_id WHERE audit_id = ? AND u.email = ?', [Flow::$audit, 'auditor@auditia.test']));
    assertSame(1, (int) db()->scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'audit.created' AND entity_id = ?", [Flow::$audit]));
    Flow::$otherAudit = app(AuditService::class)->create(auditInput());
});

test('Código de auditoría duplicado y fechas invertidas son rechazados', function (): void {
    actAs('auditor@auditia.test');
    $code = db()->scalar('SELECT code FROM audits WHERE id = ?', [Flow::$audit]);
    assertThrows(ValidationException::class, fn () => app(AuditService::class)->create(auditInput(['code' => $code])));
    assertThrows(ValidationException::class, fn () => app(AuditService::class)->create(auditInput(['start_date' => '2026-05-01', 'end_date' => '2026-01-01'])));
});

test('Transición de estado inválida de auditoría lanza BusinessRuleException', function (): void {
    actAs('auditor@auditia.test');
    assertThrows(BusinessRuleException::class, fn () => app(AuditService::class)->changeStatus(Flow::$audit, 'completed', null));
    app(AuditService::class)->changeStatus(Flow::$audit, 'in_progress', 'Inicio');
    assertSame('in_progress', db()->scalar('SELECT status FROM audits WHERE id = ?', [Flow::$audit]));
});

test('Crear riesgo calcula score y nivel con la matriz', function (): void {
    actAs('auditor@auditia.test');
    Flow::$risk = app(RiskService::class)->create(riskInput(Flow::$audit));
    $row = db()->first('SELECT r.score, l.code FROM risks r JOIN risk_levels l ON l.id = r.risk_level_id WHERE r.id = ?', [Flow::$risk]);
    assertSame(15, (int) $row['score']);
    assertSame('high', $row['code']);
});

test('Transiciones de riesgo: válida, inválida y cierre sin tratamiento', function (): void {
    actAs('auditor@auditia.test');
    $svc = app(RiskService::class);
    assertThrows(BusinessRuleException::class, fn () => $svc->changeStatus(Flow::$risk, 'closed', null));
    $id = $svc->create(riskInput(Flow::$audit, ['treatment' => 'pending']));
    $svc->changeStatus($id, 'pending_review', null);
    $svc->changeStatus($id, 'validated', 'ok');
    assertThrows(BusinessRuleException::class, fn () => $svc->changeStatus($id, 'closed', null));
});

test('Usuario no miembro de la auditoría no puede cambiar el estado de sus riesgos', function (): void {
    actAs('auditor2@auditia.test');
    // auditor2 no es miembro de esta auditoría: se responde 404 (no revela existencia)
    assertThrows(\App\Exceptions\NotFoundException::class, fn () => app(RiskService::class)->changeStatus(Flow::$risk, 'in_analysis', null));
});

test('Crear evidencia con archivo TXT: almacenamiento seguro, hash y extracción', function (): void {
    actAs('auditor@auditia.test');
    Flow::$evidence = app(EvidenceService::class)->create(evidenceInput(Flow::$audit), tmpUpload('registro copias.txt', EVIDENCE_TEXT), false);
    $row = db()->first('SELECT * FROM evidence WHERE id = ?', [Flow::$evidence]);
    assertTrue((bool) preg_match('/^[a-f0-9]{60}\.txt$/', $row['storage_name']), 'nombre aleatorio');
    assertSame('registro copias.txt', $row['original_name']);
    assertSame(64, strlen($row['file_hash']));
    assertSame('extracted', $row['extraction_status']);
    assertSame('pending_analysis', $row['status']);
    assertContains('restauración', $row['extracted_text']);
    assertTrue(is_file(BASE_PATH . '/storage/uploads/' . $row['storage_name']));
    Flow::$evidenceOther = app(EvidenceService::class)->create(evidenceInput(Flow::$otherAudit, ['evidence_type' => 'text', 'text_content' => 'Texto de otra auditoría']), null, false);
});

test('Evidencia sin archivo, enlace ni texto es rechazada', function (): void {
    actAs('auditor@auditia.test');
    assertThrows(ValidationException::class, fn () => app(EvidenceService::class)->create(evidenceInput(Flow::$audit), null, false));
});

test('Rechazar evidencia exige motivo; revisor puede validar', function (): void {
    actAs('auditor@auditia.test');
    $id = app(EvidenceService::class)->create(evidenceInput(Flow::$audit, ['evidence_type' => 'text', 'text_content' => 'Contenido de prueba suficiente']), null, false);
    app(EvidenceService::class)->changeStatus($id, 'pending_review', null);
    actAs('revisor@auditia.test');
    assertThrows(ValidationException::class, fn () => app(EvidenceService::class)->changeStatus($id, 'rejected', ''));
    app(EvidenceService::class)->changeStatus($id, 'validated', 'Correcta');
    assertSame('validated', db()->scalar('SELECT status FROM evidence WHERE id = ?', [$id]));
});

test('Relaciones: creación, duplicado y evidencia de otra auditoría', function (): void {
    actAs('auditor@auditia.test');
    $svc = app(RelationService::class);
    $id = $svc->create('risk_evidence', Flow::$risk, Flow::$evidence, ['relation_type' => 'supports']);
    assertTrue($id > 0);
    assertThrows(BusinessRuleException::class, fn () => $svc->create('risk_evidence', Flow::$risk, Flow::$evidence));
    assertThrows(ValidationException::class, fn () => $svc->create('risk_evidence', Flow::$risk, Flow::$evidenceOther));
    assertThrows(ValidationException::class, fn () => $svc->create('users', Flow::$risk, 1));
    assertThrows(ValidationException::class, fn () => $svc->create('risk_evidence', Flow::$risk, Flow::$evidence + 100000));
    $svc->changeStatus('risk_evidence', $id, 'validated', 'ok');
    assertThrows(BusinessRuleException::class, fn () => $svc->delete('risk_evidence', $id));
    assertThrows(BusinessRuleException::class, fn () => $svc->changeStatus('risk_evidence', $id, 'suggested', null));
});

test('Orquestador (demo): análisis de evidencia queda pendiente de revisión con sugerencias y referencias', function (): void {
    actAs('auditor@auditia.test');
    Flow::$evAnalysis = app(Orchestrator::class)->run('evidence_analyst', Flow::$evidence);
    $a = db()->first('SELECT * FROM ai_analyses WHERE id = ?', [Flow::$evAnalysis]);
    assertSame('pending_review', $a['status'], (string) $a['error_message']);
    assertSame('demo', $a['execution_mode']);
    $result = json_decode($a['result'], true);
    assertSame(true, $result['requires_human_review']);
    assertSame(null, $result['confidence_indicator']);
    assertContains('no se ejecutó ningún modelo', implode(' ', $result['limitations']));
    assertTrue((int) db()->scalar('SELECT COUNT(*) FROM ai_suggestions WHERE analysis_id = ?', [Flow::$evAnalysis]) > 0, 'sugerencias');
    assertTrue((int) db()->scalar('SELECT COUNT(*) FROM ai_analysis_references WHERE analysis_id = ?', [Flow::$evAnalysis]) > 0, 'referencias');
    assertSame('pending_review', db()->scalar('SELECT status FROM evidence WHERE id = ?', [Flow::$evidence]));
    $obs = implode(' ', array_column($result['observations'], 'text'));
    assertContains('pendiente', $obs);
});

test('Orquestador (demo): riesgo, correlación y consolidación', function (): void {
    actAs('auditor@auditia.test');
    $orc = app(Orchestrator::class);
    foreach ([['risk_analyst', Flow::$risk], ['correlation_analyst', Flow::$audit], ['consolidation_assistant', Flow::$audit]] as [$slug, $target]) {
        $id = $orc->run($slug, $target);
        $a = db()->first('SELECT status, result, error_message FROM ai_analyses WHERE id = ?', [$id]);
        assertSame('pending_review', $a['status'], "{$slug}: " . $a['error_message']);
        $r = json_decode($a['result'], true);
        assertTrue(trim($r['summary']) !== '', "{$slug} resumen");
        if ($slug === 'consolidation_assistant') {
            assertTrue(count($r['draft_sections']) >= 4, 'secciones del borrador');
            assertContains('BORRADOR', $r['summary']);
            assertSame([], $r['suggested_relationships']);
        }
    }
    assertSame('in_analysis', db()->scalar('SELECT status FROM risks WHERE id = ?', [Flow::$risk]));
});

test('Orquestador: agente inexistente, objetivo inexistente y agente desactivado', function (): void {
    actAs('auditor@auditia.test');
    $orc = app(Orchestrator::class);
    assertThrows(BusinessRuleException::class, fn () => $orc->run('agente_falso', Flow::$risk));
    assertThrows(\App\Exceptions\NotFoundException::class, fn () => $orc->run('risk_analyst', 99999999));
    db()->execute("UPDATE ai_agents SET status = 'inactive' WHERE slug = 'correlation_analyst'");
    try {
        assertThrows(BusinessRuleException::class, fn () => $orc->run('correlation_analyst', Flow::$audit));
    } finally {
        db()->execute("UPDATE ai_agents SET status = 'active' WHERE slug = 'correlation_analyst'");
    }
});

test('Auditoría no puede finalizar con análisis pendientes de revisión', function (): void {
    actAs('auditor@auditia.test');
    app(AuditService::class)->changeStatus(Flow::$audit, 'in_review', null);
    $e = assertThrows(BusinessRuleException::class, fn () => app(AuditService::class)->changeStatus(Flow::$audit, 'completed', null));
    assertContains('pendientes de revisión', $e->getMessage());
});

test('Revisión humana: reject sin nota falla; accept/modify/reject registran decisión', function (): void {
    actAs('auditor@auditia.test');
    $review = app(ReviewService::class);
    $suggestions = app(AnalysisRepository::class)->suggestions(Flow::$evAnalysis);
    $rec = array_values(array_filter($suggestions, static fn ($s) => $s['suggestion_type'] === 'recommendation'));
    assertTrue(count($rec) >= 1);
    assertThrows(ValidationException::class, fn () => $review->decide((int) $rec[0]['id'], 'reject', ''));
    assertThrows(ValidationException::class, fn () => $review->decide((int) $rec[0]['id'], 'hack', 'x'));

    assertThrows(BusinessRuleException::class, fn () => $review->markReviewed(Flow::$evAnalysis, null), 'pendientes impiden marcar revisado');

    foreach ($suggestions as $i => $s) {
        $payload = json_decode((string) $s['payload'], true);
        if ($s['suggestion_type'] === 'relationship') {
            if ($i % 2 === 0) {
                $r = $review->decide((int) $s['id'], 'accept', null);
                assertTrue($r['relation_id'] > 0, 'relación creada');
                $rel = app(RelationRepository::class)->findInTable($payload['relation'], $r['relation_id']);
                assertSame('ai_suggested', $rel['origin']);
                assertSame((int) Flow::$evAnalysis, (int) $rel['analysis_id']);
            } else {
                $type = array_key_last(Catalog::RELATION_TYPES[$payload['relation']]);
                $r = $review->decide((int) $s['id'], 'modify', 'Ajuste', ['relation_type' => $type]);
                assertSame('modified', $r['status']);
            }
        } elseif ($i % 2 === 0) {
            $review->decide((int) $s['id'], 'reject', 'No aplica');
        } else {
            assertThrows(ValidationException::class, fn () => $review->decide((int) $s['id'], 'modify', null, ['text' => '']));
            $review->decide((int) $s['id'], 'modify', null, ['text' => 'Texto modificado por el auditor']);
        }
    }
    assertThrows(BusinessRuleException::class, fn () => $review->decide((int) $suggestions[0]['id'], 'accept', null), 'ya decidida');
    $reviews = (int) db()->scalar("SELECT COUNT(*) FROM ai_reviews WHERE analysis_id = ? AND action IN ('accept','modify','reject')", [Flow::$evAnalysis]);
    assertSame(count($suggestions), $reviews);
    $review->comment(Flow::$evAnalysis, 'Observación del auditor');
    $review->markReviewed(Flow::$evAnalysis, 'Completo');
    assertSame('reviewed', db()->scalar('SELECT status FROM ai_analyses WHERE id = ?', [Flow::$evAnalysis]));
    assertThrows(BusinessRuleException::class, fn () => $review->markReviewed(Flow::$evAnalysis, null));
});

test('ai_reviews es de solo inserción (trigger)', function (): void {
    assertThrows(\PDOException::class, fn () => db()->execute('UPDATE ai_reviews SET comment = ? WHERE analysis_id = ?', ['x', Flow::$evAnalysis]));
});

test('ProgressService: 5 componentes y porcentaje entre 0 y 100', function (): void {
    $p = app(ProgressService::class)->forAudit(Flow::$audit);
    assertSame(5, count($p['components']));
    assertTrue($p['percent'] >= 0 && $p['percent'] <= 100);
    $keys = array_column($p['components'], 'key');
    assertSame(['planning', 'risks', 'evidence', 'coverage', 'ai_review'], $keys);
    assertSame(1.0, (float) $p['components'][0]['ratio'], 'planificación completa');
    $empty = app(ProgressService::class)->forAudit(Flow::$otherAudit);
    assertSame(false, $empty['components'][4]['applies'], 'sin análisis → componente IA no aplica');
});

test('Auditoría finalizada no admite modificaciones', function (): void {
    actAs('auditor@auditia.test');
    $id = app(AuditService::class)->create(auditInput());
    foreach (['in_progress', 'in_review', 'completed'] as $st) {
        app(AuditService::class)->changeStatus($id, $st, null);
    }
    assertThrows(ForbiddenException::class, fn () => app(RiskService::class)->create(riskInput($id)));
    assertThrows(ForbiddenException::class, fn () => app(AuditService::class)->update($id, auditInput()));
});
