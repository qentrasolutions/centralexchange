-- Feste Gruppenchats im Webclient, vom Admin angelegt (Gruppen > Gruppenchats).
--
-- Ein Eintrag in chat_channels legt fest, wer dazugehört: alle aktiven Konten
-- oder eine Abteilung (Gruppe aus extension_groups: Konten mit einer Nebenstelle
-- in der Gruppe und Konten, deren Feld „Abteilung“ dem Gruppennamen entspricht).
-- Das Gespräch selbst ist eine gewöhnliche Gruppe in chat_conversations mit
-- channel_id; die Mitglieder gleicht Chat::syncChannels() laufend ab.
-- Benutzer können feste Gruppenchats weder umbenennen noch verlassen noch
-- Personen hinzufügen. Mit announce = 1 schreiben nur Administratoren
-- (Ankündigungen), alle anderen lesen.

CREATE TABLE chat_channels (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(100) NOT NULL,
    description     VARCHAR(255) NOT NULL DEFAULT '',
    audience        ENUM('all', 'group') NOT NULL DEFAULT 'all',
    group_id        INT UNSIGNED NULL COMMENT 'bei audience = group; gelöschte Gruppe: Mitglieder bleiben, wie sie sind',
    announce        TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'nur Administratoren dürfen schreiben',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_chat_channels_name (name),
    CONSTRAINT fk_chat_channels_group FOREIGN KEY (group_id) REFERENCES extension_groups (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE chat_conversations
    ADD COLUMN channel_id INT UNSIGNED NULL COMMENT 'fester Gruppenchat (chat_channels)' AFTER direct_key,
    ADD UNIQUE KEY uq_chat_conversations_channel (channel_id),
    ADD CONSTRAINT fk_chat_conversations_channel FOREIGN KEY (channel_id) REFERENCES chat_channels (id) ON DELETE CASCADE;
