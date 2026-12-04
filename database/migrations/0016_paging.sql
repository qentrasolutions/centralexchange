-- Durchsagen (Paging) und Gegensprechen (Intercom)
--
-- paging_groups: eigene Durchsage-Gruppen mit virtueller Nummer. Wer die Nummer
-- wählt, spricht über die Lautsprecher aller Mitglieder; deren Telefone nehmen
-- automatisch ab.
--   mode 'unicast'    jedes Gerät bekommt einen eigenen Anruf mit Auto-Answer
--                     (Tischtelefon, Webclient, Smartphone)
--   mode 'multicast'  Tischtelefone hören auf einer Multicast-Adresse im LAN mit
--                     (per Provisionierung eingetragen); Webclient und Smartphones
--                     bekommen auf Wunsch zusätzlich einen Anruf
--   Später: mode 'ptt' für Sprechgruppen (Lastenheft M-PTT-02), siehe PagingGenerator.
-- priority: 1 = höchste. Reihenfolge der Multicast-Kanäle am Telefon, später
-- Vorrangstufe für PTT/MLPP.
CREATE TABLE paging_groups (
    id                  INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    name                VARCHAR(64)       NOT NULL,
    number              VARCHAR(6)        NOT NULL,
    mode                VARCHAR(16)       NOT NULL DEFAULT 'unicast',
    duplex              TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'Mitglieder dürfen zurücksprechen (nur Unicast)',
    skip_busy           TINYINT(1)        NOT NULL DEFAULT 1 COMMENT 'Geräte im Gespräch auslassen',
    tone                TINYINT(1)        NOT NULL DEFAULT 1 COMMENT 'Hinweiston vor der Durchsage',
    max_seconds         SMALLINT UNSIGNED NOT NULL DEFAULT 120,
    multicast_address   VARCHAR(15)       NULL,
    multicast_port      SMALLINT UNSIGNED NULL,
    codec               VARCHAR(8)        NOT NULL DEFAULT 'g722',
    include_soft        TINYINT(1)        NOT NULL DEFAULT 1 COMMENT 'Multicast: Webclient und Smartphones per Anruf',
    priority            TINYINT UNSIGNED  NOT NULL DEFAULT 5,
    created_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_paging_groups_number (number),
    UNIQUE KEY uq_paging_groups_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wer die Durchsage hört
CREATE TABLE paging_group_members (
    paging_group_id INT UNSIGNED      NOT NULL,
    extension_id    INT UNSIGNED      NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (paging_group_id, extension_id),
    KEY idx_paging_group_members_extension (extension_id),
    CONSTRAINT fk_paging_group_members_group FOREIGN KEY (paging_group_id) REFERENCES paging_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_paging_group_members_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wer durchsagen darf; keine Einträge = alle Nebenstellen
CREATE TABLE paging_group_senders (
    paging_group_id INT UNSIGNED      NOT NULL,
    extension_id    INT UNSIGNED      NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (paging_group_id, extension_id),
    KEY idx_paging_group_senders_extension (extension_id),
    CONSTRAINT fk_paging_group_senders_group FOREIGN KEY (paging_group_id) REFERENCES paging_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_paging_group_senders_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bisherige Durchsage-Nummern an Gruppen werden eigene Durchsage-Gruppen mit
-- denselben Mitgliedern. Sie waren bisher in beide Richtungen offen (duplex).
INSERT INTO paging_groups (name, number, mode, duplex)
    SELECT name, paging_number, 'unicast', 1 FROM extension_groups
    WHERE paging_number IS NOT NULL AND paging_number <> '';

INSERT INTO paging_group_members (paging_group_id, extension_id, position)
    SELECT p.id, m.extension_id, m.position
    FROM extension_groups g
    JOIN paging_groups p ON p.number = g.paging_number
    JOIN extension_group_members m ON m.group_id = g.id;

ALTER TABLE extension_groups DROP INDEX uq_extension_groups_paging;

ALTER TABLE extension_groups DROP COLUMN paging_number;
