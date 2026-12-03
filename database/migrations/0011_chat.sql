-- Interner Chat im Webclient: Einzel- und Gruppenchats zwischen Benutzerkonten.
--
-- Jede Änderung an einem Gespräch (neue Nachricht, Name geändert, Person
-- hinzugefügt oder ausgetreten) ist eine Zeile in chat_messages. Der Client
-- muss sich darum nur die höchste gesehene Nachrichten-ID merken, um alles
-- Neue abzuholen. Gelesen-Stände stehen je Person in chat_members.last_read_id.

CREATE TABLE chat_conversations (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    type            ENUM('direct', 'group') NOT NULL,
    title           VARCHAR(100) NOT NULL DEFAULT '' COMMENT 'nur Gruppen',
    direct_key      VARCHAR(32)  NULL COMMENT 'Einzelchat: kleinere:größere Benutzer-ID, damit es je Paar nur einen gibt',
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_chat_direct (direct_key),
    CONSTRAINT fk_chat_conversation_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chat_members (
    conversation_id INT UNSIGNED    NOT NULL,
    user_id         INT UNSIGNED    NOT NULL,
    last_read_id    BIGINT UNSIGNED NOT NULL DEFAULT 0,
    muted           TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'keine Benachrichtigung und kein Ton',
    joined_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (conversation_id, user_id),
    KEY idx_chat_members_user (user_id),
    CONSTRAINT fk_chat_members_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations (id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_members_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chat_messages (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversation_id INT UNSIGNED    NOT NULL,
    user_id         INT UNSIGNED    NULL COMMENT 'Absender; NULL, wenn das Konto gelöscht wurde',
    kind            ENUM('text', 'system') NOT NULL DEFAULT 'text',
    body            TEXT            NOT NULL COMMENT 'Text bzw. bei system ein JSON wie {"event":"joined","users":[…]}',
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
    PRIMARY KEY (id),
    KEY idx_chat_messages_conversation (conversation_id, id),
    CONSTRAINT fk_chat_messages_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations (id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_messages_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
