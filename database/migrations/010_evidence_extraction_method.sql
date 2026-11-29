-- =============================================================
-- 010 - Método de extracción del texto de la evidencia
-- Permite distinguir el texto extraído del propio archivo (native) del
-- reconocido por OCR (ocr), que puede contener errores de reconocimiento.
-- =============================================================

ALTER TABLE evidence
    ADD COLUMN extraction_method ENUM('none','native','ocr','manual') NOT NULL DEFAULT 'none' AFTER extraction_status;

UPDATE evidence SET extraction_method = 'native' WHERE extraction_status = 'extracted' AND storage_name IS NOT NULL;
UPDATE evidence SET extraction_method = 'manual' WHERE extraction_status = 'extracted' AND storage_name IS NULL;
