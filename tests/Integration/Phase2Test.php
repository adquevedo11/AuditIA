<?php

declare(strict_types=1);

use App\AI\Orchestrator;
use App\Repositories\AnalysisRepository;
use function Tests\{actAs, app, assertSame, assertTrue, db, test};

/** Pruebas de las funcionalidades de la Fase 2. */

test('Análisis asíncrono: encolar deja estado pending con 6 pasos en espera', function (): void {
    actAs('auditor@auditia.test');
    $risk = (int) db()->scalar("SELECT r.id FROM risks r JOIN audits a ON a.id = r.audit_id WHERE a.code = 'AUD-2026-001' ORDER BY r.id LIMIT 1");
    $id = app(Orchestrator::class)->queue('risk_analyst', $risk);
    $row = app(AnalysisRepository::class)->find($id);
    assertSame('pending', $row['status']);
    $progress = json_decode((string) $row['progress'], true);
    assertSame(array_keys(Orchestrator::STEPS), array_keys($progress));
    assertTrue(!array_filter($progress, static fn ($s) => $s['status'] !== 'pending'));
    $GLOBALS['phase2_async'] = $id;
});

test('Análisis asíncrono: execute completa todos los pasos y no se ejecuta dos veces', function (): void {
    actAs('auditor@auditia.test');
    $id = (int) $GLOBALS['phase2_async'];
    $orch = app(Orchestrator::class);
    assertTrue($orch->execute($id), 'la primera ejecución debe reclamar el análisis');
    assertSame(false, $orch->execute($id), 'la segunda ejecución no debe repetir el análisis');
    $row = app(AnalysisRepository::class)->find($id);
    assertSame('pending_review', $row['status']);
    $progress = json_decode((string) $row['progress'], true);
    assertTrue(!array_filter($progress, static fn ($s) => $s['status'] !== 'done'), 'todos los pasos deben quedar completados');
    assertSame(1, (int) db()->scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'ai.analysis.completed' AND entity_id = ?", [$id]));
});

test('Análisis asíncrono: ejecución interrumpida se marca como error recuperable', function (): void {
    actAs('auditor@auditia.test');
    $ev = (int) db()->scalar("SELECT e.id FROM evidence e JOIN audits a ON a.id = e.audit_id WHERE a.code = 'AUD-2026-001' ORDER BY e.id LIMIT 1");
    $orch = app(Orchestrator::class);
    $id = $orch->queue('evidence_analyst', $ev);
    db()->execute("UPDATE ai_analyses SET status = 'running', started_at = ? WHERE id = ?", [date('Y-m-d H:i:s', time() - 900), $id]);
    assertTrue($orch->recoverStale(300) >= 1);
    $row = app(AnalysisRepository::class)->find($id);
    assertSame('failed', $row['status']);
    assertSame('interrupted', $row['error_code']);
});

test('Organizaciones: crear, nombre duplicado rechazado y auditoría vinculada por ID', function (): void {
    actAs('auditor@auditia.test');
    $svc = app(App\Services\OrganizationService::class);
    $orgId = $svc->create(['name' => 'Organización Fase 2', 'identifier' => 'F2-001', 'status' => 'active', 'contact_email' => 'contacto@org-f2.test']);
    Tests\assertThrows(App\Exceptions\ValidationException::class, fn () => $svc->create(['name' => 'Organización Fase 2', 'status' => 'active']));
    Tests\assertThrows(App\Exceptions\ValidationException::class, fn () => $svc->create(['name' => 'Otra', 'identifier' => 'F2-001', 'status' => 'active']));
    $auditId = app(App\Services\AuditService::class)->create(Tests\auditInput(['organization_id' => (string) $orgId, 'auditee_organization' => null]));
    $row = db()->first('SELECT organization_id, auditee_organization FROM audits WHERE id = ?', [$auditId]);
    assertSame($orgId, (int) $row['organization_id']);
    assertSame('Organización Fase 2', $row['auditee_organization']);
    $GLOBALS['phase2_org'] = $orgId;
});

test('Organizaciones: no se desactiva con auditorías en curso; el renombrado conserva la instantánea histórica', function (): void {
    actAs('auditor@auditia.test');
    $svc = app(App\Services\OrganizationService::class);
    $id = (int) $GLOBALS['phase2_org'];
    Tests\assertThrows(App\Exceptions\BusinessRuleException::class, fn () => $svc->update($id, ['name' => 'Organización Fase 2', 'status' => 'inactive']));
    $svc->update($id, ['name' => 'Organización Fase 2 Renombrada', 'status' => 'active']);
    assertSame('Organización Fase 2', db()->scalar('SELECT auditee_organization FROM audits WHERE organization_id = ? LIMIT 1', [$id]));
});

test('Organizaciones: auditoría con organización inexistente o inactiva es rechazada', function (): void {
    actAs('auditor@auditia.test');
    db()->execute("INSERT INTO organizations (name, status) VALUES ('Org inactiva F2', 'inactive')");
    $inactive = (string) db()->scalar("SELECT id FROM organizations WHERE name = 'Org inactiva F2'");
    $svc = app(App\Services\AuditService::class);
    Tests\assertThrows(App\Exceptions\ValidationException::class, fn () => $svc->create(Tests\auditInput(['organization_id' => $inactive, 'auditee_organization' => null])));
    Tests\assertThrows(App\Exceptions\ValidationException::class, fn () => $svc->create(Tests\auditInput(['organization_id' => '999999', 'auditee_organization' => null])));
});
