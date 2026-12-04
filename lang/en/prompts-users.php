<?php

/**
 * Englisch: Ansagen-Bibliothek (Aufnahme im Browser und per Telefon) und Benutzerkonten mit Profil.
 */

return [
    // Ansagen
    'Ansagen für Sprachmenüs, Begrüßungen, Tag/Nacht, Klingelgruppen, Warteschlangen und den Hinweis auf '
        . 'Aufzeichnungen, außerdem eigene Wartemusik. Hochladen, im Browser aufnehmen oder per Telefon '
        . 'aufnehmen (siehe unten).'
        => 'Announcements for voice menus, greetings, day/night, ring groups, queues and the recording notice, '
        . 'plus custom music on hold. Upload, record in the browser or record by phone (see below).',
    'z. B. Begrüßung Zentrale, Text der Ansage' => 'e.g. main greeting, text of the announcement',
    'Herkunft' => 'Source',
    'Browser-Aufnahme' => 'Browser recording',
    'Telefonaufnahme' => 'Phone recording',
    'Keine neuen Aufnahmen.' => 'No new recordings.',
    'Übernommen: {list}' => 'Imported: {list}',
    'Die Aufnahme ist leer.' => 'The recording is empty.',
    'Ansage Nr. {id} gibt es nicht.' => 'Announcement no. {id} does not exist.',
    'Telefonaufnahme {extension} {date}' => 'Phone recording {extension} {date}',
    'Aufgenommen an Nebenstelle {extension}' => 'Recorded at extension {extension}',
    'Ansage, dann auflegen' => 'Announcement, then hang up',
    'Oder direkt im Browser aufnehmen' => 'Or record directly in the browser',
    'Aufnahme starten' => 'Start recording',
    'Aufnahme beenden' => 'Stop recording',
    'Braucht ein Mikrofon und HTTPS. Die Aufnahme ersetzt eine ausgewählte Datei; gespeichert wird sie mit „Speichern“.'
        => 'Needs a microphone and HTTPS. The recording replaces a selected file; it is stored when you click “Save”.',
    'Aktuelle Ansage:' => 'Current announcement:',
    'Neue Telefonaufnahmen' => 'New phone recordings',
    '{count} Aufnahme(n) vom Telefon warten auf die Übernahme. Das passiert jede Minute automatisch.'
        => '{count} phone recording(s) waiting to be imported. This happens automatically every minute.',
    'Jetzt übernehmen' => 'Import now',
    'So kommen Ansagen in die Anlage' => 'How to add announcements',
    'Datei hochladen:' => 'Upload a file:',
    '„Neu anlegen“, Namen vergeben und eine WAV-, MP3-, OGG- oder FLAC-Datei auswählen. CENX wandelt sie automatisch '
        . 'in das Telefonformat um.'
        => '“Create new”, enter a name and choose a WAV, MP3, OGG or FLAC file. CENX converts it to the telephone '
        . 'format automatically.',
    'Im Browser aufnehmen:' => 'Record in the browser:',
    '„Neu anlegen“, dann „Aufnahme starten“, sprechen, „Aufnahme beenden“, anhören und speichern.'
        => '“Create new”, then “Start recording”, speak, “Stop recording”, listen and save.',
    'Per Telefon aufnehmen:' => 'Record by phone:',
    '{code} wählen, nach dem Piepton sprechen und mit # beenden. Die Aufnahme wird vorgespielt: 1 oder Auflegen '
        . 'speichert, 2 nimmt neu auf. {code} gefolgt von der Nr. einer Ansage (z. B. {example}) ersetzt diese Ansage.'
        => 'Dial {code}, speak after the beep and finish with #. The recording is played back: 1 or hanging up saves '
        . 'it, 2 records again. {code} followed by the no. of an announcement (e.g. {example}) replaces that '
        . 'announcement.',
    'Noch darf keine Nebenstelle Ansagen aufnehmen. Freischalten unter Nebenstellen > bearbeiten > „Ansagen per '
        . 'Telefon aufnehmen“.'
        => 'No extension may record announcements yet. Enable it under Extensions > edit > “Record announcements by '
        . 'phone”.',
    'Freigeschaltet für:' => 'Enabled for:',
    'Verwenden lassen sich Ansagen in Sprachmenüs, bei eingehenden Regeln (Begrüßung und Ansage außerhalb der '
        . 'Bürozeiten), in Klingelgruppen, in Warteschlangen (Begrüßung und wiederkehrende Ansage) und als Ziel '
        . '„Ansage, dann auflegen“.'
        => 'Announcements can be used in voice menus, inbound rules (greeting and after-hours announcement), ring '
        . 'groups, queues (greeting and periodic announcement) and as the destination “Announcement, then hang up”.',
    'Die Aufnahme ist zu kurz.' => 'The recording is too short.',
    'Aufgenommen: {seconds} s. Zum Übernehmen „Speichern“ wählen.' => 'Recorded: {seconds} s. Click “Save” to keep it.',
    'Mikrofon wird geöffnet …' => 'Opening microphone …',
    'Aufnahme läuft: {seconds} s' => 'Recording: {seconds} s',
    'Kein Zugriff auf das Mikrofon. Bitte im Browser erlauben (nur über HTTPS möglich).'
        => 'No access to the microphone. Please allow it in the browser (only possible over HTTPS).',

    // Verwendung von Ansagen
    'Ansage vor dem Klingeln' => 'Announcement before ringing',
    'Anrufer hören die Ansage, danach klingelt die Gruppe.' => 'Callers hear the announcement, then the group rings.',
    'Ansagen per Telefon aufnehmen' => 'Record announcements by phone',
    'Erlaubt die Kennziffer {code} (neue Ansage) bzw. {code} + Nr. (Ansage ersetzen).'
        => 'Allows the feature code {code} (new announcement) or {code} + no. (replace announcement).',
    'Begrüßung' => 'Greeting',
    'Wird abgespielt, bevor der Anruf zum Ziel geht.' => 'Played before the call goes to the destination.',
    'Ansage außerhalb der Bürozeiten' => 'After-hours announcement',
    'Gilt auch im Nachtmodus (Tag/Nacht-Umschaltung).' => 'Also applies in night mode (day/night switch).',
    'Begrüßung beim Eintritt' => 'Greeting on entry',
    'Wiederkehrende Ansage' => 'Periodic announcement',
    'z. B. „Alle Mitarbeiter sind im Gespräch, bitte bleiben Sie dran.“'
        => 'e.g. “All agents are busy, please hold the line.”',
    'Wiederkehrende Ansage alle … Sekunden' => 'Periodic announcement every … seconds',

    // Benutzer
    'Benutzerkonten' => 'User accounts',
    'Konten für das Admin-Webinterface und den Benutzer-Webclient, mit Rolle, Nebenstelle, Profilbild und '
        . 'Firmendaten. Die Rolle bestimmt, wer das Admin-Webinterface öffnen darf.'
        => 'Accounts for the admin web interface and the user web client, with role, extension, profile picture and '
        . 'company data. The role decides who may open the admin web interface.',
    'Profil' => 'Profile',
    'Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich, @' => 'Letters, digits, dot, hyphen, underscore, @',
    'Anzeigename' => 'Display name',
    'Mindestens {min} Zeichen.' => 'At least {min} characters.',
    'Mit dieser Nebenstelle telefoniert das Konto im Webclient.' => 'The account makes calls with this extension in the web client.',
    'Profilbild' => 'Profile picture',
    'Position' => 'Position',
    'z. B. Teamleitung Vertrieb' => 'e.g. Sales team lead',
    'Standort' => 'Location',
    'z. B. Wien, 2. Stock' => 'e.g. Vienna, 2nd floor',
    'Mobiltelefon' => 'Mobile phone',
    'Der Benutzername enthält unzulässige Zeichen.' => 'The username contains invalid characters.',
    'Das Passwort muss mindestens {min} Zeichen haben.' => 'The password must have at least {min} characters.',
    'Die gewählte Nebenstelle gibt es nicht mehr.' => 'The selected extension no longer exists.',
    'Das eigene Konto kann nicht deaktiviert oder herabgestuft werden.' => 'You cannot deactivate or demote your own account.',
    'Das eigene Konto kann nicht gelöscht werden.' => 'You cannot delete your own account.',
    'Der letzte aktive Systemadministrator muss bleiben.' => 'The last active system administrator must remain.',
    'Das Bild ist zu groß (höchstens 5 MB).' => 'The image is too large (5 MB at most).',
    'Bitte ein Bild im Format JPEG, PNG, GIF oder WebP hochladen.' => 'Please upload a JPEG, PNG, GIF or WebP image.',
    'Das Bild hat zu viele Pixel.' => 'The image has too many pixels.',
    'Das Bild ist zu groß (höchstens 512 KB, zum Verkleinern fehlt PHP-GD auf dem Server).'
        => 'The image is too large (512 KB at most; PHP GD for resizing is missing on the server).',
    'Das Bild konnte nicht gelesen werden.' => 'The image could not be read.',
    'JPEG, PNG, GIF oder WebP, höchstens 5 MB. Wird quadratisch auf 256 × 256 Pixel zugeschnitten.'
        => 'JPEG, PNG, GIF or WebP, 5 MB at most. Cropped to a 256 × 256 pixel square.',
    'Bild entfernen' => 'Remove picture',
    'Firmentelefonbuch bearbeiten' => 'Edit company phone book',
    'Darf im Webclient Einträge im Firmentelefonbuch anlegen, ändern und löschen. Admin-Rollen dürfen das immer.'
        => 'May add, change and delete company phone book entries in the web client. Admin roles always may.',
    'Standard-Wartemusik' => 'Default hold music',
    'Mitgelieferte Musik von Asterisk' => 'Built-in Asterisk music',
    'Läuft, wenn ein Gespräch mit der Halten-Taste am Telefon gehalten wird, und überall, wo bei Wartemusik „Standard“ ausgewählt ist (Warteschlangen, Parkplätze).'
        => 'Plays when a call is put on hold with the phone\'s hold key and wherever "Default" is selected as hold music (queues, parking lots).',
    'Noch keine eigene Wartemusik vorhanden. „Neu anlegen“ und bei Verwendung „Wartemusik“ wählen.'
        => 'No custom hold music yet. Choose "Create new" and set usage to "Hold music".',
];
