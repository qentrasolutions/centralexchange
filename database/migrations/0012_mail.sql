-- E-Mail-Versand über einen SMTP-Server (Einstellungen > E-Mail): Sprachnachrichten
-- als Anhang, verpasste Anrufe und Systembenachrichtigungen an die Administratoren.
-- Verschickt wird über eine Warteschlange (Verzeichnis), die bin/cenx mail:run
-- minütlich abarbeitet; Asterisk legt Sprachnachrichten über bin/cenx-sendmail dort ab.

ALTER TABLE extensions
    ADD COLUMN missed_call_email TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Verpasste Anrufe an email melden' AFTER email;

INSERT INTO settings (name, value) VALUES
    ('mail_enabled', '0'),
    ('mail_host', ''),
    ('mail_port', '587'),
    ('mail_encryption', 'starttls'),      -- starttls, ssl (SMTPS ab Verbindungsbeginn) oder none
    ('mail_verify_tls', '1'),             -- Zertifikat des SMTP-Servers prüfen
    ('mail_username', ''),
    ('mail_password', ''),                -- verschlüsselt mit app_key
    ('mail_from', ''),
    ('mail_from_name', 'CENX'),
    ('mail_voicemail', '1'),              -- Sprachnachrichten an die E-Mail-Adresse der Nebenstelle
    ('mail_missed_calls', '1'),           -- verpasste Anrufe an Nebenstellen, die es eingeschaltet haben
    ('mail_admin_recipients', ''),        -- Empfänger der Systembenachrichtigungen, eine Adresse je Zeile
    ('mail_event_level', 'warning'),      -- ab warning oder nur error; leer = keine
    ('mail_event_last_id', ''),           -- Fortschritt: zuletzt geprüftes Ereignis
    ('mail_missed_until', ''),            -- Fortschritt: verpasste Anrufe bis zu diesem Zeitpunkt gemeldet
    ('mail_cert_checked', '')             -- Datum der letzten Warnung zum Ablauf des Zertifikats
ON DUPLICATE KEY UPDATE value = value;
