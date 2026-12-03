-- Erscheinungsbild je Konto: „classic“ ist das bisherige Design, „modern“ das
-- neue (klare Flächen, starke Typografie). Gilt für Admin-Webinterface und
-- Webclient; die Anmeldeseiten folgen dem Cookie cenx_design.
ALTER TABLE users
    ADD COLUMN ui_design ENUM('classic', 'modern') NOT NULL DEFAULT 'classic'
        COMMENT 'Erscheinungsbild: classic (bisher) oder modern';
