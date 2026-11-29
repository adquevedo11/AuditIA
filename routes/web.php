<?php

declare(strict_types=1);

use App\Controllers\AIController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\CriterionController;
use App\Controllers\DashboardController;
use App\Controllers\EvidenceController;
use App\Controllers\KnowledgeController;
use App\Controllers\OrganizationController;
use App\Controllers\RelationController;
use App\Controllers\RiskController;
use App\Controllers\SettingsController;
use App\Controllers\TraceabilityController;
use App\Core\Router;

/**
 * Definición de rutas. Todas las rutas (salvo login) exigen autenticación;
 * cada operación declara además el permiso RBAC necesario. La autorización
 * por recurso (acceso a la auditoría) se aplica en los servicios.
 * Todas las peticiones POST pasan por el middleware CSRF global.
 */
return static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $r->post('/login', [AuthController::class, 'login'], ['guest']);

    $r->group(['auth'], static function (Router $r): void {
        $r->post('/logout', [AuthController::class, 'logout']);
        $r->get('/', [DashboardController::class, 'index']);

        // Auditorías
        $r->get('/audits', [AuditController::class, 'index'], ['can:audits.view']);
        $r->get('/audits/create', [AuditController::class, 'create'], ['can:audits.create']);
        $r->post('/audits', [AuditController::class, 'store'], ['can:audits.create']);
        $r->get('/audits/{id}', [AuditController::class, 'show'], ['can:audits.view']);
        $r->get('/audits/{id}/edit', [AuditController::class, 'edit'], ['can:audits.edit']);
        $r->post('/audits/{id}', [AuditController::class, 'update'], ['can:audits.edit']);
        $r->post('/audits/{id}/status', [AuditController::class, 'status'], ['can:audits.status']);
        $r->post('/audits/{id}/criteria', [AuditController::class, 'attachCriterion'], ['can:audits.edit']);
        $r->post('/audits/{id}/criteria/{criterionId}/detach', [AuditController::class, 'detachCriterion'], ['can:audits.edit']);
        $r->get('/audits/{id}/report', [AuditController::class, 'report'], ['can:reports.view']);
        $r->get('/audits/{id}/report/pdf', [AuditController::class, 'reportPdf'], ['can:reports.view']);

        // Organizaciones auditadas
        $r->get('/organizations', [OrganizationController::class, 'index'], ['can:organizations.view']);
        $r->get('/organizations/create', [OrganizationController::class, 'create'], ['can:organizations.manage']);
        $r->post('/organizations', [OrganizationController::class, 'store'], ['can:organizations.manage']);
        $r->get('/organizations/{id}', [OrganizationController::class, 'show'], ['can:organizations.view']);
        $r->get('/organizations/{id}/edit', [OrganizationController::class, 'edit'], ['can:organizations.manage']);
        $r->post('/organizations/{id}', [OrganizationController::class, 'update'], ['can:organizations.manage']);

        // Riesgos
        $r->get('/risks',[RiskController::class, 'index'], ['can:risks.view']);
        $r->get('/risks/create', [RiskController::class, 'create'], ['can:risks.manage']);
        $r->post('/risks', [RiskController::class, 'store'], ['can:risks.manage']);
        $r->get('/risks/{id}', [RiskController::class, 'show'], ['can:risks.view']);
        $r->get('/risks/{id}/edit', [RiskController::class, 'edit'], ['can:risks.manage']);
        $r->post('/risks/{id}', [RiskController::class, 'update'], ['can:risks.manage']);
        $r->post('/risks/{id}/status', [RiskController::class, 'status'], ['can:risks.view']);
        $r->post('/risks/{id}/delete', [RiskController::class, 'destroy'], ['can:risks.manage']);

        // Evidencias
        $r->get('/evidence', [EvidenceController::class, 'index'], ['can:evidence.view']);
        $r->get('/evidence/create', [EvidenceController::class, 'create'], ['can:evidence.manage']);
        $r->post('/evidence', [EvidenceController::class, 'store'], ['can:evidence.manage']);
        $r->get('/evidence/{id}', [EvidenceController::class, 'show'], ['can:evidence.view']);
        $r->get('/evidence/{id}/edit', [EvidenceController::class, 'edit'], ['can:evidence.manage']);
        $r->post('/evidence/{id}', [EvidenceController::class, 'update'], ['can:evidence.manage']);
        $r->post('/evidence/{id}/status', [EvidenceController::class, 'status'], ['can:evidence.view']);
        $r->get('/evidence/{id}/download', [EvidenceController::class, 'download'], ['can:evidence.download']);
        $r->post('/evidence/{id}/delete', [EvidenceController::class, 'destroy'], ['can:evidence.manage']);

        // Criterios y controles
        $r->get('/criteria', [CriterionController::class, 'index'], ['can:criteria.view']);
        $r->get('/criteria/create', [CriterionController::class, 'create'], ['can:criteria.manage']);
        $r->post('/criteria', [CriterionController::class, 'store'], ['can:criteria.manage']);
        $r->get('/criteria/{id}', [CriterionController::class, 'show'], ['can:criteria.view']);
        $r->get('/criteria/{id}/edit', [CriterionController::class, 'edit'], ['can:criteria.manage']);
        $r->post('/criteria/{id}', [CriterionController::class, 'update'], ['can:criteria.manage']);

        // Base de conocimiento
        $r->get('/knowledge', [KnowledgeController::class, 'index'], ['can:knowledge.view']);
        $r->get('/knowledge/search', [KnowledgeController::class, 'search'], ['can:knowledge.view']);
        $r->get('/knowledge/sources/create', [KnowledgeController::class, 'create'], ['can:knowledge.manage']);
        $r->post('/knowledge/sources', [KnowledgeController::class, 'store'], ['can:knowledge.manage']);
        $r->get('/knowledge/sources/{id}', [KnowledgeController::class, 'show'], ['can:knowledge.view']);
        $r->get('/knowledge/sources/{id}/edit', [KnowledgeController::class, 'edit'], ['can:knowledge.manage']);
        $r->post('/knowledge/sources/{id}', [KnowledgeController::class, 'update'], ['can:knowledge.manage']);
        $r->post('/knowledge/sources/{id}/fragments', [KnowledgeController::class, 'addFragment'], ['can:knowledge.manage']);
        $r->post('/knowledge/fragments/{id}/delete', [KnowledgeController::class, 'deleteFragment'], ['can:knowledge.manage']);

        // Relaciones
        $r->post('/relations', [RelationController::class, 'store'], ['can:relations.manage']);
        $r->post('/relations/{slug}/{id}/status', [RelationController::class, 'status'], ['can:relations.manage']);
        $r->post('/relations/{slug}/{id}/delete', [RelationController::class, 'destroy'], ['can:relations.manage']);

        // Centro de análisis IA
        $r->get('/ai', [AIController::class, 'index'], ['can:ai.view']);
        $r->post('/ai/run', [AIController::class, 'run'], ['can:ai.run']);
        $r->get('/ai/analyses/{id}', [AIController::class, 'show'], ['can:ai.view']);
        $r->get('/ai/analyses/{id}/status', [AIController::class, 'status'], ['can:ai.view']);
        $r->post('/ai/analyses/{id}/execute', [AIController::class, 'execute'], ['can:ai.run']);
        $r->post('/ai/suggestions/{id}/decide', [AIController::class, 'decide'], ['can:ai.review']);
        $r->post('/ai/analyses/{id}/comment', [AIController::class, 'comment'], ['can:ai.review']);
        $r->post('/ai/analyses/{id}/reviewed', [AIController::class, 'markReviewed'], ['can:ai.review']);
        $r->post('/ai/analyses/{id}/rerun', [AIController::class, 'rerun'], ['can:ai.run']);

        // Trazabilidad
        $r->get('/traceability', [TraceabilityController::class, 'index'], ['can:logs.view']);
        $r->post('/traceability/verify', [TraceabilityController::class, 'verify'], ['can:logs.verify']);

        // Configuración
        $r->get('/settings', [SettingsController::class, 'index']);
        $r->post('/settings/password', [SettingsController::class, 'password']);
        $r->post('/settings/platform', [SettingsController::class, 'platform'], ['can:settings.manage']);
        $r->post('/settings/risk-levels', [SettingsController::class, 'riskLevels'], ['can:settings.manage']);
        $r->post('/settings/agents/{id}/toggle', [SettingsController::class, 'toggleAgent'], ['can:settings.manage']);
        $r->post('/settings/users', [SettingsController::class, 'storeUser'], ['can:users.manage']);
        $r->post('/settings/users/{id}/status', [SettingsController::class, 'userStatus'], ['can:users.manage']);
    });
};
