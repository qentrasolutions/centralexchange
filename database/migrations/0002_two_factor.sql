-- Zwei-Faktor-Anmeldung per TOTP (NF-SEC-04, F-WC-01)

ALTER TABLE users
    ADD COLUMN totp_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_secret,
    ADD COLUMN totp_last_timestep BIGINT UNSIGNED NULL COMMENT 'Schutz vor Wiederverwendung eines Codes' AFTER totp_enabled;

-- Einmal-Codes für den Fall, dass das Handy verloren geht. Gespeichert wird nur ein HMAC.
CREATE TABLE user_recovery_codes (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    code_hash   CHAR(64)     NOT NULL,
    used_at     DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_recovery_user (user_id),
    CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- disabled = aus, optional = jeder entscheidet selbst, required_admins = Pflicht für Admin-Rollen
INSERT INTO settings (name, value) VALUES ('two_factor_mode', 'required_admins');
