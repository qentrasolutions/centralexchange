-- Benutzer-Webclient (Lastenheft Abschnitt 5.12)
--
-- Konten und Nebenstellen kommen aus users bzw. extensions (extensions.user_id
-- ordnet einem Konto seine Nebenstelle zu). Profilangaben wie Abteilung und
-- Bild liegen in users (Migration 0006).

-- Präsenzstatus, den jede Person selbst setzt (F-WC-12). „Im Gespräch“ und
-- „klingelt“ kommen live aus Asterisk und werden hier nicht gespeichert.
-- Der Status „dnd“ wird zusätzlich in die Datenbank von Asterisk geschrieben
-- (Familie cenx-status), damit der Wählplan Anrufe sofort zur Mailbox bzw.
-- zur Umleitung bei besetzt schickt, ohne die Konfiguration neu zu laden.
-- Ebenso away_target (cenx-away): Ziel, solange der Status nicht „verfügbar“ ist.
CREATE TABLE user_presence (
    user_id         INT UNSIGNED NOT NULL,
    status          ENUM('available', 'away', 'dnd', 'lunch', 'trip') NOT NULL DEFAULT 'available',
    message         VARCHAR(128) NOT NULL DEFAULT '' COMMENT 'eigene Statusnachricht',
    until_at        DATETIME     NULL COMMENT 'UTC; danach gilt wieder „verfügbar“',
    away_target     VARCHAR(32)  NOT NULL DEFAULT '' COMMENT 'F-WC-13: Ziel bei Abwesend, Mittag, Dienstreise',
    calls_seen_at   DATETIME     NULL COMMENT 'Serverzeit wie cdr.calldate; verpasste Anrufe danach zählen als neu (F-WC-15)',
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_user_presence_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Favoriten in der Team-Ansicht (F-WC-11)
CREATE TABLE user_favorites (
    user_id         INT UNSIGNED NOT NULL,
    extension_id    INT UNSIGNED NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, extension_id),
    CONSTRAINT fk_user_favorites_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_favorites_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (name, value) VALUES
    ('webclient_enabled', '1'),          -- Webclient unter /app
    ('webrtc_stun_server', '');          -- z. B. stun:stun.example.at:3478; leer = keiner (Server mit öffentlicher Adresse)
