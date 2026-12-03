-- Mithören, Flüstern, Aufschalten (Supervisor-Funktionen über ChanSpy)
-- und Follow Me (Anrufe nacheinander oder gleichzeitig an weitere Nummern).
--
-- spy_mode ist die höchste erlaubte Stufe: listen < whisper < barge.
-- Wer aufschalten darf, darf auch flüstern und mithören. Wen jemand mithören
-- darf, steht in extension_spy_targets (einzelne Nebenstellen) und
-- extension_spy_groups (alle Mitglieder einer Gruppe), oder spy_all = 1.
-- Nebenstellen mit spy_protected = 1 hört niemand mit (z. B. Betriebsrat).
ALTER TABLE extensions
    ADD COLUMN spy_mode VARCHAR(8) NOT NULL DEFAULT 'none' COMMENT 'none, listen, whisper oder barge',
    ADD COLUMN spy_all TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'darf bei allen Nebenstellen mithören',
    ADD COLUMN spy_protected TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'darf von niemandem mitgehört werden',
    ADD COLUMN followme_enabled TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN followme_strategy VARCHAR(16) NOT NULL DEFAULT 'sequential' COMMENT 'sequential oder simultaneous',
    ADD COLUMN followme_confirm TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'externe Ziele nehmen mit Taste 1 an';

CREATE TABLE extension_spy_targets (
    supervisor_id   INT UNSIGNED NOT NULL,
    extension_id    INT UNSIGNED NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (supervisor_id, extension_id),
    CONSTRAINT fk_est_supervisor FOREIGN KEY (supervisor_id) REFERENCES extensions (id) ON DELETE CASCADE,
    CONSTRAINT fk_est_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE extension_spy_groups (
    supervisor_id   INT UNSIGNED NOT NULL,
    group_id        INT UNSIGNED NOT NULL,
    PRIMARY KEY (supervisor_id, group_id),
    CONSTRAINT fk_esg_supervisor FOREIGN KEY (supervisor_id) REFERENCES extensions (id) ON DELETE CASCADE,
    CONSTRAINT fk_esg_group FOREIGN KEY (group_id) REFERENCES extension_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Follow-Me-Ziele in Reihenfolge: interne Nebenstellen oder externe Nummern
-- (mit Amtsholung, wie bei Umleitungen), jeweils mit eigener Klingeldauer.
CREATE TABLE extension_followme (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    extension_id    INT UNSIGNED NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    number          VARCHAR(32)  NOT NULL,
    ring_seconds    SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    PRIMARY KEY (id),
    KEY idx_followme_extension (extension_id, position),
    CONSTRAINT fk_followme_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
