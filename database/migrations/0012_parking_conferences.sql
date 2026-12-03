-- Anruf parken und Audio-Konferenzräume
--
-- parking_lots: Parkplätze mit eigener Parknummer (z. B. 700) und einem Bereich
-- von Parkpositionen (z. B. 701 bis 710). Wer an die Parknummer weiterverbindet
-- (oder an den Funktionscode, Standard *0), parkt den Anrufer auf der ersten
-- freien Position; wer die Position wählt, holt ihn zurück. Die Positionen
-- melden ihren Zustand an Besetztlampen (BLF) der Telefone und an den Webclient.
-- Holt niemand den Anrufer ab, klingelt es wieder bei dem, der geparkt hat,
-- und danach beim Ziel bei Nichtabholen.
CREATE TABLE parking_lots (
    id                  INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    name                VARCHAR(64)       NOT NULL,
    number              VARCHAR(6)        NOT NULL COMMENT 'Parknummer: hierhin weiterverbinden parkt',
    slot_start          VARCHAR(6)        NOT NULL COMMENT 'erste Parkposition',
    slot_count          SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    timeout_seconds     SMALLINT UNSIGNED NOT NULL DEFAULT 120,
    return_to_parker    TINYINT(1)        NOT NULL DEFAULT 1,
    return_ring_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    music_prompt_id     INT UNSIGNED      NULL COMMENT 'Wartemusik aus der Ansagen-Bibliothek',
    fallback_type       VARCHAR(16)       NOT NULL DEFAULT 'hangup',
    fallback_id         INT UNSIGNED      NULL,
    fallback_number     VARCHAR(32)       NULL,
    created_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parking_lots_number (number),
    UNIQUE KEY uq_parking_lots_name (name),
    CONSTRAINT fk_parking_lots_music FOREIGN KEY (music_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audio-Konferenzräume (ConfBridge). Teilnehmer wählen die Nummer des Raums
-- und geben die Teilnehmer-PIN ein (leer = ohne PIN). Moderatoren kommen mit
-- der Moderatoren-PIN oder ohne PIN von einer der eingetragenen Nebenstellen.
CREATE TABLE conference_rooms (
    id                  INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    name                VARCHAR(64)       NOT NULL,
    number              VARCHAR(6)        NOT NULL,
    pin                 VARCHAR(12)       NOT NULL DEFAULT '' COMMENT 'Teilnehmer-PIN, leer = ohne PIN',
    moderator_pin       VARCHAR(12)       NOT NULL DEFAULT '',
    max_members         SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    wait_for_moderator  TINYINT(1)        NOT NULL DEFAULT 0,
    end_with_moderator  TINYINT(1)        NOT NULL DEFAULT 0,
    announce_count      TINYINT(1)        NOT NULL DEFAULT 1,
    music_when_alone    TINYINT(1)        NOT NULL DEFAULT 1,
    created_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_conference_rooms_number (number),
    UNIQUE KEY uq_conference_rooms_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE conference_moderators (
    room_id         INT UNSIGNED      NOT NULL,
    extension_id    INT UNSIGNED      NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (room_id, extension_id),
    KEY idx_conference_moderators_extension (extension_id),
    CONSTRAINT fk_conference_moderators_room FOREIGN KEY (room_id) REFERENCES conference_rooms (id) ON DELETE CASCADE,
    CONSTRAINT fk_conference_moderators_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
