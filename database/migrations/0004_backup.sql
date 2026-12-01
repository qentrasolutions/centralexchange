-- Backup und Wiederherstellung (F-ADM-05)

-- Aufträge an den Backup-Dienst (bin/cenx backup:worker, läuft als root per Cron).
-- Das Webinterface legt nur Aufträge an; Sichern und Wiederherstellen braucht
-- Zugriff auf Voicemails und Asterisk-Dateien, den www-data nicht hat.
-- Diese Tabelle wird bewusst nicht gesichert und bei einer Wiederherstellung
-- nicht überschrieben, damit der Verlauf der Anlage erhalten bleibt.
CREATE TABLE backup_jobs (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    type            ENUM('backup', 'restore') NOT NULL,
    status          ENUM('queued', 'running', 'done', 'failed') NOT NULL DEFAULT 'queued',
    trigger_source  ENUM('manual', 'schedule', 'pre_restore', 'cli') NOT NULL DEFAULT 'manual',
    upload          TINYINT(1)   NOT NULL DEFAULT 1 COMMENT 'an Speicherziele übertragen',
    archive         VARCHAR(128) NULL COMMENT 'Dateiname in var/backups',
    size_bytes      BIGINT UNSIGNED NULL,
    passphrase      VARBINARY(512) NULL COMMENT 'nur für Wiederherstellung, mit app_key verschlüsselt, nach dem Lauf gelöscht',
    requested_by    VARCHAR(64)  NOT NULL DEFAULT '',
    message         TEXT         NULL,
    created_at      DATETIME     NOT NULL,
    started_at      DATETIME     NULL,
    finished_at     DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_backup_jobs_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Speicherziele: Cloud (S3-kompatibel, WebDAV/Nextcloud) oder internes Netz
-- (SFTP, SMB, eingehängtes Verzeichnis z. B. NFS). Zugangsdaten in config sind
-- mit dem app_key verschlüsselt.
CREATE TABLE backup_targets (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(64)  NOT NULL,
    type            ENUM('s3', 'webdav', 'sftp', 'smb', 'directory') NOT NULL,
    enabled         TINYINT(1)   NOT NULL DEFAULT 1,
    config          TEXT         NOT NULL COMMENT 'JSON',
    keep_count      SMALLINT UNSIGNED NOT NULL DEFAULT 14 COMMENT 'Aufbewahrung: so viele neueste Sicherungen behalten',
    last_status     ENUM('ok', 'error') NULL,
    last_message    VARCHAR(1024) NULL,
    last_run_at     DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_backup_targets_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (name, value) VALUES
    ('backup_schedule', 'off'),           -- off, daily, weekly
    ('backup_time', '02:30'),             -- Uhrzeit in der Zeitzone des Servers
    ('backup_weekday', '7'),              -- 1 = Montag … 7 = Sonntag (nur wöchentlich)
    ('backup_keep_local', '7'),           -- Aufbewahrung auf dem Server
    ('backup_include_voicemail', '1'),
    ('backup_include_recordings', '1'),
    ('backup_include_cdr', '1'),
    ('backup_passphrase', ''),            -- verschlüsselt mit app_key; leer = Archive unverschlüsselt
    ('backup_last_scheduled', ''),        -- Zeitpunkt der letzten geplanten Sicherung (UTC)
    ('backup_worker_seen_at', '');        -- letzter Lauf des Backup-Dienstes (UTC)
