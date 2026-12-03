-- Provisionierung mit eigenem Zugang je Telefon (F-END-02).
--
-- Bisher teilten sich alle Telefone einen Zugang; wer ihn kannte, konnte jede
-- Konfiguration samt SIP-Passwort abrufen. Jetzt meldet sich jedes Telefon mit
-- seiner MAC-Adresse und einem eigenen Passwort an und bekommt nur seine Dateien.
-- Der alte gemeinsame Zugang bleibt als „Erstzugang“: Er liefert nur Telefonen
-- eine Konfiguration, die sich noch nie mit eigenem Zugang gemeldet haben, und
-- nur solange er geöffnet ist. Bestehende Anlagen öffnen ihn für 14 Tage, damit
-- schon eingerichtete Telefone von selbst auf ihren eigenen Zugang wechseln.

ALTER TABLE phones
    ADD COLUMN prov_secret      VARCHAR(64)  NOT NULL DEFAULT '' COMMENT 'Passwort der Provisionierung, Benutzername ist die MAC' AFTER transport,
    ADD COLUMN serial_number    VARCHAR(64)  NOT NULL DEFAULT '' COMMENT 'Seriennummer, nur für Grandstream GDMS' AFTER prov_secret,
    ADD COLUMN enrolled_at      DATETIME     NULL COMMENT 'erster Abruf mit eigenem Zugang' AFTER serial_number,
    ADD COLUMN redirect_status  ENUM('none', 'ok', 'error') NOT NULL DEFAULT 'none' COMMENT 'Eintrag beim Hersteller-Dienst' AFTER enrolled_at,
    ADD COLUMN redirect_message VARCHAR(255) NOT NULL DEFAULT '' AFTER redirect_status,
    ADD COLUMN redirect_at      DATETIME     NULL AFTER redirect_message;

-- Telefone, die Dateien abrufen, aber in CENX (noch) nicht angelegt sind
CREATE TABLE phone_discoveries (
    mac             CHAR(12)     NOT NULL COMMENT 'klein, ohne Trennzeichen',
    vendor          ENUM('yealink', 'snom', 'grandstream') NOT NULL,
    model           VARCHAR(64)  NOT NULL DEFAULT '',
    ip              VARCHAR(45)  NOT NULL DEFAULT '',
    user_agent      VARCHAR(255) NOT NULL DEFAULT '',
    requests        INT UNSIGNED NOT NULL DEFAULT 1,
    first_seen_at   DATETIME     NOT NULL,
    last_seen_at    DATETIME     NOT NULL,
    PRIMARY KEY (mac),
    KEY idx_phone_discoveries_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (name, value)
SELECT 'provisioning_enrollment_until', DATE_FORMAT(UTC_TIMESTAMP() + INTERVAL 14 DAY, '%Y-%m-%d %H:%i:%s')
FROM DUAL WHERE EXISTS (SELECT 1 FROM phones)
ON DUPLICATE KEY UPDATE value = VALUES(value);
