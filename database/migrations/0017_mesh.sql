-- Knotenverbund: verteilte CENX-Knoten mit Notbetrieb (Lastenheft M-KNO, B-SW-01/02)
--
-- Jeder Knoten ist eine vollständige CENX-Anlage mit eigenem Nummernbereich.
-- Der Dienst `bin/cenx mesh:run` tauscht alle paar Sekunden verschlüsselte
-- Routing-Meldungen mit den Nachbarn aus und schreibt die Wege in die
-- Asterisk-Datenbank (AstDB, Familie cenxroute); der Wählplan liest sie dort
-- ohne Neuladen. Kein Datenbank-Cluster: jeder Knoten hat seine eigene MariaDB,
-- gemeinsame Stammdaten werden versioniert abgeglichen (mesh_records).

-- Standortverbindungen dienen als Erstkontakt zu Nachbarknoten
ALTER TABLE site_links
    ADD COLUMN mesh       TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'Gegenstelle ist ein CENX-Knoten im Verbund'
        AFTER enabled,
    ADD COLUMN mesh_cost  SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Kosten der Verbindung, kleiner = bevorzugt'
        AFTER mesh,
    ADD COLUMN mesh_url   VARCHAR(255)      NOT NULL DEFAULT '' COMMENT 'Webadresse, leer = https://<Adresse>'
        AFTER mesh_cost;

-- Bekannte Knoten (aus Routing-Meldungen gelernt) und ihr Zustand
CREATE TABLE mesh_nodes (
    node_id       VARCHAR(32)       NOT NULL,
    name          VARCHAR(64)       NOT NULL DEFAULT '',
    api_url       VARCHAR(255)      NOT NULL DEFAULT '',
    sip_host      VARCHAR(255)      NOT NULL DEFAULT '',
    sip_port      SMALLINT UNSIGNED NOT NULL DEFAULT 5060,
    sip_transport VARCHAR(3)        NOT NULL DEFAULT 'udp',
    ranges        VARCHAR(255)      NOT NULL DEFAULT '' COMMENT 'Nummernbereiche, durch Komma getrennt',
    guests        TEXT              NULL COMMENT 'JSON: Nummern, die dort als Gast angemeldet sind',
    reachable     TINYINT(1)        NOT NULL DEFAULT 0,
    direct        TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'Nachbar: Meldungen direkt ausgetauscht',
    via           VARCHAR(32)       NULL COMMENT 'nächster Knoten auf dem Weg',
    path          VARCHAR(255)      NOT NULL DEFAULT '',
    hops          TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    cost          INT UNSIGNED      NOT NULL DEFAULT 0,
    link_cost     SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    rtt_ms        INT UNSIGNED      NULL,
    loss_pct      TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    announcement  MEDIUMTEXT        NULL COMMENT 'letzte Routing-Meldung des Nachbarn (JSON)',
    boot          VARCHAR(32)       NOT NULL DEFAULT '',
    seq           BIGINT UNSIGNED   NOT NULL DEFAULT 0,
    last_heard    DATETIME          NULL COMMENT 'letzte direkte Meldung',
    last_seen     DATETIME          NULL COMMENT 'zuletzt erreichbar (direkt oder über andere)',
    last_sync     DATETIME          NULL COMMENT 'letzter erfolgreicher Abgleich der Stammdaten',
    first_seen    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (node_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versionen der abgeglichenen Stammdaten: jüngste Änderung je Datensatz gewinnt
CREATE TABLE mesh_records (
    dataset     VARCHAR(32)     NOT NULL,
    record_key  VARCHAR(64)     NOT NULL,
    version     BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Zeitpunkt der Änderung in Mikrosekunden (UTC)',
    origin      VARCHAR(32)     NOT NULL DEFAULT '' COMMENT 'Knoten, auf dem geändert wurde',
    hash        CHAR(64)        NOT NULL DEFAULT '',
    deleted     TINYINT(1)      NOT NULL DEFAULT 0,
    PRIMARY KEY (dataset, record_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Firmenkontakte brauchen eine knotenübergreifende Kennung
ALTER TABLE contacts
    ADD COLUMN mesh_uuid CHAR(36) NULL AFTER owner_user_id,
    ADD UNIQUE KEY uq_contacts_mesh_uuid (mesh_uuid);

-- Ausweich-Konten: Zugänge der Geräte eines anderen Knotens, für den dieser
-- Knoten Ausweich-Knoten ist. Melden sich die Geräte hier an, weil ihr Knoten
-- ausgefallen ist, telefonieren sie hier als Gast weiter.
CREATE TABLE mesh_guests (
    endpoint      VARCHAR(64)  NOT NULL,
    origin        VARCHAR(32)  NOT NULL,
    number        VARCHAR(32)  NOT NULL,
    display_name  VARCHAR(128) NOT NULL DEFAULT '',
    secret        VARCHAR(128) NOT NULL,
    srtp          TINYINT(1)   NOT NULL DEFAULT 0,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (endpoint),
    KEY idx_mesh_guests_origin (origin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
