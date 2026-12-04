-- Tischtelefone sperren: Ein gesperrtes Telefon bekommt keine Konfiguration und
-- kein Telefonbuch mehr, auch nicht über den Erstzugang. Die Nebenstelle bleibt.
ALTER TABLE phones
    ADD COLUMN blocked_at DATETIME NULL COMMENT 'gesperrt seit (UTC), NULL = aktiv' AFTER enrolled_at;
