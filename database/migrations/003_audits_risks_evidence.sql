-- =============================================================
-- 003 - Auditorías, riesgos (matriz 5x5) y evidencias
-- =============================================================

CREATE TABLE audits (
    id                      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code                    VARCHAR(40)  NOT NULL,
    name                    VARCHAR(200) NOT NULL,
    description             TEXT         NULL,
    auditee_organization    VARCHAR(200) NOT NULL,
    objective               TEXT         NULL,
    scope                   TEXT         NULL,
    audit_type              ENUM('internal','external','compliance','it_security','process','follow_up') NOT NULL,
    start_date              DATE         NOT NULL,
    end_date                DATE         NOT NULL,
    responsible_id          INT UNSIGNED NOT NULL,
    status                  ENUM('planning','in_progress','in_review','completed','archived') NOT NULL DEFAULT 'planning',
    reference_notes         TEXT         NULL,
    observations            TEXT         NULL,
    is_demo                 TINYINT(1)   NOT NULL DEFAULT 0,
    created_by              INT UNSIGNED NOT NULL,
    created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at              DATETIME     NULL,
    CONSTRAINT uq_audits_code UNIQUE (code),
    CONSTRAINT fk_audits_responsible FOREIGN KEY (responsible_id) REFERENCES users(id),
    CONSTRAINT fk_audits_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_audits_dates CHECK (end_date >= start_date),
    INDEX idx_audits_status (status, deleted_at),
    INDEX idx_audits_responsible (responsible_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Equipo asignado a cada auditoría: base del control de acceso por recurso.
CREATE TABLE audit_members (
    audit_id        INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    member_role     ENUM('lead','auditor','reviewer','observer') NOT NULL DEFAULT 'auditor',
    added_by        INT UNSIGNED NULL,
    added_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (audit_id, user_id),
    CONSTRAINT fk_am_audit FOREIGN KEY (audit_id) REFERENCES audits(id) ON DELETE CASCADE,
    CONSTRAINT fk_am_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_am_added_by FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_am_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Criterios de referencia de la auditoría (Criterio <-> Auditoría)
CREATE TABLE audit_criteria (
    audit_id        INT UNSIGNED NOT NULL,
    criterion_id    INT UNSIGNED NOT NULL,
    notes           VARCHAR(500) NULL,
    added_by        INT UNSIGNED NULL,
    added_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (audit_id, criterion_id),
    CONSTRAINT fk_ac_audit FOREIGN KEY (audit_id) REFERENCES audits(id) ON DELETE CASCADE,
    CONSTRAINT fk_ac_criterion FOREIGN KEY (criterion_id) REFERENCES criteria(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ac_user FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_ac_criterion (criterion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Metodología de riesgo parametrizable ----------
CREATE TABLE risk_scale_levels (
    id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    dimension       ENUM('probability','impact') NOT NULL,
    value           TINYINT UNSIGNED NOT NULL,
    label           VARCHAR(40)  NOT NULL,
    description     VARCHAR(255) NULL,
    CONSTRAINT uq_scale UNIQUE (dimension, value),
    CONSTRAINT chk_scale_value CHECK (value BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bandas de nivel: score = probabilidad x impacto (1..25)
CREATE TABLE risk_levels (
    id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(20)  NOT NULL,
    label           VARCHAR(40)  NOT NULL,
    min_score       TINYINT UNSIGNED NOT NULL,
    max_score       TINYINT UNSIGNED NOT NULL,
    color           CHAR(7)      NOT NULL,
    description     VARCHAR(255) NULL,
    sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT uq_risk_levels_code UNIQUE (code),
    CONSTRAINT chk_risk_levels_range CHECK (min_score <= max_score AND min_score >= 1 AND max_score <= 25)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE risks (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    audit_id        INT UNSIGNED NOT NULL,
    code            VARCHAR(40)  NOT NULL,
    name            VARCHAR(200) NOT NULL,
    description     TEXT         NULL,
    category        VARCHAR(80)  NOT NULL,
    asset_process   VARCHAR(200) NULL,
    threat          TEXT         NULL,
    vulnerability   TEXT         NULL,
    consequence     TEXT         NULL,
    probability     TINYINT UNSIGNED NOT NULL,
    impact          TINYINT UNSIGNED NOT NULL,
    score           TINYINT UNSIGNED NOT NULL,
    risk_level_id   SMALLINT UNSIGNED NOT NULL,
    treatment       ENUM('pending','mitigate','accept','transfer','avoid') NOT NULL DEFAULT 'pending',
    treatment_plan  TEXT         NULL,
    responsible_id  INT UNSIGNED NULL,
    risk_owner      VARCHAR(150) NULL,
    status          ENUM('identified','in_analysis','in_treatment','pending_review','validated','closed') NOT NULL DEFAULT 'identified',
    identified_at   DATE         NOT NULL,
    observations    TEXT         NULL,
    is_demo         TINYINT(1)   NOT NULL DEFAULT 0,
    created_by      INT UNSIGNED NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at      DATETIME     NULL,
    CONSTRAINT uq_risks_code UNIQUE (audit_id, code),
    CONSTRAINT fk_risks_audit FOREIGN KEY (audit_id) REFERENCES audits(id) ON DELETE RESTRICT,
    CONSTRAINT fk_risks_level FOREIGN KEY (risk_level_id) REFERENCES risk_levels(id),
    CONSTRAINT fk_risks_responsible FOREIGN KEY (responsible_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_risks_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_risks_pi CHECK (probability BETWEEN 1 AND 5 AND impact BETWEEN 1 AND 5),
    CONSTRAINT chk_risks_score CHECK (score = probability * impact),
    INDEX idx_risks_audit_status (audit_id, status, deleted_at),
    INDEX idx_risks_level (risk_level_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE evidence (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    audit_id            INT UNSIGNED NOT NULL,
    code                VARCHAR(40)  NOT NULL,
    name                VARCHAR(200) NOT NULL,
    description         TEXT         NULL,
    evidence_type       ENUM('document','record','screenshot','config_file','report','interview','link','text','other') NOT NULL,
    source_origin       VARCHAR(200) NULL,
    obtained_at         DATE         NULL,
    responsible_id      INT UNSIGNED NULL,
    -- Archivo: nombre aleatorio en disco, el nombre original solo como metadato
    storage_name        CHAR(68)     NULL,
    original_name       VARCHAR(255) NULL,
    mime_type           VARCHAR(120) NULL,
    file_size           INT UNSIGNED NULL,
    file_hash           CHAR(64)     NULL,
    external_url        VARCHAR(500) NULL,
    text_content        MEDIUMTEXT   NULL,
    extracted_text      MEDIUMTEXT   NULL,
    extraction_status   ENUM('not_applicable','extracted','unsupported','failed') NOT NULL DEFAULT 'not_applicable',
    classification      ENUM('public','internal','confidential','restricted') NOT NULL DEFAULT 'internal',
    status              ENUM('registered','pending_analysis','analyzed','pending_review','validated','rejected','archived') NOT NULL DEFAULT 'registered',
    observations        TEXT         NULL,
    is_demo             TINYINT(1)   NOT NULL DEFAULT 0,
    created_by          INT UNSIGNED NOT NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at          DATETIME     NULL,
    CONSTRAINT uq_evidence_code UNIQUE (audit_id, code),
    CONSTRAINT uq_evidence_storage UNIQUE (storage_name),
    CONSTRAINT fk_evidence_audit FOREIGN KEY (audit_id) REFERENCES audits(id) ON DELETE RESTRICT,
    CONSTRAINT fk_evidence_responsible FOREIGN KEY (responsible_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_evidence_creator FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_evidence_audit_status (audit_id, status, deleted_at),
    INDEX idx_evidence_type (evidence_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
