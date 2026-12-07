-- Dashboard: Kacheln je Konto ein- und ausblenden, anordnen und in der Breite
-- einstellen. JSON-Liste [{"id": "system", "visible": true, "size": "third"}, …];
-- NULL bedeutet Standard-Anordnung (siehe Tx9\Dashboard\DashboardLayout).
ALTER TABLE users
    ADD COLUMN dashboard_layout TEXT NULL
        COMMENT 'Anordnung der Dashboard-Kacheln (JSON), NULL = Standard';
