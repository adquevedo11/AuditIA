<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\AI\AgentRegistry;
use App\Core\Database;

/** Catálogos base: RBAC, configuración y metodología de riesgo 5x5. */
final class CatalogSeeder
{
    public const PERMISSIONS = [
        'audits.view' => ['Consultar auditorías', 'Auditorías'],
        'audits.create' => ['Crear auditorías', 'Auditorías'],
        'audits.edit' => ['Editar auditorías', 'Auditorías'],
        'audits.status' => ['Cambiar estado de auditorías', 'Auditorías'],
        'risks.view' => ['Consultar riesgos', 'Riesgos'],
        'risks.manage' => ['Registrar y editar riesgos', 'Riesgos'],
        'risks.validate' => ['Validar y cerrar riesgos', 'Riesgos'],
        'evidence.view' => ['Consultar evidencias', 'Evidencias'],
        'evidence.manage' => ['Cargar y editar evidencias', 'Evidencias'],
        'evidence.download' => ['Descargar evidencias', 'Evidencias'],
        'evidence.validate' => ['Validar o rechazar evidencias', 'Evidencias'],
        'criteria.view' => ['Consultar criterios', 'Criterios'],
        'criteria.manage' => ['Gestionar criterios', 'Criterios'],
        'knowledge.view' => ['Consultar base de conocimiento', 'Conocimiento'],
        'knowledge.manage' => ['Gestionar fuentes y fragmentos', 'Conocimiento'],
        'relations.manage' => ['Crear y eliminar relaciones', 'Relaciones'],
        'relations.validate' => ['Validar o rechazar relaciones', 'Relaciones'],
        'ai.view' => ['Consultar análisis de IA', 'IA'],
        'ai.run' => ['Ejecutar análisis de IA', 'IA'],
        'ai.review' => ['Revisar y decidir sugerencias de IA', 'IA'],
        'reports.view' => ['Consultar reportes preliminares', 'Reportes'],
        'logs.view' => ['Consultar trazabilidad', 'Trazabilidad'],
        'logs.verify' => ['Verificar integridad de la trazabilidad', 'Trazabilidad'],
        'organizations.view' => ['Consultar organizaciones', 'Organizaciones'],
        'organizations.manage' => ['Gestionar organizaciones', 'Organizaciones'],
        'settings.manage' => ['Configurar la plataforma', 'Configuración'],
        'users.manage' => ['Gestionar usuarios', 'Configuración'],
    ];

    public const ROLES = [
        'admin' => ['Administrador', 'Acceso completo a la plataforma y a todas las auditorías.', '*'],
        'auditor' => ['Auditor', 'Gestiona auditorías asignadas, registra riesgos y evidencias, ejecuta análisis y decide sugerencias.', [
            'audits.view', 'audits.create', 'audits.edit', 'audits.status', 'risks.view', 'risks.manage', 'risks.validate',
            'evidence.view', 'evidence.manage', 'evidence.download', 'evidence.validate', 'criteria.view', 'criteria.manage',
            'knowledge.view', 'knowledge.manage', 'relations.manage', 'relations.validate', 'ai.view', 'ai.run', 'ai.review',
            'reports.view', 'logs.view', 'organizations.view', 'organizations.manage',
        ]],
        'reviewer' => ['Revisor', 'Revisa y valida resultados de las auditorías asignadas sin crear contenido.', [
            'audits.view', 'risks.view', 'risks.validate', 'evidence.view', 'evidence.download', 'evidence.validate',
            'criteria.view', 'knowledge.view', 'relations.validate', 'ai.view', 'ai.review', 'reports.view', 'logs.view', 'organizations.view',
        ]],
    ];

    public function __construct(private Database $db, private AgentRegistry $agents)
    {
    }

    public function run(): void
    {
        foreach (self::PERMISSIONS as $slug => [$name, $module]) {
            $this->db->execute('INSERT IGNORE INTO permissions (slug, name, module) VALUES (?, ?, ?)', [$slug, $name, $module]);
        }
        foreach (self::ROLES as $slug => [$name, $desc, $perms]) {
            $this->db->execute('INSERT INTO roles (slug, name, description) VALUES (?, ?, ?)', [$slug, $name, $desc]);
            $roleId = $this->db->lastInsertId();
            $list = $perms === '*' ? array_keys(self::PERMISSIONS) : $perms;
            foreach ($list as $p) {
                $this->db->execute('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE slug = ?', [$roleId, $p]);
            }
        }

        $settings = [
            ['app_name', 'AuditIA', 'string', 'Nombre de la plataforma', 'Nombre visible en la interfaz (parametrizable).', 1],
            ['platform_tagline', 'Auditoría asistida por IA', 'string', 'Lema', 'Texto secundario bajo el nombre.', 1],
            ['upload_max_mb', '10', 'int', 'Tamaño máximo de archivo (MB)', 'Límite de carga de evidencias (1–50 MB).', 1],
            ['demo_banner', '0', 'bool', 'Aviso de datos de demostración', 'Muestra un aviso indicando que los datos son ficticios.', 1],
            ['report_disclaimer', 'Documento preliminar generado por AuditIA. Las recomendaciones de IA son propuestas sujetas a la revisión y decisión del auditor; no constituyen hallazgos definitivos ni opinión de auditoría.', 'text', 'Aviso del reporte preliminar', 'Texto que aparece en los reportes preliminares.', 1],
            ['human_review_required', '1', 'bool', 'Revisión humana obligatoria', 'Los resultados de IA siempre requieren revisión del auditor (no modificable).', 0],
        ];
        foreach ($settings as $s) {
            $this->db->execute('INSERT INTO settings (setting_key, setting_value, value_type, label, description, is_editable) VALUES (?, ?, ?, ?, ?, ?)', $s);
        }

        $scales = [
            'probability' => ['Muy baja', 'Baja', 'Media', 'Alta', 'Muy alta'],
            'impact' => ['Muy bajo', 'Bajo', 'Medio', 'Alto', 'Muy alto'],
        ];
        $descriptions = [
            'probability' => ['Excepcional: podría ocurrir solo en circunstancias extraordinarias.', 'Improbable en el periodo evaluado.', 'Posible: podría ocurrir en algún momento.', 'Probable en la mayoría de las circunstancias.', 'Casi seguro: se espera que ocurra.'],
            'impact' => ['Efecto insignificante en la operación.', 'Efecto menor y fácilmente recuperable.', 'Afectación moderada a procesos o información.', 'Afectación grave a operaciones, datos o reputación.', 'Afectación crítica o irreversible.'],
        ];
        foreach ($scales as $dim => $labels) {
            foreach ($labels as $i => $label) {
                $this->db->execute('INSERT INTO risk_scale_levels (dimension, value, label, description) VALUES (?, ?, ?, ?)', [$dim, $i + 1, $label, $descriptions[$dim][$i]]);
            }
        }
        $levels = [
            ['low', 'Bajo', 1, 4, '#16a34a', 'Aceptable con seguimiento rutinario.', 1],
            ['moderate', 'Moderado', 5, 9, '#ca8a04', 'Requiere controles y seguimiento periódico.', 2],
            ['high', 'Alto', 10, 15, '#ea580c', 'Requiere tratamiento prioritario y aprobación de la dirección.', 3],
            ['critical', 'Crítico', 16, 25, '#dc2626', 'Requiere acción inmediata.', 4],
        ];
        foreach ($levels as $l) {
            $this->db->execute('INSERT INTO risk_levels (code, label, min_score, max_score, color, description, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)', $l);
        }
        $this->agents->sync();
    }
}
