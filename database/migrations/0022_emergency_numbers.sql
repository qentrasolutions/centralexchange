-- Notrufnummern frei einrichtbar (F-TEL-07)
--
-- Bisher waren die Notrufnummern fest im Code. Jetzt stehen sie in einer
-- Tabelle: Name, Nummer, Reihenfolge, bis zu fünf Trunks in fester Reihenfolge
-- (leer = automatisch: Notruf-Trunk zuerst, dann alle anderen nach Priorität),
-- eigene Rufnummer für die Leitstelle und Benachrichtigung (E-Mail-Adressen,
-- Nebenstellen im Webclient). Notrufe umgehen Berechtigungen, Sperren,
-- ausgehende Regeln und das Gesprächslimit, mit und ohne Amtsholung.
CREATE TABLE emergency_numbers (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    number          VARCHAR(16)  NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Reihenfolge in der Liste',
    enabled         TINYINT(1)   NOT NULL DEFAULT 1,
    trunk1_id       INT UNSIGNED NULL COMMENT 'NULL = automatisch (Notruf-Trunk zuerst)',
    trunk2_id       INT UNSIGNED NULL,
    trunk3_id       INT UNSIGNED NULL,
    trunk4_id       INT UNSIGNED NULL,
    trunk5_id       INT UNSIGNED NULL,
    caller_id       VARCHAR(32)  NOT NULL DEFAULT '' COMMENT 'leer = Rufnummer der Nebenstelle bzw. des Trunks',
    notify          TINYINT(1)   NOT NULL DEFAULT 1,
    notify_emails   VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'durch Komma getrennt',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_emergency_numbers_number (number),
    CONSTRAINT fk_emergency_trunk1 FOREIGN KEY (trunk1_id) REFERENCES trunks (id) ON DELETE SET NULL,
    CONSTRAINT fk_emergency_trunk2 FOREIGN KEY (trunk2_id) REFERENCES trunks (id) ON DELETE SET NULL,
    CONSTRAINT fk_emergency_trunk3 FOREIGN KEY (trunk3_id) REFERENCES trunks (id) ON DELETE SET NULL,
    CONSTRAINT fk_emergency_trunk4 FOREIGN KEY (trunk4_id) REFERENCES trunks (id) ON DELETE SET NULL,
    CONSTRAINT fk_emergency_trunk5 FOREIGN KEY (trunk5_id) REFERENCES trunks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nebenstellen, deren Webclient bei einem Notruf eine Meldung zeigt
CREATE TABLE emergency_number_notify (
    emergency_number_id INT UNSIGNED NOT NULL,
    extension_id        INT UNSIGNED NOT NULL,
    position            SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (emergency_number_id, extension_id),
    CONSTRAINT fk_emergency_notify_number FOREIGN KEY (emergency_number_id)
        REFERENCES emergency_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_emergency_notify_extension FOREIGN KEY (extension_id)
        REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bisher fest eingebaute Nummern übernehmen, damit sich nichts ändert
INSERT INTO emergency_numbers (name, number, position) VALUES
    ('Euronotruf', '112', 10),
    ('Feuerwehr', '122', 20),
    ('Polizei', '133', 30),
    ('Rettung', '144', 40),
    ('Bergrettung', '140', 50),
    ('Ärztenotdienst', '141', 60),
    ('Gasnotruf', '128', 70),
    ('Rat auf Draht', '147', 80);
