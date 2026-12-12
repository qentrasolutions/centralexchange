-- Empfang / Vermittlung: Weckrufe. Der Empfang stellt einen Weckruf für eine
-- Nebenstelle (einmalig, täglich oder werktags). bin/tx9 wakeup:run ruft
-- minütlich fällige Weckrufe über Asterisk an; die Person bestätigt mit 1
-- oder schlummert mit 2. Ohne Bestätigung wird wiederholt, danach gilt der
-- Weckruf als verpasst und der Empfang sieht ihn rot markiert.
CREATE TABLE wakeup_calls (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    extension_id    INT UNSIGNED NOT NULL,
    wake_time       TIME         NOT NULL COMMENT 'Gewünschte Uhrzeit (für Wiederholungen)',
    repeat_mode     ENUM('once', 'daily', 'weekdays') NOT NULL DEFAULT 'once',
    due_at          DATETIME     NOT NULL COMMENT 'Nächster Anruf (Ortszeit des Servers), auch nach Schlummern/Wiederholen',
    status          ENUM('scheduled', 'calling', 'done', 'cancelled') NOT NULL DEFAULT 'scheduled',
    attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Anrufversuche für den aktuellen Termin',
    snoozes         TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_attempt_at DATETIME     NULL,
    result          ENUM('confirmed', 'missed') NULL COMMENT 'Ergebnis des letzten Termins',
    result_at       DATETIME     NULL,
    note            VARCHAR(255) NOT NULL DEFAULT '',
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY wakeup_due (status, due_at),
    CONSTRAINT wakeup_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE,
    CONSTRAINT wakeup_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
