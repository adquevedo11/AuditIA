-- =============================================================
-- 008 - Catálogo de organizaciones auditadas
-- La organización deja de ser un texto libre en la auditoría y pasa a
-- ser una entidad con integridad referencial. audits.auditee_organization
-- se conserva como instantánea histórica del nombre en el momento de la
-- auditoría (los reportes antiguos no cambian si la organización se renombra).
-- =============================================================

CREATE TABLE organizations (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(200) NOT NULL,
    identifier      VARCHAR(60)  NULL,
    sector          VARCHAR(120) NULL,
    country         VARCHAR(80)  NULL,
    city            VARCHAR(120) NULL,
    contact_name    VARCHAR(150) NULL,
    contact_email   VARCHAR(190) NULL,
    description     TEXT         NULL,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_demo         TINYINT(1)   NOT NULL DEFAULT 0,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_organizations_name UNIQUE (name),
    CONSTRAINT uq_organizations_identifier UNIQUE (identifier),
    CONSTRAINT fk_organizations_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_organizations_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE audits
    ADD COLUMN organization_id INT UNSIGNED NULL AFTER auditee_organization,
    ADD CONSTRAINT fk_audits_organization FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT,
    ADD INDEX idx_audits_organization (organization_id);

-- Conversión de datos existentes: una organización por cada nombre distinto
INSERT INTO organizations (name, is_demo)
SELECT DISTINCT auditee_organization, MAX(is_demo) FROM audits GROUP BY auditee_organization;

UPDATE audits a JOIN organizations o ON o.name = a.auditee_organization SET a.organization_id = o.id;

-- Permisos del nuevo módulo (sin efecto en una base vacía; el seeder los completa)
INSERT IGNORE INTO permissions (slug, name, module) VALUES
    ('organizations.view', 'Consultar organizaciones', 'Organizaciones'),
    ('organizations.manage', 'Gestionar organizaciones', 'Organizaciones');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE (r.slug IN ('admin', 'auditor') AND p.slug IN ('organizations.view', 'organizations.manage'))
   OR (r.slug = 'reviewer' AND p.slug = 'organizations.view');
