-- =============================================================
-- 009 - Vectores de los fragmentos para la recuperación híbrida
-- El vector se guarda junto al modelo que lo generó: si cambia el modelo,
-- los vectores antiguos se ignoran y se recalculan (php bin/console rag:reindex).
-- =============================================================

ALTER TABLE knowledge_chunks
    ADD COLUMN embedding JSON NULL AFTER embedding_ref,
    ADD COLUMN embedding_model VARCHAR(60) NULL AFTER embedding;
