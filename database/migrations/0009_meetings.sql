-- Videokonferenzen mit Jitsi Meet (bis 12 Personen; Einwahl per Telefon und
-- reine Audiokonferenzen bleiben bei Asterisk).
--
-- Jitsi selbst speichert nichts: Räume entstehen beim ersten Betreten und
-- verschwinden, wenn der letzte geht. CENX merkt sich nur, welche Räume
-- jemand angelegt hat, damit es Einladungslinks für Gäste geben kann. Wer
-- hinein darf, entscheidet ein von CENX signiertes Token (JWT), das nur für
-- genau diesen Raum gilt.
CREATE TABLE meetings (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    room            VARCHAR(64)  NOT NULL COMMENT 'Raumname in Jitsi, klein, nur a-z 0-9 -',
    title           VARCHAR(120) NOT NULL,
    owner_user_id   INT UNSIGNED NULL,
    guest_code      CHAR(24)     NOT NULL COMMENT 'Teil des Einladungslinks /meet/<code>',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at    DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_meetings_room (room),
    UNIQUE KEY uq_meetings_guest_code (guest_code),
    KEY ix_meetings_owner (owner_user_id),
    CONSTRAINT fk_meetings_owner FOREIGN KEY (owner_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (name, value) VALUES
    ('jitsi_enabled', ''),               -- 1/0; leer = an, wenn install.sh Jitsi eingerichtet hat (config.php)
    ('jitsi_domain', ''),                -- z. B. meet.firma.at; leer = Wert aus config.php (install.sh)
    ('jitsi_app_id', ''),                -- Aussteller der Tokens; leer = config.php bzw. „cenx“
    ('jitsi_app_secret', ''),            -- verschlüsselt mit app_key; leer = config.php
    ('jitsi_max_participants', '12'),
    ('jitsi_guests', '1'),               -- Einladungslinks für Personen ohne Konto
    ('jitsi_branding', '1'),             -- Firmenlogo im Meeting anzeigen
    ('jitsi_jvb_port', '20500');         -- UDP-Port der Videobridge (Medien), außerhalb des RTP-Bereichs von Asterisk
