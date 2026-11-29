-- =============================================================
-- 002 - Base de conocimiento (fuentes y fragmentos) y criterios
-- =============================================================

-- Fuentes de referencia (normas, marcos, políticas, procedimientos...).
-- No se almacenan textos completos de normas protegidas por derechos de autor:
-- solo metadatos, referencias, descripciones propias y fragmentos autorizados.
CREATE TABLE knowledge_sources (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code                VARCHAR(40)  NOT NULL,
    name                VARCHAR(200) NOT NULL,
    source_type         ENUM('standard','framework','regulation','policy','procedure','audit_doc','internal','other') NOT NULL,
    version             VARCHAR(40)  NULL,
    publisher           VARCHAR(120) NULL,
    description         TEXT         NULL,
    reference_location  VARCHAR(500) NULL,
    license_note        VARCHAR(500) NULL,
    status              ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_demo             TINYINT(1)   NOT NULL DEFAULT 0,
    created_by          INT UNSIGNED NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_sources_code UNIQUE (code),
    CONSTRAINT fk_sources_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_sources_type (source_type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE criteria (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_id       INT UNSIGNED NULL,
    code            VARCHAR(60)  NOT NULL,
    name            VARCHAR(255) NOT NULL,
    description     TEXT         NULL,
    criterion_type  ENUM('norm','control','requirement','policy','procedure','guideline','framework','internal') NOT NULL,
    version         VARCHAR(40)  NULL,
    reference       VARCHAR(255) NULL,
    section         VARCHAR(120) NULL,
    category        VARCHAR(120) NULL,
    status          ENUM('active','draft','obsolete') NOT NULL DEFAULT 'active',
    notes           TEXT         NULL,
    is_demo         TINYINT(1)   NOT NULL DEFAULT 0,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at      DATETIME     NULL,
    CONSTRAINT uq_criteria_source_code UNIQUE (source_id, code),
    CONSTRAINT fk_criteria_source FOREIGN KEY (source_id) REFERENCES knowledge_sources(id) ON DELETE RESTRICT,
    CONSTRAINT fk_criteria_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_criteria_type (criterion_type, status),
    INDEX idx_criteria_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fragmentos de contenido autorizado para recuperación contextual (RAG).
-- Fase 1: recuperación léxica + filtros por metadatos.
-- La columna embedding_ref queda reservada para una futura base vectorial.
CREATE TABLE knowledge_chunks (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_id       INT UNSIGNED NOT NULL,
    criterion_id    INT UNSIGNED NULL,
    chunk_index     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    section         VARCHAR(120) NULL,
    content         TEXT         NOT NULL,
    keywords        VARCHAR(500) NULL,
    content_hash    CHAR(64)     NOT NULL,
    token_count     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    embedding_ref   VARCHAR(120) NULL,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_chunks_source FOREIGN KEY (source_id) REFERENCES knowledge_sources(id) ON DELETE CASCADE,
    CONSTRAINT fk_chunks_criterion FOREIGN KEY (criterion_id) REFERENCES criteria(id) ON DELETE SET NULL,
    CONSTRAINT fk_chunks_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT uq_chunks_hash UNIQUE (source_id, content_hash),
    INDEX idx_chunks_criterion (criterion_id),
    FULLTEXT INDEX ft_chunks_content (content, keywords)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
