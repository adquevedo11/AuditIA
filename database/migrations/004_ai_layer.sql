-- =============================================================
-- 004 - Capa de IA: agentes, análisis, referencias, sugerencias
--       y decisiones del auditor (revisión humana)
-- =============================================================

-- Registro de agentes. La lógica y el prompt versionado viven en código
-- (app/Agents); aquí se guarda el estado operativo y la configuración.
CREATE TABLE ai_agents (
    id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug            VARCHAR(60)  NOT NULL,
    name            VARCHAR(120) NOT NULL,
    description     VARCHAR(500) NULL,
    agent_type      ENUM('risk_analysis','evidence_analysis','correlation','consolidation') NOT NULL,
    target_type     ENUM('risk','evidence','audit') NOT NULL,
    version         VARCHAR(20)  NOT NULL,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
    config          JSON         NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_agents_slug UNIQUE (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ai_analyses (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    audit_id        INT UNSIGNED NOT NULL,
    agent_id        SMALLINT UNSIGNED NOT NULL,
    analysis_type   ENUM('risk_analysis','evidence_analysis','correlation','consolidation') NOT NULL,
    target_type     ENUM('risk','evidence','audit') NOT NULL,
    target_id       INT UNSIGNED NOT NULL,
    status          ENUM('pending','running','completed','failed','pending_review','reviewed') NOT NULL DEFAULT 'pending',
    execution_mode  ENUM('demo','live') NOT NULL,
    provider        VARCHAR(40)  NOT NULL,
    model           VARCHAR(80)  NULL,
    agent_version   VARCHAR(20)  NOT NULL,
    input_snapshot  JSON         NULL,
    result          JSON         NULL,
    error_code      VARCHAR(40)  NULL,
    error_message   VARCHAR(500) NULL,
    attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    duration_ms     INT UNSIGNED NULL,
    tokens_in       INT UNSIGNED NULL,
    tokens_out      INT UNSIGNED NULL,
    metadata        JSON         NULL,
    parent_id       INT UNSIGNED NULL,
    requested_by    INT UNSIGNED NOT NULL,
    reviewed_by     INT UNSIGNED NULL,
    reviewed_at     DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at      DATETIME     NULL,
    completed_at    DATETIME     NULL,
    CONSTRAINT uq_analyses_uuid UNIQUE (uuid),
    CONSTRAINT fk_analyses_audit FOREIGN KEY (audit_id) REFERENCES audits(id) ON DELETE RESTRICT,
    CONSTRAINT fk_analyses_agent FOREIGN KEY (agent_id) REFERENCES ai_agents(id),
    CONSTRAINT fk_analyses_parent FOREIGN KEY (parent_id) REFERENCES ai_analyses(id) ON DELETE SET NULL,
    CONSTRAINT fk_analyses_requested FOREIGN KEY (requested_by) REFERENCES users(id),
    CONSTRAINT fk_analyses_reviewed FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_analyses_target (target_type, target_id),
    INDEX idx_analyses_audit_status (audit_id, status),
    INDEX idx_analyses_requested (requested_by, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trazabilidad contextual: qué fragmentos se recuperaron para cada análisis
CREATE TABLE ai_analysis_references (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    analysis_id     INT UNSIGNED NOT NULL,
    source_id       INT UNSIGNED NULL,
    criterion_id    INT UNSIGNED NULL,
    chunk_id        BIGINT UNSIGNED NULL,
    reference_label VARCHAR(255) NOT NULL,
    source_version  VARCHAR(40)  NULL,
    fragment        TEXT         NULL,
    relevance_score DECIMAL(6,3) NULL,
    cited_by_agent  TINYINT(1)   NOT NULL DEFAULT 0,
    retrieved_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_refs_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analyses(id) ON DELETE CASCADE,
    CONSTRAINT fk_refs_source FOREIGN KEY (source_id) REFERENCES knowledge_sources(id) ON DELETE SET NULL,
    CONSTRAINT fk_refs_criterion FOREIGN KEY (criterion_id) REFERENCES criteria(id) ON DELETE SET NULL,
    CONSTRAINT fk_refs_chunk FOREIGN KEY (chunk_id) REFERENCES knowledge_chunks(id) ON DELETE SET NULL,
    INDEX idx_refs_analysis (analysis_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada sugerencia accionable se decide individualmente por el auditor
CREATE TABLE ai_suggestions (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    analysis_id         INT UNSIGNED NOT NULL,
    suggestion_type     ENUM('relationship','recommendation','criterion','risk','question') NOT NULL,
    title               VARCHAR(255) NOT NULL,
    detail              TEXT         NULL,
    payload             JSON         NULL,
    status              ENUM('pending','accepted','modified','rejected') NOT NULL DEFAULT 'pending',
    auditor_note        TEXT         NULL,
    modified_payload    JSON         NULL,
    decided_by          INT UNSIGNED NULL,
    decided_at          DATETIME     NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sugg_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analyses(id) ON DELETE CASCADE,
    CONSTRAINT fk_sugg_decided FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_sugg_analysis_status (analysis_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro inmutable de decisiones del auditor sobre resultados de IA
CREATE TABLE ai_reviews (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    analysis_id     INT UNSIGNED NOT NULL,
    suggestion_id   INT UNSIGNED NULL,
    user_id         INT UNSIGNED NOT NULL,
    action          ENUM('accept','modify','reject','comment','mark_reviewed','rerun') NOT NULL,
    element_label   VARCHAR(255) NULL,
    previous_state  VARCHAR(40)  NULL,
    new_state       VARCHAR(40)  NULL,
    comment         TEXT         NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reviews_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analyses(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_suggestion FOREIGN KEY (suggestion_id) REFERENCES ai_suggestions(id) ON DELETE SET NULL,
    CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_reviews_analysis (analysis_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
