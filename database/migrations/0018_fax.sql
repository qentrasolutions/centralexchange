-- Fax: Faxboxen, Faxjournal und T.38 je Trunk
--
-- fax_boxes: ein Faxeingang mit Absenderkennung. Anrufe erreichen ihn als Ziel
-- einer eingehenden Regel (Destination 'fax') oder intern über die Nummer der
-- Box (z. B. ein analoges Faxgerät am ATA). Empfangene Faxe gehen als PDF an
-- die E-Mail-Adressen der Box und liegen im Webclient der Mitglieder.
--   number        interne Nummer (gemeinsamer Nummernraum), optional
--   station_id    Absenderkennung (CSID/TSI), meist die eigene Faxnummer
--   header        Kopfzeile auf gesendeten Seiten
--   caller_id     Rufnummer beim Senden (leer = Standard des Trunks)
--   permission    Berechtigungsstufe beim Senden (wie bei Nebenstellen)
--   may_send      Mitglieder dürfen aus dieser Box senden
CREATE TABLE fax_boxes (
    id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)   NOT NULL,
    number          VARCHAR(6)    NULL,
    station_id      VARCHAR(20)   NOT NULL DEFAULT '',
    header          VARCHAR(50)   NOT NULL DEFAULT '',
    email           VARCHAR(500)  NOT NULL DEFAULT '' COMMENT 'Empfänger der PDFs, durch Komma getrennt',
    notify_members  TINYINT(1)    NOT NULL DEFAULT 1 COMMENT 'PDF auch an die E-Mail der Mitglieder',
    caller_id       VARCHAR(32)   NULL,
    permission      VARCHAR(16)   NOT NULL DEFAULT 'national',
    may_send        TINYINT(1)    NOT NULL DEFAULT 1,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fax_boxes_name (name),
    UNIQUE KEY uq_fax_boxes_number (number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wer die Box im Webclient sieht (und daraus senden darf)
CREATE TABLE fax_box_members (
    fax_box_id   INT UNSIGNED      NOT NULL,
    extension_id INT UNSIGNED      NOT NULL,
    position     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (fax_box_id, extension_id),
    KEY idx_fax_box_members_extension (extension_id),
    CONSTRAINT fk_fax_box_members_box FOREIGN KEY (fax_box_id) REFERENCES fax_boxes (id) ON DELETE CASCADE,
    CONSTRAINT fk_fax_box_members_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Faxjournal: jedes empfangene und gesendete Fax
--   direction 'in'   status received | failed
--   direction 'out'  status queued | sending | retry | sent | failed | cancelled
--   source           web (Webclient), mail (Mail-to-Fax), phone (Faxgerät)
--   file             PDF im Faxarchiv (Dateiname, ohne Pfad)
--   call_id          eindeutige Kennung des Anrufs (Eingang), verhindert doppelten Import
CREATE TABLE fax_jobs (
    id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    direction        VARCHAR(3)        NOT NULL,
    status           VARCHAR(16)       NOT NULL,
    box_id           INT UNSIGNED      NULL,
    user_id          INT UNSIGNED      NULL COMMENT 'Absender (ausgehend)',
    source           VARCHAR(8)        NOT NULL DEFAULT 'web',
    remote_number    VARCHAR(32)       NOT NULL DEFAULT '',
    remote_station   VARCHAR(64)       NOT NULL DEFAULT '',
    pages            SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    bitrate          INT UNSIGNED      NULL,
    original_name    VARCHAR(255)      NOT NULL DEFAULT '',
    file             VARCHAR(80)       NULL,
    call_id          VARCHAR(80)       NULL,
    attempts         TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    max_attempts     TINYINT UNSIGNED  NOT NULL DEFAULT 3,
    next_attempt_at  DATETIME          NULL,
    started_at       DATETIME          NULL COMMENT 'letzter Wählversuch',
    error            VARCHAR(255)      NOT NULL DEFAULT '',
    seen             TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'im Webclient geöffnet',
    mailed           TINYINT(1)        NOT NULL DEFAULT 0,
    created_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at     DATETIME          NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fax_jobs_call (call_id),
    KEY idx_fax_jobs_box (box_id, created_at),
    KEY idx_fax_jobs_status (status, next_attempt_at),
    CONSTRAINT fk_fax_jobs_box FOREIGN KEY (box_id) REFERENCES fax_boxes (id) ON DELETE SET NULL,
    CONSTRAINT fk_fax_jobs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- T.38 (Fax über UDPTL) je Trunk; ohne T.38 läuft Fax als Audio über G.711
ALTER TABLE trunks
    ADD COLUMN t38 TINYINT(1) NOT NULL DEFAULT 0 AFTER srtp;
