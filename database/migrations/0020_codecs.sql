-- Codecs je Gerätetyp und Nebenstelle (Einstellungen > Codecs)
--
-- Die Listen für alle Geräte stehen in settings (codecs_default, codecs_desk,
-- codecs_mobile, codecs_webrtc). Je Nebenstelle kann das Tischtelefon und die
-- Smartphone-App eine eigene Liste bekommen, z. B. „g729,alaw“ für Handys im
-- Mobilfunknetz. NULL = Vorgabe des Gerätetyps.
ALTER TABLE extensions
    ADD COLUMN codecs        VARCHAR(100) NULL COMMENT 'Tischtelefon: Codecs in Reihenfolge, NULL = Vorgabe',
    ADD COLUMN mobile_codecs VARCHAR(100) NULL COMMENT 'Smartphone-App: Codecs in Reihenfolge, NULL = Vorgabe';
