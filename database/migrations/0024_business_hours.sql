-- Geschäftszeiten wie bei 3CX (F-ACD-03): je Wochentag Öffnungszeiten und
-- Pausen, dazu eine Liste von Feiertagen und Schließtagen mit Bezeichnung,
-- Datum (auch Zeitraum), optionaler Uhrzeit, jährlicher Wiederholung und
-- eigener Ansage. Die bisherigen Sonderzeiten (closed_dates, ein Datum pro
-- Zeile) werden als ganztägige Einträge übernommen; die Spalte bleibt als
-- Sicherung stehen, wird aber nicht mehr gelesen.
ALTER TABLE schedules
    ADD COLUMN breaks TEXT NULL COMMENT 'Pausen, JSON: Wochentag 1-7 => [["12:00","13:00"], …]' AFTER hours;

UPDATE schedules SET breaks = '{}' WHERE breaks IS NULL;

CREATE TABLE schedule_holidays (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    schedule_id     INT UNSIGNED NOT NULL,
    name            VARCHAR(64)  NOT NULL,
    date_from       DATE         NOT NULL,
    date_to         DATE         NOT NULL,
    time_from       CHAR(5)      NULL COMMENT 'HH:MM am ersten Tag, NULL = ab 00:00',
    time_to         CHAR(5)      NULL COMMENT 'HH:MM am letzten Tag, NULL = bis 24:00',
    yearly          TINYINT(1)   NOT NULL DEFAULT 0,
    prompt_id       INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_schedule_holidays_schedule (schedule_id, date_from),
    CONSTRAINT fk_schedule_holidays_schedule FOREIGN KEY (schedule_id) REFERENCES schedules (id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_holidays_prompt FOREIGN KEY (prompt_id) REFERENCES prompts (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sonderzeiten übernehmen: "24.12." (jedes Jahr), "31.12.2026" und
-- "2026-12-31"; Trennzeichen wie bisher Zeilenumbruch, Komma, Semikolon.
INSERT INTO schedule_holidays (schedule_id, name, date_from, date_to, yearly)
WITH RECURSIVE parts (schedule_id, rest, entry, n) AS (
    SELECT id,
           CAST(CONCAT(REPLACE(REPLACE(REPLACE(closed_dates, '\r', '\n'), ',', '\n'), ';', '\n'), '\n') AS CHAR(8000)),
           CAST('' AS CHAR(255)),
           0
    FROM schedules
    WHERE TRIM(closed_dates) <> ''
    UNION ALL
    SELECT schedule_id,
           SUBSTRING(rest, LOCATE('\n', rest) + 1),
           LEFT(TRIM(SUBSTRING(rest, 1, LOCATE('\n', rest) - 1)), 255),
           n + 1
    FROM parts
    WHERE rest <> '' AND n < 500
),
dates AS (
    SELECT DISTINCT schedule_id,
           CASE
               WHEN entry REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN STR_TO_DATE(entry, '%Y-%m-%d')
               WHEN entry REGEXP '^[0-9]{1,2}\\.[0-9]{1,2}\\.[0-9]{4}$' THEN STR_TO_DATE(entry, '%d.%m.%Y')
               WHEN entry REGEXP '^[0-9]{1,2}\\.[0-9]{1,2}\\.$' THEN STR_TO_DATE(CONCAT(entry, '2024'), '%d.%m.%Y')
           END AS day,
           entry REGEXP '^[0-9]{1,2}\\.[0-9]{1,2}\\.$' AS yearly
    FROM parts
    WHERE entry <> ''
)
SELECT schedule_id, 'Schließtag', day, day, yearly
FROM dates
WHERE day IS NOT NULL
ORDER BY schedule_id, day;
