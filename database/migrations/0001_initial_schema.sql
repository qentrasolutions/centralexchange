-- CentralExchange – Grundschema (MariaDB 10.6+ / MySQL 8.0+)
-- Konventionen: InnoDB, utf8mb4, Zeitstempel in UTC, Primärschlüssel BIGINT/INT UNSIGNED.

-- ---------------------------------------------------------------------------
-- Benutzer und Rollen (F-ADM-03, Rollen laut Lastenheft Abschnitt 3)
-- Eine Tabelle für alle Menschen: Admin-Webinterface und Benutzer-Webclient
-- verwenden dieselben Konten, die Rolle entscheidet über den Zugriff.
-- ---------------------------------------------------------------------------
CREATE TABLE users (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username        VARCHAR(64)  NOT NULL,
    email           VARCHAR(255) NOT NULL,
    display_name    VARCHAR(128) NOT NULL DEFAULT '',
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('system_admin', 'telephony_admin', 'supervisor', 'reception', 'user')
                    NOT NULL DEFAULT 'user',
    totp_secret     VARBINARY(255) NULL COMMENT 'NF-SEC-04, Zwei-Faktor (folgt)',
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    last_login_at   DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fehlgeschlagene und erfolgreiche Anmeldungen für die Sperre (NF-SEC-03)
CREATE TABLE login_attempts (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username        VARCHAR(64)  NOT NULL,
    ip_address      VARCHAR(45)  NOT NULL,
    success         TINYINT(1)   NOT NULL,
    attempted_at    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_login_attempts_user (username, attempted_at),
    KEY idx_login_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Revisionsprotokoll aller administrativen Änderungen (NF-SEC-08).
-- Die Anwendung schreibt nur INSERTs; der DB-Benutzer der Webanwendung
-- sollte in Produktion kein UPDATE/DELETE-Recht auf diese Tabelle haben.
CREATE TABLE audit_log (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NULL,
    username        VARCHAR(64)  NOT NULL,
    action          VARCHAR(64)  NOT NULL,
    entity_type     VARCHAR(64)  NULL,
    entity_id       VARCHAR(64)  NULL,
    details         TEXT         NULL COMMENT 'JSON',
    ip_address      VARCHAR(45)  NULL,
    created_at      DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_audit_log_created (created_at),
    KEY idx_audit_log_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ereignisprotokoll für das Dashboard (F-UI-07)
CREATE TABLE event_log (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    severity        ENUM('info', 'warning', 'error') NOT NULL DEFAULT 'info',
    source          VARCHAR(64)  NOT NULL,
    event_code      VARCHAR(16)  NOT NULL,
    message         VARCHAR(1024) NOT NULL,
    created_at      DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_event_log_created (created_at),
    KEY idx_event_log_severity (severity, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Systemeinstellungen als Schlüssel/Wert (Hostname, Limits, Wahlplan …)
CREATE TABLE settings (
    name            VARCHAR(64)  NOT NULL,
    value           TEXT         NOT NULL,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (name, value) VALUES
    ('extension_length', '3'),          -- F-TEL-01: Länge der Kurzwahl
    ('max_concurrent_calls', '15'),     -- NF-PER-01 / NF-SEC-05
    ('software_version', '0.1.0-dev'),
    ('fqdn', '');

-- ---------------------------------------------------------------------------
-- Telefonie
-- ---------------------------------------------------------------------------

-- SIP-Trunks (F-TEL-02, S-01)
CREATE TABLE trunks (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                VARCHAR(64)  NOT NULL,
    provider            VARCHAR(128) NOT NULL DEFAULT '',
    host                VARCHAR(255) NOT NULL,
    port                SMALLINT UNSIGNED NOT NULL DEFAULT 5060,
    transport           ENUM('udp', 'tcp', 'tls') NOT NULL DEFAULT 'udp',
    auth_mode           ENUM('register', 'ip') NOT NULL DEFAULT 'register',
    username            VARCHAR(128) NULL,
    secret              VARCHAR(255) NULL,
    from_user           VARCHAR(128) NULL,
    from_domain         VARCHAR(255) NULL,
    outbound_proxy      VARCHAR(255) NULL,
    caller_id_number    VARCHAR(32)  NULL COMMENT 'F-TEL-06: Standard-Anrufer-ID',
    max_channels        SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = unbegrenzt',
    codecs              VARCHAR(128) NOT NULL DEFAULT 'alaw,g722,opus' COMMENT 'S-02',
    priority            SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Reihenfolge für Ausfallroute',
    is_emergency_trunk  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'F-TEL-07',
    enabled             TINYINT(1)   NOT NULL DEFAULT 1,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_trunks_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nebenstellen (F-TEL-01, F-TEL-05, F-TEL-06, F-VM-01)
CREATE TABLE extensions (
    id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    number                  VARCHAR(10)  NOT NULL COMMENT 'Interne Kurzwahl, nur Ziffern',
    display_name            VARCHAR(128) NOT NULL,
    user_id                 INT UNSIGNED NULL,
    email                   VARCHAR(255) NULL,
    sip_username            VARCHAR(64)  NOT NULL,
    sip_secret              VARCHAR(128) NOT NULL COMMENT 'NF-SEC-02: automatisch generiert',
    max_contacts            TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Tischtelefon, Browser, App',
    outbound_caller_id      VARCHAR(32)  NULL,
    caller_id_restricted    TINYINT(1)   NOT NULL DEFAULT 0,
    outbound_permission     ENUM('internal', 'national', 'mobile', 'international', 'premium')
                            NOT NULL DEFAULT 'mobile' COMMENT 'F-TEL-08, NF-SEC-05: Ausland/Mehrwert standardmäßig gesperrt',
    voicemail_enabled       TINYINT(1)   NOT NULL DEFAULT 1,
    voicemail_pin_hash      VARCHAR(255) NULL,
    do_not_disturb          TINYINT(1)   NOT NULL DEFAULT 0,
    forward_always          VARCHAR(32)  NULL,
    forward_busy            VARCHAR(32)  NULL,
    forward_no_answer       VARCHAR(32)  NULL,
    forward_unavailable     VARCHAR(32)  NULL,
    ring_timeout_seconds    TINYINT UNSIGNED NOT NULL DEFAULT 20,
    recording_enabled       TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'NF-DS-04',
    enabled                 TINYINT(1)   NOT NULL DEFAULT 1,
    created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_extensions_number (number),
    UNIQUE KEY uq_extensions_sip_username (sip_username),
    KEY idx_extensions_user (user_id),
    CONSTRAINT fk_extensions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Durchwahlen / Rufnummern des Providers (F-TEL-03)
-- Das Ziel wird polymorph gespeichert, weil Gruppen, IVRs und Warteschlangen
-- erst in späteren Schritten eigene Tabellen bekommen.
CREATE TABLE dids (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    number              VARCHAR(32)  NOT NULL COMMENT 'E.164, z. B. +4312345678',
    trunk_id            INT UNSIGNED NOT NULL,
    description         VARCHAR(128) NOT NULL DEFAULT '',
    destination_type    ENUM('extension', 'ring_group', 'ivr', 'queue', 'voicemail', 'hangup')
                        NOT NULL DEFAULT 'extension',
    destination_id      INT UNSIGNED NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dids_number (number),
    KEY idx_dids_trunk (trunk_id),
    CONSTRAINT fk_dids_trunk FOREIGN KEY (trunk_id) REFERENCES trunks (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gesprächsdatensätze (F-REP-01). Spalten entsprechen dem Standardschema von
-- Asterisk cdr_adaptive_odbc, damit Asterisk direkt hierher schreiben kann.
CREATE TABLE cdr (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    calldate        DATETIME     NOT NULL,
    clid            VARCHAR(80)  NOT NULL DEFAULT '',
    src             VARCHAR(80)  NOT NULL DEFAULT '',
    dst             VARCHAR(80)  NOT NULL DEFAULT '',
    dcontext        VARCHAR(80)  NOT NULL DEFAULT '',
    channel         VARCHAR(80)  NOT NULL DEFAULT '',
    dstchannel      VARCHAR(80)  NOT NULL DEFAULT '',
    lastapp         VARCHAR(80)  NOT NULL DEFAULT '',
    lastdata        VARCHAR(80)  NOT NULL DEFAULT '',
    duration        INT UNSIGNED NOT NULL DEFAULT 0,
    billsec         INT UNSIGNED NOT NULL DEFAULT 0,
    disposition     VARCHAR(45)  NOT NULL DEFAULT '',
    amaflags        INT          NOT NULL DEFAULT 0,
    accountcode     VARCHAR(20)  NOT NULL DEFAULT '',
    uniqueid        VARCHAR(150) NOT NULL DEFAULT '',
    linkedid        VARCHAR(150) NOT NULL DEFAULT '',
    userfield       VARCHAR(255) NOT NULL DEFAULT '',
    peeraccount     VARCHAR(20)  NOT NULL DEFAULT '',
    sequence        INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_cdr_calldate (calldate),
    KEY idx_cdr_src (src),
    KEY idx_cdr_dst (dst),
    KEY idx_cdr_uniqueid (uniqueid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- IP-Sperrliste (NF-SEC-03); befüllt später durch fail2ban-Anbindung oder manuell
CREATE TABLE blocked_ips (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address      VARCHAR(45)  NOT NULL,
    reason          VARCHAR(255) NOT NULL DEFAULT '',
    blocked_until   DATETIME     NULL COMMENT 'NULL = dauerhaft',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_blocked_ips_ip (ip_address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
