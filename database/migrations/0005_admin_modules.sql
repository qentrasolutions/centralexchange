-- Verwaltungsbereiche des Admin-Webinterface (F-ADM-01): Gruppen, Kontakte,
-- Telefone, Regeln, Zeitpläne, Sprachmenüs, Klingelgruppen, Warteschlangen,
-- Standortverbindungen, Ansagen, Sperrliste, Aufzeichnungen.
--
-- Ziele (Durchwahl, Überlauf, Taste im Sprachmenü …) werden überall gleich
-- gespeichert: <name>_type, <name>_id (Datensatz) und <name>_number (externe Nummer).

-- ---------------------------------------------------------------------------
-- Ansagen und Wartemusik (F-ACD-01, F-TEL-10). Die Audiodatei liegt in der
-- Datenbank, damit sie mitgesichert wird; beim Übernehmen schreibt CENX sie
-- in das Sound-Verzeichnis von Asterisk.
-- ---------------------------------------------------------------------------
CREATE TABLE prompts (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    kind            ENUM('prompt', 'moh') NOT NULL DEFAULT 'prompt' COMMENT 'Ansage oder Wartemusik',
    sample_rate     MEDIUMINT UNSIGNED NOT NULL DEFAULT 8000,
    duration_ms     INT UNSIGNED NOT NULL DEFAULT 0,
    audio           MEDIUMBLOB   NOT NULL COMMENT 'WAV, PCM 16 bit mono',
    audio_hash      CHAR(64)     NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prompts_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Gruppen / Abteilungen: Heranholen (F-TEL-09), Durchsage (F-TEL-12)
-- ---------------------------------------------------------------------------
CREATE TABLE extension_groups (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    description     VARCHAR(255) NOT NULL DEFAULT '',
    pickup_enabled  TINYINT(1)   NOT NULL DEFAULT 1,
    paging_number   VARCHAR(10)  NULL COMMENT 'Durchsage an alle Mitglieder',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_extension_groups_name (name),
    UNIQUE KEY uq_extension_groups_paging (paging_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE extension_group_members (
    group_id        INT UNSIGNED NOT NULL,
    extension_id    INT UNSIGNED NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (group_id, extension_id),
    CONSTRAINT fk_egm_group FOREIGN KEY (group_id) REFERENCES extension_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_egm_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Kontakte: Firmentelefonbuch und persönliche Kontakte (F-USR-02, F-ADM-02)
-- ---------------------------------------------------------------------------
CREATE TABLE contacts (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_user_id   INT UNSIGNED NULL COMMENT 'NULL = Firmentelefonbuch',
    first_name      VARCHAR(64)  NOT NULL DEFAULT '',
    last_name       VARCHAR(64)  NOT NULL DEFAULT '',
    company         VARCHAR(128) NOT NULL DEFAULT '',
    department      VARCHAR(64)  NOT NULL DEFAULT '',
    phone_business  VARCHAR(32)  NOT NULL DEFAULT '',
    phone_mobile    VARCHAR(32)  NOT NULL DEFAULT '',
    phone_other     VARCHAR(32)  NOT NULL DEFAULT '',
    email           VARCHAR(255) NOT NULL DEFAULT '',
    notes           VARCHAR(1024) NOT NULL DEFAULT '',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_contacts_name (last_name, first_name),
    KEY idx_contacts_business (phone_business),
    KEY idx_contacts_mobile (phone_mobile),
    CONSTRAINT fk_contacts_owner FOREIGN KEY (owner_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Telefone und Provisionierung (F-END-01 bis F-END-03)
-- ---------------------------------------------------------------------------
CREATE TABLE phones (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    mac             CHAR(12)     NOT NULL COMMENT 'klein, ohne Trennzeichen',
    vendor          ENUM('yealink', 'snom', 'grandstream') NOT NULL,
    model           VARCHAR(64)  NOT NULL DEFAULT '',
    label           VARCHAR(64)  NOT NULL DEFAULT '',
    extension_id    INT UNSIGNED NULL,
    blf_keys        VARCHAR(512) NOT NULL DEFAULT '' COMMENT 'Funktionstasten: Nummern, durch Komma getrennt',
    transport       ENUM('udp', 'tcp', 'tls') NOT NULL DEFAULT 'udp',
    last_provisioned_at DATETIME NULL,
    last_provisioned_ip VARCHAR(45) NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_phones_mac (mac),
    CONSTRAINT fk_phones_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Zeitpläne (F-ACD-03, F-ACD-04)
-- ---------------------------------------------------------------------------
CREATE TABLE schedules (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    hours           TEXT         NOT NULL COMMENT 'JSON: Wochentag 1-7 => ["08:00-12:00", …]',
    austrian_holidays TINYINT(1) NOT NULL DEFAULT 1,
    closed_dates    TEXT         NOT NULL COMMENT 'Sonderzeiten: ein Datum (TT.MM. oder JJJJ-MM-TT) pro Zeile',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_schedules_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Eingehende Regeln: Durchwahlen bekommen Ziele aller Art, Zeitplan und Ziel
-- außerhalb der Bürozeiten (F-TEL-03, F-ACD-03)
-- ---------------------------------------------------------------------------
ALTER TABLE dids
    MODIFY destination_type VARCHAR(16) NOT NULL DEFAULT 'extension',
    ADD COLUMN destination_number VARCHAR(32) NULL AFTER destination_id,
    ADD COLUMN schedule_id INT UNSIGNED NULL AFTER destination_number,
    ADD COLUMN closed_type VARCHAR(16) NOT NULL DEFAULT 'hangup' AFTER schedule_id,
    ADD COLUMN closed_id INT UNSIGNED NULL AFTER closed_type,
    ADD COLUMN closed_number VARCHAR(32) NULL AFTER closed_id,
    ADD COLUMN cid_name_prefix VARCHAR(32) NOT NULL DEFAULT '' AFTER closed_number,
    ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER cid_name_prefix,
    ADD CONSTRAINT fk_dids_schedule FOREIGN KEY (schedule_id) REFERENCES schedules (id) ON DELETE SET NULL;

-- Sperrliste für eingehende Rufnummern (F-TEL-14)
CREATE TABLE blocked_numbers (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    number          VARCHAR(32)  NOT NULL,
    description     VARCHAR(128) NOT NULL DEFAULT '',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_blocked_numbers_number (number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Ausgehende Regeln (F-TEL-08): Präfix, Umschreibung, Trunks in Reihenfolge
-- ---------------------------------------------------------------------------
CREATE TABLE outbound_rules (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'kleinere Zahl wird zuerst geprüft',
    prefixes        VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'durch Komma getrennt, leer = alle Nummern',
    min_length      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_length      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    strip_digits    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    prepend         VARCHAR(16)  NOT NULL DEFAULT '',
    caller_id       VARCHAR(32)  NOT NULL DEFAULT '',
    trunk1_id       INT UNSIGNED NULL,
    trunk2_id       INT UNSIGNED NULL,
    trunk3_id       INT UNSIGNED NULL,
    enabled         TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_outbound_rules_name (name),
    CONSTRAINT fk_orules_trunk1 FOREIGN KEY (trunk1_id) REFERENCES trunks (id) ON DELETE SET NULL,
    CONSTRAINT fk_orules_trunk2 FOREIGN KEY (trunk2_id) REFERENCES trunks (id) ON DELETE SET NULL,
    CONSTRAINT fk_orules_trunk3 FOREIGN KEY (trunk3_id) REFERENCES trunks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Sprachmenüs (F-ACD-01)
-- ---------------------------------------------------------------------------
CREATE TABLE ivrs (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    number          VARCHAR(10)  NULL COMMENT 'interne Nummer zum Testen und Weiterverbinden',
    prompt_id       INT UNSIGNED NULL,
    timeout_seconds TINYINT UNSIGNED NOT NULL DEFAULT 5,
    repeat_count    TINYINT UNSIGNED NOT NULL DEFAULT 2,
    direct_dial     TINYINT(1)   NOT NULL DEFAULT 1 COMMENT 'Nebenstelle während der Ansage wählbar',
    timeout_type    VARCHAR(16)  NOT NULL DEFAULT 'hangup',
    timeout_id      INT UNSIGNED NULL,
    timeout_number  VARCHAR(32)  NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ivrs_name (name),
    UNIQUE KEY uq_ivrs_number (number),
    CONSTRAINT fk_ivrs_prompt FOREIGN KEY (prompt_id) REFERENCES prompts (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ivr_options (
    ivr_id          INT UNSIGNED NOT NULL,
    digit           CHAR(1)      NOT NULL COMMENT '0-9, * oder #',
    target_type     VARCHAR(16)  NOT NULL,
    target_id       INT UNSIGNED NULL,
    target_number   VARCHAR(32)  NULL,
    PRIMARY KEY (ivr_id, digit),
    CONSTRAINT fk_ivr_options_ivr FOREIGN KEY (ivr_id) REFERENCES ivrs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Klingelgruppen (F-ACD-02)
-- ---------------------------------------------------------------------------
CREATE TABLE ring_groups (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    number          VARCHAR(10)  NOT NULL,
    strategy        ENUM('ringall', 'hunt', 'rotate') NOT NULL DEFAULT 'ringall',
    ring_seconds    TINYINT UNSIGNED NOT NULL DEFAULT 20 COMMENT 'je Mitglied bzw. gesamt bei ringall',
    cid_name_prefix VARCHAR(32)  NOT NULL DEFAULT '',
    fallback_type   VARCHAR(16)  NOT NULL DEFAULT 'hangup',
    fallback_id     INT UNSIGNED NULL,
    fallback_number VARCHAR(32)  NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ring_groups_name (name),
    UNIQUE KEY uq_ring_groups_number (number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ring_group_members (
    ring_group_id   INT UNSIGNED NOT NULL,
    extension_id    INT UNSIGNED NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (ring_group_id, extension_id),
    CONSTRAINT fk_rgm_group FOREIGN KEY (ring_group_id) REFERENCES ring_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_rgm_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Warteschlangen (F-ACD-05, F-ACD-06)
-- ---------------------------------------------------------------------------
CREATE TABLE queues (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    number          VARCHAR(10)  NOT NULL,
    strategy        ENUM('ringall', 'leastrecent', 'fewestcalls', 'random', 'rrmemory', 'linear')
                    NOT NULL DEFAULT 'rrmemory',
    agent_ring_seconds TINYINT UNSIGNED NOT NULL DEFAULT 15,
    max_wait_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 300,
    wrapup_seconds  SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Nachbearbeitungszeit',
    announce_position TINYINT(1) NOT NULL DEFAULT 1,
    announce_frequency SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    moh_prompt_id   INT UNSIGNED NULL COMMENT 'Wartemusik, NULL = Standard',
    record_calls    TINYINT(1)   NOT NULL DEFAULT 0,
    fallback_type   VARCHAR(16)  NOT NULL DEFAULT 'hangup',
    fallback_id     INT UNSIGNED NULL,
    fallback_number VARCHAR(32)  NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_queues_name (name),
    UNIQUE KEY uq_queues_number (number),
    CONSTRAINT fk_queues_moh FOREIGN KEY (moh_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE queue_members (
    queue_id        INT UNSIGNED NOT NULL,
    extension_id    INT UNSIGNED NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Reihenfolge bzw. Priorität (Penalty)',
    PRIMARY KEY (queue_id, extension_id),
    CONSTRAINT fk_qm_queue FOREIGN KEY (queue_id) REFERENCES queues (id) ON DELETE CASCADE,
    CONSTRAINT fk_qm_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Standortverbindungen (F-ADM-09): SIP-Verbindung zu einer zweiten Anlage
-- ---------------------------------------------------------------------------
CREATE TABLE site_links (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    host            VARCHAR(255) NOT NULL,
    port            SMALLINT UNSIGNED NOT NULL DEFAULT 5060,
    transport       ENUM('udp', 'tcp', 'tls') NOT NULL DEFAULT 'udp',
    dial_prefix     VARCHAR(4)   NOT NULL DEFAULT '' COMMENT 'Vorwahl für den anderen Standort, leer = keine',
    number_length   TINYINT UNSIGNED NOT NULL DEFAULT 3,
    number_start    VARCHAR(4)   NOT NULL DEFAULT '' COMMENT 'Nummernbereich ohne Vorwahl, z. B. 2 für 2xx',
    strip_prefix    TINYINT(1)   NOT NULL DEFAULT 1,
    local_secret    VARCHAR(128) NOT NULL COMMENT 'Passwort, mit dem sich die Gegenstelle hier anmeldet',
    remote_username VARCHAR(64)  NOT NULL DEFAULT '',
    remote_secret   VARCHAR(255) NOT NULL DEFAULT '',
    allow_outbound  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'Gegenstelle darf über unsere Trunks nach außen',
    enabled         TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_site_links_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Aufzeichnung auch je Trunk (F-CC-01)
-- ---------------------------------------------------------------------------
ALTER TABLE trunks
    ADD COLUMN record_calls TINYINT(1) NOT NULL DEFAULT 0 AFTER is_emergency_trunk;

INSERT INTO settings (name, value) VALUES
    ('recording_announcement_id', ''),     -- Ansage vor der Aufzeichnung (NF-DS-04)
    ('recording_retention_days', '90'),    -- danach automatisch gelöscht, 0 = nie
    ('provisioning_username', ''),         -- HTTP-Zugang für Tischtelefone, erzeugt beim ersten Aufruf
    ('provisioning_password', ''),
    ('report_mask_numbers', '0');          -- letzte drei Ziffern in Anrufliste und Berichten ausblenden

-- ---------------------------------------------------------------------------
-- Eigenes Logo (Kopfleiste, Anmeldung, Browser-Icon)
-- ---------------------------------------------------------------------------
CREATE TABLE branding_assets (
    name        VARCHAR(32)  NOT NULL,
    mime_type   VARCHAR(64)  NOT NULL,
    data        MEDIUMBLOB   NOT NULL,
    hash        CHAR(40)     NOT NULL,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
