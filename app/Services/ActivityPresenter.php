<?php

declare(strict_types=1);

namespace App\Services;

/** Traduce códigos de evento de trazabilidad a descripciones legibles. */
final class ActivityPresenter
{
    private const LABELS = [
        'auth.login' => 'Inicio de sesión',
        'auth.logout' => 'Cierre de sesión',
        'auth.login_failed' => 'Intento de inicio de sesión fallido',
        'auth.login_blocked' => 'Inicio de sesión bloqueado por intentos fallidos',
        'auth.password_changed' => 'Cambio de contraseña',
        'auth.password_change_failed' => 'Cambio de contraseña rechazado',
        'audit.created' => 'Auditoría creada',
        'audit.updated' => 'Auditoría modificada',
        'audit.status_changed' => 'Cambio de estado de auditoría',
        'audit.criterion_attached' => 'Criterio asociado a la auditoría',
        'audit.criterion_detached' => 'Criterio desvinculado de la auditoría',
        'organization.created' => 'Organización registrada',
        'organization.updated' => 'Organización modificada',
        'risk.created' => 'Riesgo registrado',
        'risk.updated' => 'Riesgo modificado',
        'risk.status_changed' => 'Cambio de estado de riesgo',
        'risk.deleted' => 'Riesgo eliminado (lógico)',
        'evidence.created' => 'Evidencia cargada',
        'evidence.updated' => 'Evidencia modificada',
        'evidence.status_changed' => 'Cambio de estado de evidencia',
        'evidence.downloaded' => 'Descarga de evidencia',
        'evidence.download_denied' => 'Descarga de evidencia denegada',
        'evidence.deleted' => 'Evidencia eliminada (lógico)',
        'criterion.created' => 'Criterio creado',
        'criterion.updated' => 'Criterio modificado',
        'knowledge.source_created' => 'Fuente de conocimiento registrada',
        'knowledge.source_updated' => 'Fuente de conocimiento modificada',
        'knowledge.fragment_added' => 'Fragmento autorizado incorporado',
        'knowledge.fragment_deleted' => 'Fragmento eliminado',
        'relation.created' => 'Relación creada',
        'relation.status_changed' => 'Cambio de estado de relación',
        'relation.deleted' => 'Relación eliminada',
        'ai.analysis.requested' => 'Análisis de IA solicitado',
        'ai.analysis.completed' => 'Análisis de IA completado',
        'ai.analysis.failed' => 'Error en análisis de IA',
        'ai.analysis.reviewed' => 'Análisis de IA revisado por el auditor',
        'ai.analysis.commented' => 'Observación del auditor sobre análisis',
        'ai.suggestion.accepted' => 'Sugerencia de IA aceptada',
        'ai.suggestion.modified' => 'Sugerencia de IA modificada',
        'ai.suggestion.rejected' => 'Sugerencia de IA rechazada',
        'ai.rate_limited' => 'Límite de análisis alcanzado',
        'settings.updated' => 'Configuración de la plataforma modificada',
        'settings.risk_matrix_updated' => 'Matriz de riesgo modificada',
        'settings.agent_toggled' => 'Estado de agente modificado',
        'settings.user_created' => 'Usuario creado',
        'settings.user_status' => 'Estado de usuario modificado',
        'security.access_denied' => 'Acceso denegado',
        'security.log_verified' => 'Verificación de integridad de la trazabilidad',
        'report.viewed' => 'Consulta del reporte preliminar',
        'report.exported' => 'Exportación del reporte preliminar (PDF)',
    ];

    public static function describe(array $event): string
    {
        $label = self::LABELS[$event['action']] ?? $event['action'];
        $meta = json_decode((string) ($event['metadata'] ?? ''), true) ?: [];
        $detail = $meta['code'] ?? (isset($meta['estado_nuevo']) ? '→ ' . self::stateLabel((string) $meta['estado_nuevo'], (string) ($event['entity_type'] ?? '')) : null);
        return $detail ? $label . ' (' . $detail . ')' : $label;
    }

    /** Traduce el código de estado según la entidad (auditoría, riesgo, evidencia, relación, análisis). */
    private static function stateLabel(string $state, string $entity): string
    {
        $class = match ($entity) {
            'audit' => \App\Models\AuditStatus::class,
            'risk' => \App\Models\RiskStatus::class,
            'evidence' => \App\Models\EvidenceStatus::class,
            'suggestion' => \App\Models\SuggestionStatus::class,
            'analysis' => \App\Models\AnalysisStatus::class,
            'risk_criteria', 'risk_evidence', 'evidence_criteria' => \App\Models\RelationStatus::class,
            default => null,
        };
        return $class !== null && $class::exists($state) ? mb_strtolower($class::label($state)) : $state;
    }

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }
}
