-- =============================================================
-- 005 - Relaciones entre riesgos, evidencias y criterios
--       y registro de trazabilidad (audit log)
--
-- Decisión de diseño: en lugar de una única tabla polimórfica
-- (tipo_origen, id_origen, tipo_destino, id_destino), que impide
-- declarar claves foráneas, se usan tres tablas de enlace con la
-- misma estructura y FKs reales. Así la BD garantiza la integridad
-- referencial. RelationService las expone con una interfaz común.
-- =============================================================

CREATE TABLE risk_criteria (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    risk_id         INT UNSIGNED NOT NULL,
    criterion_id    INT UNSIGNED NOT NULL,
    relation_type   ENUM('applicable_control','requirement','related') NOT NULL DEFAULT 'related',
    origin          ENUM('manual','ai_suggested') NOT NULL DEFAULT 'manual',
    status          ENUM('suggested','accepted','modified','rejected','validated') NOT NULL DEFAULT 'accepted',
    rationale       TEXT         NULL,
    analysis_id     INT UNSIGNED NULL,
    created_by      INT UNSIGNED NOT NULL,
    reviewed_by     INT UNSIGNED NULL,
    reviewed_at     DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_rc UNIQUE (risk_id, criterion_id),
    CONSTRAINT fk_rc_risk FOREIGN KEY (risk_id) REFERENCES risks(id) ON DELETE CASCADE,
    CONSTRAINT fk_rc_criterion FOREIGN KEY (criterion_id) REFERENCES criteria(id) ON DELETE RESTRICT,
    CONSTRAINT fk_rc_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analyses(id) ON DELETE SET NULL,
    CONSTRAINT fk_rc_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_rc_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_rc_criterion (criterion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE risk_evidence (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    risk_id         INT UNSIGNED NOT NULL,
    evidence_id     INT UNSIGNED NOT NULL,
    relation_type   ENUM('supports','contradicts','partial','context') NOT NULL DEFAULT 'supports',
    origin          ENUM('manual','ai_suggested') NOT NULL DEFAULT 'manual',
    status          ENUM('suggested','accepted','modified','rejected','validated') NOT NULL DEFAULT 'accepted',
    rationale       TEXT         NULL,
    analysis_id     INT UNSIGNED NULL,
    created_by      INT UNSIGNED NOT NULL,
    reviewed_by     INT UNSIGNED NULL,
    reviewed_at     DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_re UNIQUE (risk_id, evidence_id),
    CONSTRAINT fk_re_risk FOREIGN KEY (risk_id) REFERENCES risks(id) ON DELETE CASCADE,
    CONSTRAINT fk_re_evidence FOREIGN KEY (evidence_id) REFERENCES evidence(id) ON DELETE CASCADE,
    CONSTRAINT fk_re_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analyses(id) ON DELETE SET NULL,
    CONSTRAINT fk_re_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_re_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_re_evidence (evidence_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE evidence_criteria (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    evidence_id     INT UNSIGNED NOT NULL,
    criterion_id    INT UNSIGNED NOT NULL,
    relation_type   ENUM('demonstrates','partially_demonstrates','related') NOT NULL DEFAULT 'related',
    origin          ENUM('manual','ai_suggested') NOT NULL DEFAULT 'manual',
    status          ENUM('suggested','accepted','modified','rejected','validated') NOT NULL DEFAULT 'accepted',
    rationale       TEXT         NULL,
    analysis_id     INT UNSIGNED NULL,
    created_by      INT UNSIGNED NOT NULL,
    reviewed_by     INT UNSIGNED NULL,
    reviewed_at     DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_ec UNIQUE (evidence_id, criterion_id),
    CONSTRAINT fk_ec_evidence FOREIGN KEY (evidence_id) REFERENCES evidence(id) ON DELETE CASCADE,
    CONSTRAINT fk_ec_criterion FOREIGN KEY (criterion_id) REFERENCES criteria(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ec_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analyses(id) ON DELETE SET NULL,
    CONSTRAINT fk_ec_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_ec_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_ec_criterion (criterion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de trazabilidad. Encadenado con SHA-256 (hash = H(prev_hash || datos))
-- para detectar manipulaciones; los triggers de 006 impiden UPDATE/DELETE.
CREATE TABLE activity_logs (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NULL,
    action          VARCHAR(80)  NOT NULL,
    entity_type     VARCHAR(40)  NULL,
    entity_id       INT UNSIGNED NULL,
    audit_id        INT UNSIGNED NULL,
    result          ENUM('success','failure','denied') NOT NULL DEFAULT 'success',
    ip_address      VARCHAR(45)  NULL,
    user_agent      VARCHAR(255) NULL,
    metadata        JSON         NULL,
    prev_hash       CHAR(64)     NOT NULL,
    hash            CHAR(64)     NOT NULL,
    created_at      DATETIME     NOT NULL,
    CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_logs_entity (entity_type, entity_id),
    INDEX idx_logs_audit (audit_id, created_at),
    INDEX idx_logs_user (user_id, created_at),
    INDEX idx_logs_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
