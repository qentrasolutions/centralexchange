-- Umbenennung CENX -> TX9: gespeicherte Werte bestehender Anlagen anpassen
--
-- Asterisk-Namen (Kontexte, Trunks, Warteschlangen) beginnen jetzt mit tx9-
-- statt cenx-. Die Gesprächsdatensätze behalten sonst die alten Namen, und
-- Berichte (Richtung, Warteschlangen) würden ältere Gespräche nicht mehr
-- zuordnen. Nur Datensätze mit altem Namen werden angefasst.
UPDATE cdr SET channel = REPLACE(channel, 'PJSIP/cenx-', 'PJSIP/tx9-') WHERE channel LIKE 'PJSIP/cenx-%';
UPDATE cdr SET dstchannel = REPLACE(dstchannel, 'PJSIP/cenx-', 'PJSIP/tx9-') WHERE dstchannel LIKE 'PJSIP/cenx-%';
UPDATE cdr SET channel = REPLACE(channel, '@cenx-', '@tx9-') WHERE channel LIKE 'Local/%@cenx-%';
UPDATE cdr SET dstchannel = REPLACE(dstchannel, '@cenx-', '@tx9-') WHERE dstchannel LIKE 'Local/%@cenx-%';
UPDATE cdr SET dcontext = CONCAT('tx9-', SUBSTRING(dcontext, 6)) WHERE dcontext LIKE 'cenx-%';
UPDATE cdr SET lastdata = REPLACE(REPLACE(lastdata, 'PJSIP/cenx-', 'PJSIP/tx9-'), '@cenx-', '@tx9-')
    WHERE lastdata LIKE '%cenx-%';

-- Kennungen im Ereignisprotokoll (CENX-5001 -> TX9-5001), damit Filter und
-- Suche ältere Einträge weiter finden
UPDATE event_log SET event_code = CONCAT('TX9-', SUBSTRING(event_code, 6)) WHERE event_code LIKE 'CENX-%';

-- Absendername der E-Mails, falls er noch auf dem alten Standard steht
UPDATE settings SET value = 'TX9' WHERE name = 'mail_from_name' AND value = 'CENX';

-- Videokonferenzen: Jitsi (Prosody) kennt auf bestehenden Anlagen die
-- App-ID "cenx". Wurde sie nie geändert (leer = Standard) und ist Jitsi
-- eingerichtet, bleibt sie fest eingetragen, damit Tokens gültig bleiben.
UPDATE settings SET value = 'cenx'
    WHERE name = 'jitsi_app_id' AND value = ''
    AND EXISTS (SELECT 1 FROM (SELECT value FROM settings WHERE name = 'jitsi_domain') AS d WHERE d.value <> '');
