-- Geplante, verschlüsselte Sicherungen, Ausbau:
--  * Aufbewahrungsregeln nach dem Großvater-Vater-Sohn-Prinzip: neben den neuesten n
--    Sicherungen je Tag, Woche und Monat die jeweils jüngste behalten, auf dem
--    Server und je Speicherziel. 0 = Regel aus; bestehende Anlagen behalten also
--    genau ihr bisheriges Verhalten.
--  * Faxe (Archiv der empfangenen und gesendeten Faxe) gehören zur Sicherung.
--  * Prüfen einer Sicherung ohne Einspielen (Auftragsart verify), auf Wunsch
--    automatisch nach jeder Sicherung.
--  * Teilweise Wiederherstellung (options: welche Bereiche) und ein Bericht
--    (report: JSON) zu jeder Wiederherstellung und Prüfung.
ALTER TABLE backup_jobs
    MODIFY COLUMN type ENUM('backup', 'restore', 'verify') NOT NULL,
    ADD COLUMN options VARCHAR(255) NULL COMMENT 'JSON: Bereiche bei der Wiederherstellung' AFTER passphrase,
    ADD COLUMN report MEDIUMTEXT NULL COMMENT 'JSON: Wiederherstellungs- bzw. Prüfbericht' AFTER message;

ALTER TABLE backup_targets
    ADD COLUMN keep_daily SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'je Tag die jüngste, so viele Tage' AFTER keep_count,
    ADD COLUMN keep_weekly SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'je Woche die jüngste, so viele Wochen' AFTER keep_daily,
    ADD COLUMN keep_monthly SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'je Monat die jüngste, so viele Monate' AFTER keep_weekly;

INSERT INTO settings (name, value) VALUES
    ('backup_keep_daily', '0'),
    ('backup_keep_weekly', '0'),
    ('backup_keep_monthly', '0'),
    ('backup_include_fax', '1'),
    ('backup_verify', '1')
ON DUPLICATE KEY UPDATE value = value;
