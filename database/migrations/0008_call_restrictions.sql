-- Zentrale Anrufbeschränkungen und Sperrliste in beide Richtungen
--
-- call_restrictions sperrt ganze Nummernbereiche (Länder, Mehrwertnummern,
-- Satellitennetze …) für alle Nebenstellen, zusätzlich zur Berechtigungsstufe
-- der Nebenstelle (NF-SEC-05). Präfixe stehen ohne Amtsholung, international
-- immer mit 00 (z. B. 0900, 00870, 0053), durch Komma getrennt.
-- Ausnahmen gelten für einzelne Nebenstellen oder ganze Gruppen.
CREATE TABLE call_restrictions (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)   NOT NULL,
    prefixes        VARCHAR(2048) NOT NULL,
    direction       VARCHAR(8)    NOT NULL DEFAULT 'outbound' COMMENT 'outbound, inbound oder both',
    preset          VARCHAR(32)   NULL COMMENT 'Schlüssel der Vorlage, aus der der Eintrag stammt',
    enabled         TINYINT(1)    NOT NULL DEFAULT 1,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_call_restrictions_name (name),
    UNIQUE KEY uq_call_restrictions_preset (preset)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE call_restriction_extensions (
    restriction_id  INT UNSIGNED NOT NULL,
    extension_id    INT UNSIGNED NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (restriction_id, extension_id),
    CONSTRAINT fk_cre_restriction FOREIGN KEY (restriction_id) REFERENCES call_restrictions (id) ON DELETE CASCADE,
    CONSTRAINT fk_cre_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE call_restriction_groups (
    restriction_id  INT UNSIGNED NOT NULL,
    group_id        INT UNSIGNED NOT NULL,
    PRIMARY KEY (restriction_id, group_id),
    CONSTRAINT fk_crg_restriction FOREIGN KEY (restriction_id) REFERENCES call_restrictions (id) ON DELETE CASCADE,
    CONSTRAINT fk_crg_group FOREIGN KEY (group_id) REFERENCES extension_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sperrliste (F-TEL-14) gilt jetzt wahlweise auch für ausgehende Anrufe.
-- Bisherige Einträge sperrten nur eingehend und bleiben so.
ALTER TABLE blocked_numbers
    ADD COLUMN direction VARCHAR(8) NOT NULL DEFAULT 'both' COMMENT 'inbound, outbound oder both' AFTER number;
UPDATE blocked_numbers SET direction = 'inbound';
