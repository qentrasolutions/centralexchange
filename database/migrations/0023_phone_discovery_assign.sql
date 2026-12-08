-- Neue Telefone wie bei 3CX: erkennen, im Webinterface anzeigen, Nebenstelle zuweisen
--
-- phone_discoveries.access: Womit hat das unbekannte Telefon zuletzt abgerufen?
--   none   ohne Zugangsdaten (am Telefon fehlt der Erstzugang)
--   shared mit dem gültigen Erstzugang (bekommt nach der Zuweisung seine Konfiguration)
--   wrong  mit falschen Zugangsdaten (z. B. noch von einer anderen Anlage)
--
-- phones.enroll_until: Wird ein erkanntes Telefon zugewiesen, darf genau dieses
-- Telefon den Erstzugang so lange nutzen, auch wenn er allgemein geschlossen ist.
-- SIP-Passwörter gibt es weiterhin nur mit gültigem Erstzugang oder eigenem Zugang.
ALTER TABLE phone_discoveries
    ADD COLUMN access ENUM('none', 'shared', 'wrong') NOT NULL DEFAULT 'none' AFTER user_agent;

ALTER TABLE phones
    ADD COLUMN enroll_until DATETIME NULL DEFAULT NULL;
