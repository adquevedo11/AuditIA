<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Catálogos cerrados del dominio. Coinciden con los ENUM de la base de datos
 * y se usan para validación (lista blanca) y presentación.
 */
final class Catalog
{
    public const AUDIT_TYPES = [
        'internal' => 'Interna',
        'external' => 'Externa',
        'compliance' => 'Cumplimiento',
        'it_security' => 'Seguridad de la información',
        'process' => 'De procesos',
        'follow_up' => 'De seguimiento',
    ];

    public const MEMBER_ROLES = [
        'lead' => 'Auditor líder',
        'auditor' => 'Auditor',
        'reviewer' => 'Revisor',
        'observer' => 'Observador',
    ];

    public const RISK_CATEGORIES = [
        'Control de acceso', 'Continuidad del negocio', 'Gestión de activos', 'Gestión de incidentes',
        'Gestión de proveedores', 'Seguridad física', 'Seguridad de operaciones', 'Seguridad en redes',
        'Desarrollo seguro', 'Cumplimiento legal', 'Recursos humanos', 'Protección de datos', 'Gobierno', 'Otro',
    ];

    public const TREATMENTS = [
        'pending' => 'Por definir',
        'mitigate' => 'Mitigar',
        'accept' => 'Aceptar',
        'transfer' => 'Transferir',
        'avoid' => 'Evitar',
    ];

    public const EVIDENCE_TYPES = [
        'document' => ['Documento', 'file-text'],
        'record' => ['Registro', 'list-checks'],
        'screenshot' => ['Captura de pantalla', 'image'],
        'config_file' => ['Archivo de configuración', 'file-cog'],
        'report' => ['Informe', 'file-bar-chart'],
        'interview' => ['Entrevista', 'mic'],
        'link' => ['Enlace', 'link'],
        'text' => ['Evidencia textual', 'type'],
        'other' => ['Otro', 'file'],
    ];

    public const CLASSIFICATIONS = [
        'public' => ['Pública', 'neutral'],
        'internal' => ['Uso interno', 'info'],
        'confidential' => ['Confidencial', 'warning'],
        'restricted' => ['Restringida', 'danger'],
    ];

    public const CRITERION_TYPES = [
        'norm' => 'Norma',
        'control' => 'Control',
        'requirement' => 'Requisito',
        'policy' => 'Política',
        'procedure' => 'Procedimiento',
        'guideline' => 'Lineamiento',
        'framework' => 'Marco de referencia',
        'internal' => 'Criterio interno',
    ];

    public const CRITERION_STATUS = [
        'active' => ['Vigente', 'success'],
        'draft' => ['Borrador', 'neutral'],
        'obsolete' => ['Obsoleto', 'danger'],
    ];

    public const SOURCE_TYPES = [
        'standard' => 'Norma / estándar',
        'framework' => 'Marco de referencia',
        'regulation' => 'Regulación',
        'policy' => 'Política organizacional',
        'procedure' => 'Procedimiento',
        'audit_doc' => 'Documentación de auditoría',
        'internal' => 'Documentación interna',
        'other' => 'Otro',
    ];

    /** Tipos de relación por tabla de enlace */
    public const RELATION_TYPES = [
        'risk_criteria' => [
            'applicable_control' => 'Control aplicable',
            'requirement' => 'Requisito asociado',
            'related' => 'Relacionado',
        ],
        'risk_evidence' => [
            'supports' => 'Soporta',
            'contradicts' => 'Contradice',
            'partial' => 'Soporte parcial',
            'context' => 'Contexto',
        ],
        'evidence_criteria' => [
            'demonstrates' => 'Demuestra',
            'partially_demonstrates' => 'Demuestra parcialmente',
            'related' => 'Relacionado',
        ],
    ];

    public const RELATION_ORIGINS = [
        'manual' => ['Manual', 'neutral', 'hand'],
        'ai_suggested' => ['Sugerida por IA', 'ai', 'sparkles'],
    ];

    public const ANALYSIS_TYPES = [
        'risk_analysis' => ['Análisis de riesgo', 'shield-alert'],
        'evidence_analysis' => ['Análisis de evidencia', 'file-search'],
        'correlation' => ['Análisis de relaciones', 'git-compare-arrows'],
        'consolidation' => ['Consolidación preliminar', 'layers'],
    ];

    public const TARGET_TYPES = [
        'risk' => 'Riesgo',
        'evidence' => 'Evidencia',
        'audit' => 'Auditoría',
    ];

    public static function label(array $catalog, ?string $key): string
    {
        if ($key === null || !isset($catalog[$key])) {
            return (string) $key;
        }
        return is_array($catalog[$key]) ? $catalog[$key][0] : $catalog[$key];
    }

    /** @return string[] */
    public static function keys(array $catalog): array
    {
        return array_map('strval', array_keys($catalog));
    }
}
