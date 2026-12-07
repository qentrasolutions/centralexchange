-- Dashboard: Telefone, die angemeldet, aber nicht erreichbar sind, und Zustand
-- der Knoten im Knotenverbund, jeweils mit Verlauf über 24 Stunden.
--
-- Je Minute eine Zeile; geschrieben beim Abruf des Dashboards und minütlich
-- von `bin/tx9 dashboard:sample`, Einträge älter als 7 Tage werden gelöscht.

-- Angemeldete Geräte (Tischtelefone, Webclient, Smartphones, Gäste anderer Knoten)
CREATE TABLE health_samples (
    sampled_at   DATETIME          NOT NULL COMMENT 'Minute (UTC)',
    registered   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    unreachable  SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'angemeldet, aber qualify (OPTIONS) unbeantwortet',
    PRIMARY KEY (sampled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seit wann ein angemeldetes Gerät nicht erreichbar ist
CREATE TABLE health_unreachable (
    endpoint     VARCHAR(64) NOT NULL,
    since        DATETIME    NOT NULL,
    seen_at      DATETIME    NOT NULL,
    PRIMARY KEY (endpoint)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zustand je Knoten: online, degraded (Verluste oder hohe Laufzeit), offline
CREATE TABLE mesh_node_samples (
    sampled_at   DATETIME     NOT NULL COMMENT 'Minute (UTC)',
    node_id      VARCHAR(32)  NOT NULL,
    state        VARCHAR(8)   NOT NULL,
    rtt_ms       INT UNSIGNED NULL,
    PRIMARY KEY (sampled_at, node_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
