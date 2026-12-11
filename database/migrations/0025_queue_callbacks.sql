-- Warteschlangen mit Rückruf (F-ACD-05, F-ACD-06, F-CC-03): Wer wartet, kann
-- per Taste einen Rückruf anfordern, statt in der Leitung zu bleiben. Der Platz
-- in der Schlange bleibt erhalten: TX9 stellt einen Platzhalter an dieselbe
-- Position, und sobald ein Agent ihn annimmt, wählt die Anlage die Nummer des
-- Anrufers. Dazu Ansage der voraussichtlichen Wartezeit.
ALTER TABLE queues
    ADD COLUMN announce_holdtime TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Voraussichtliche Wartezeit ansagen' AFTER announce_frequency,
    ADD COLUMN callback_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER fallback_number,
    ADD COLUMN callback_key CHAR(1) NOT NULL DEFAULT '1' COMMENT 'Taste für den Rückruf' AFTER callback_enabled,
    ADD COLUMN callback_offer_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'Angebot nach … Sekunden, dann wiederholt' AFTER callback_key,
    ADD COLUMN callback_prompt_id INT UNSIGNED NULL COMMENT 'Ansage mit dem Angebot, NULL = Systemansage' AFTER callback_offer_seconds,
    ADD COLUMN callback_confirm_prompt_id INT UNSIGNED NULL COMMENT 'Bestätigung, NULL = Systemansage' AFTER callback_prompt_id,
    ADD COLUMN callback_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Versuche, den Anrufer zu erreichen' AFTER callback_confirm_prompt_id,
    ADD COLUMN callback_retry_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 120 COMMENT 'Pause zwischen den Versuchen' AFTER callback_attempts,
    ADD COLUMN callback_expire_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 120 COMMENT 'Ohne freien Agenten verfällt der Rückruf' AFTER callback_retry_seconds,
    ADD COLUMN callback_permission VARCHAR(16) NOT NULL DEFAULT 'national' COMMENT 'Wohin zurückgerufen werden darf' AFTER callback_expire_minutes,
    ADD COLUMN callback_caller_id VARCHAR(32) NULL COMMENT 'Übertragene Rufnummer beim Rückruf' AFTER callback_permission,
    ADD CONSTRAINT fk_queues_callback_prompt FOREIGN KEY (callback_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_queues_callback_confirm FOREIGN KEY (callback_confirm_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL;

-- Angeforderte Rückrufe. Status:
--   waiting    angefordert, Platzhalter noch nicht in der Schlange
--   queued     Platzhalter wartet in der Schlange auf einen Agenten
--   calling    ein Agent hat angenommen, die Anlage wählt den Anrufer
--   retry      nicht erreicht, nächster Versuch ab next_attempt_at (am Ende der Schlange)
--   done       verbunden
--   failed     nicht erreicht oder verfallen
--   cancelled  abgebrochen (Live-Ansicht)
CREATE TABLE queue_callbacks (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    queue_id        INT UNSIGNED NOT NULL,
    number          VARCHAR(32)  NOT NULL COMMENT 'Wählbare Nummer (national oder intern)',
    caller_number   VARCHAR(32)  NOT NULL DEFAULT '' COMMENT 'Rufnummer, wie sie angekommen ist',
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Platz in der Schlange beim Anfordern',
    waited_seconds  INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Wartezeit vor dem Anfordern',
    status          ENUM('waiting', 'queued', 'calling', 'retry', 'done', 'failed', 'cancelled')
                    NOT NULL DEFAULT 'waiting',
    attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME     NULL COMMENT 'UTC',
    started_at      DATETIME     NULL COMMENT 'UTC, Platzhalter zuletzt eingereiht',
    completed_at    DATETIME     NULL COMMENT 'UTC',
    agent           VARCHAR(32)  NULL COMMENT 'Nebenstelle, die zurückgerufen hat',
    error           VARCHAR(255) NULL,
    uniqueid        VARCHAR(64)  NOT NULL COMMENT 'Anruf, aus dem der Rückruf kam',
    created_at      DATETIME     NOT NULL COMMENT 'UTC',
    PRIMARY KEY (id),
    UNIQUE KEY uq_queue_callbacks_uniqueid (uniqueid),
    KEY idx_queue_callbacks_status (status, next_attempt_at),
    CONSTRAINT fk_qcb_queue FOREIGN KEY (queue_id) REFERENCES queues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
