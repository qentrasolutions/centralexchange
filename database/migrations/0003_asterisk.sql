-- Asterisk-Anbindung

-- Asterisk braucht die Voicemail-PIN im Klartext (voicemail.conf). Eine Hash-Spalte
-- war daher nicht nutzbar. PINs sind nur Ziffern und schützen nur die eigene Mailbox.
ALTER TABLE extensions
    DROP COLUMN voicemail_pin_hash,
    ADD COLUMN voicemail_pin VARCHAR(12) NULL COMMENT 'nur Ziffern, F-VM-01' AFTER voicemail_enabled;

INSERT INTO settings (name, value) VALUES
    ('outbound_prefix', '0'),          -- Amtsholung (F-TEL-08)
    ('asterisk_applied_at', ''),       -- Zeitpunkt der letzten übernommenen Konfiguration
    ('asterisk_config_hash', '');      -- Prüfsumme, um unnötige Reloads zu vermeiden
