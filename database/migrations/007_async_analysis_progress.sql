-- =============================================================
-- 007 - Ejecución asíncrona de análisis con progreso por pasos
-- =============================================================

ALTER TABLE ai_analyses
    ADD COLUMN progress JSON NULL AFTER metadata,
    ADD COLUMN current_step VARCHAR(40) NULL AFTER progress,
    ADD INDEX idx_analyses_status_created (status, created_at);
