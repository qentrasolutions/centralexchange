-- Sprachnachrichten per E-Mail je Nebenstelle (F-WC-17): Bisher ging jede neue
-- Sprachnachricht an die E-Mail-Adresse der Nebenstelle, sobald der Versand unter
-- Einstellungen > E-Mail eingeschaltet war. Jetzt lässt es sich je Nebenstelle
-- ein- und ausschalten, auch von der Person selbst im Webclient. Bestehende
-- Nebenstellen bleiben eingeschaltet, damit sich am Verhalten nichts ändert.
-- Optional löscht Asterisk die Nachricht nach dem Versand (delete=yes).
ALTER TABLE extensions
    ADD COLUMN voicemail_email TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Sprachnachrichten an email schicken' AFTER missed_call_email,
    ADD COLUMN voicemail_email_delete TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Nach dem Versand löschen' AFTER voicemail_email;
