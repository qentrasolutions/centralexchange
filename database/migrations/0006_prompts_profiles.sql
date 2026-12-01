-- Ansagen überall verwendbar und per Telefon oder Browser aufnehmbar;
-- Profil mit Bild und Firmendaten für Benutzerkonten.

-- ---------------------------------------------------------------------------
-- Ansagen-Bibliothek: Beschreibung und Herkunft (Datei, Browser, Telefon)
-- ---------------------------------------------------------------------------
ALTER TABLE prompts
    ADD COLUMN description VARCHAR(255) NOT NULL DEFAULT '' AFTER kind,
    ADD COLUMN source ENUM('upload', 'browser', 'phone') NOT NULL DEFAULT 'upload' AFTER description;

-- Begrüßung vor dem Ziel und Ansage außerhalb der Bürozeiten (Tag/Nacht)
ALTER TABLE dids
    ADD COLUMN greeting_prompt_id INT UNSIGNED NULL AFTER cid_name_prefix,
    ADD COLUMN closed_prompt_id INT UNSIGNED NULL AFTER greeting_prompt_id,
    ADD CONSTRAINT fk_dids_greeting FOREIGN KEY (greeting_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_dids_closed_prompt FOREIGN KEY (closed_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL;

-- Ansage, bevor die Klingelgruppe klingelt
ALTER TABLE ring_groups
    ADD COLUMN announce_prompt_id INT UNSIGNED NULL AFTER cid_name_prefix,
    ADD CONSTRAINT fk_ring_groups_prompt FOREIGN KEY (announce_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL;

-- Begrüßung beim Eintritt und wiederkehrende Ansage während des Wartens
ALTER TABLE queues
    ADD COLUMN join_prompt_id INT UNSIGNED NULL AFTER moh_prompt_id,
    ADD COLUMN periodic_prompt_id INT UNSIGNED NULL AFTER join_prompt_id,
    ADD COLUMN periodic_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 60 AFTER periodic_prompt_id,
    ADD CONSTRAINT fk_queues_join_prompt FOREIGN KEY (join_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_queues_periodic_prompt FOREIGN KEY (periodic_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL;

-- Darf von diesem Telefon aus Ansagen aufnehmen (Kennziffer *77)
ALTER TABLE extensions
    ADD COLUMN may_record_prompts TINYINT(1) NOT NULL DEFAULT 0 AFTER recording_enabled;

-- ---------------------------------------------------------------------------
-- Benutzerprofil: Bild und Firmendaten für Admin, Webclient und Telefonbuch
-- ---------------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN first_name     VARCHAR(64)  NOT NULL DEFAULT '' AFTER display_name,
    ADD COLUMN last_name      VARCHAR(64)  NOT NULL DEFAULT '' AFTER first_name,
    ADD COLUMN company        VARCHAR(128) NOT NULL DEFAULT '' AFTER last_name,
    ADD COLUMN department     VARCHAR(64)  NOT NULL DEFAULT '' AFTER company,
    ADD COLUMN position       VARCHAR(64)  NOT NULL DEFAULT '' AFTER department,
    ADD COLUMN location       VARCHAR(64)  NOT NULL DEFAULT '' AFTER position,
    ADD COLUMN phone_business VARCHAR(32)  NOT NULL DEFAULT '' AFTER location,
    ADD COLUMN phone_mobile   VARCHAR(32)  NOT NULL DEFAULT '' AFTER phone_business,
    ADD COLUMN avatar         MEDIUMBLOB   NULL COMMENT 'JPEG/PNG/WebP, höchstens 256x256' AFTER phone_mobile,
    ADD COLUMN avatar_mime    VARCHAR(32)  NULL AFTER avatar,
    ADD COLUMN avatar_hash    CHAR(40)     NULL AFTER avatar_mime,
    ADD KEY idx_users_department (department);
