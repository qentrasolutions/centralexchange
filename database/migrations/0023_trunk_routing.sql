-- Rufziel je Trunk (F-TEL-03, F-ACD-03), wie „Weiterleiten an“ in 3CX
--
-- Stammrufnummer des Anschlusses, Ziel während und außerhalb der Bürozeiten,
-- optional ein eigener Zeitplan und eine Feiertagsansage. Das Trunk-Ziel greift
-- nur für Anrufe, die keine eingehende Regel trifft (Stammnummer, unbekannte
-- Durchwahl, Anruf ohne Zielnummer). Ohne Ziel werden sie wie bisher abgewiesen.
ALTER TABLE trunks
    ADD COLUMN main_number VARCHAR(32) NULL COMMENT 'Stammrufnummer, E.164' AFTER caller_id_number,
    ADD COLUMN inbound_type VARCHAR(16) NOT NULL DEFAULT 'hangup' AFTER main_number,
    ADD COLUMN inbound_id INT UNSIGNED NULL AFTER inbound_type,
    ADD COLUMN inbound_number VARCHAR(32) NULL AFTER inbound_id,
    ADD COLUMN inbound_schedule_id INT UNSIGNED NULL AFTER inbound_number,
    ADD COLUMN inbound_closed_type VARCHAR(16) NOT NULL DEFAULT 'hangup' AFTER inbound_schedule_id,
    ADD COLUMN inbound_closed_id INT UNSIGNED NULL AFTER inbound_closed_type,
    ADD COLUMN inbound_closed_number VARCHAR(32) NULL AFTER inbound_closed_id,
    ADD COLUMN holiday_prompt_id INT UNSIGNED NULL AFTER inbound_closed_number,
    ADD CONSTRAINT fk_trunks_schedule FOREIGN KEY (inbound_schedule_id) REFERENCES schedules (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_trunks_holiday_prompt FOREIGN KEY (holiday_prompt_id) REFERENCES prompts (id) ON DELETE SET NULL;
