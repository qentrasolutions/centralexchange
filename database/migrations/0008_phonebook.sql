-- Telefonbuch (F-USR-02): Firmentelefonbuch und persönliche Telefonbücher
-- liegen beide in contacts (owner_user_id NULL = Firma). Das Firmentelefonbuch
-- pflegen Admin-Rollen; einzelnen Konten kann ein Systemadministrator das
-- Recht geben, es im Webclient (und später in der App) mitzupflegen.
ALTER TABLE users
    ADD COLUMN can_edit_phonebook TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'darf Einträge im Firmentelefonbuch anlegen, ändern und löschen'
        AFTER is_active;
