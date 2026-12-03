-- Smartphones per QR-Code verbinden (Softphone-Apps wie Linphone, später die CENX-App).
--
-- Der Webclient legt je Smartphone einen Eintrag mit eigenem SIP-Passwort an und
-- zeigt einen QR-Code mit einer Einmal-Adresse. Die App ruft sie einmal ab und
-- bekommt ihre Zugangsdaten; danach ist die Adresse verbraucht. Jedes Smartphone
-- hat einen eigenen SIP-Endpunkt und lässt sich einzeln sperren, ohne dass sich
-- am Tischtelefon oder im Browser etwas ändert.

CREATE TABLE mobile_devices (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id           INT UNSIGNED NOT NULL,
    extension_id      INT UNSIGNED NOT NULL,
    label             VARCHAR(64)  NOT NULL DEFAULT '',
    sip_secret        VARCHAR(64)  NOT NULL,
    token_hash        CHAR(64)     NULL COMMENT 'SHA-256 der Einmal-Adresse, NULL sobald abgerufen',
    token_expires_at  DATETIME     NULL,
    enrolled_at       DATETIME     NULL COMMENT 'Abruf der Zugangsdaten durch die App',
    enrolled_ip       VARCHAR(45)  NOT NULL DEFAULT '',
    user_agent        VARCHAR(255) NOT NULL DEFAULT '',
    revoked_at        DATETIME     NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_devices_token (token_hash),
    KEY idx_mobile_devices_extension (extension_id),
    KEY idx_mobile_devices_user (user_id),
    CONSTRAINT fk_mobile_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_mobile_devices_extension FOREIGN KEY (extension_id) REFERENCES extensions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
