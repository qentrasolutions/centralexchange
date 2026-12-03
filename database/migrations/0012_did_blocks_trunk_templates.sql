-- Durchwahlblöcke und Anbieter-Vorlagen für SIP-Trunks.
--
-- Eine eingehende Regel kann statt einer einzelnen Rufnummer einen ganzen
-- Nummernblock abdecken: number ist dann die Stammnummer (Kopfnummer), die
-- angehängte Durchwahl wählt die Nebenstelle mit derselben Nummer.

ALTER TABLE dids
    ADD COLUMN block_digits TINYINT UNSIGNED NOT NULL DEFAULT 0
        COMMENT '0 = einzelne Rufnummer, 1-7 = Stellen der Durchwahl, 99 = beliebig lang' AFTER number,
    ADD COLUMN block_prefix VARCHAR(8) NOT NULL DEFAULT ''
        COMMENT 'wird der Durchwahl vorangestellt, z. B. 1: Durchwahl 20 -> Nebenstelle 120' AFTER block_digits,
    ADD COLUMN block_unknown ENUM('destination', 'reject') NOT NULL DEFAULT 'destination'
        COMMENT 'Durchwahl ohne passende Nebenstelle' AFTER block_prefix,
    ADD COLUMN block_caller_id TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'Nebenstellen ohne eigene Anrufer-ID rufen mit Stammnummer + Durchwahl hinaus' AFTER block_unknown;

-- Rufnummernformat zum Anbieter und SRTP je Trunk
ALTER TABLE trunks
    ADD COLUMN dial_format ENUM('national', 'e164', 'international') NOT NULL DEFAULT 'national'
        COMMENT 'national: 0664…, e164: +43664…, international: 0043664…' AFTER codecs,
    ADD COLUMN srtp TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Medien verschlüsselt (SDES-SRTP)' AFTER dial_format;
