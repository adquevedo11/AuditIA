-- =============================================================
-- 006 - Inmutabilidad del registro de trazabilidad
-- Ningún usuario de la aplicación puede modificar ni borrar eventos.
-- =============================================================

CREATE TRIGGER trg_activity_logs_no_update BEFORE UPDATE ON activity_logs
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_logs es de solo inserción';

CREATE TRIGGER trg_activity_logs_no_delete BEFORE DELETE ON activity_logs
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_logs es de solo inserción';

CREATE TRIGGER trg_ai_reviews_no_update BEFORE UPDATE ON ai_reviews
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ai_reviews es de solo inserción';
