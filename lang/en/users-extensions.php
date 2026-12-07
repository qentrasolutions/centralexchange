<?php

// Englisch: Benutzer und Nebenstellen in einer Ansicht (Reiter, Web-Zugang, Telefone, Durchwahlen, QR-Code).
return [
    'Benutzer und Nebenstellen' => 'Users and extensions',
    'Anmeldekonten' => 'Login accounts',
    'Jeder Benutzer ist eine Nebenstelle mit interner Nummer, eigenen SIP-Zugangsdaten und bis zu drei '
        . 'Geräten gleichzeitig, auf Wunsch mit Konto für Webclient und App. Neue Nebenstellen dürfen '
        . 'höchstens ins Mobilnetz wählen.'
        => 'Every user is an extension with an internal number, its own SIP credentials and up to three '
        . 'devices at once, optionally with an account for the web client and app. New extensions may dial '
        . 'mobile numbers at most.',
    'Alle Konten für das Admin-Webinterface und den Benutzer-Webclient, auch solche ohne Nebenstelle (z. B. '
        . 'reine Administratoren). Konten mit Nebenstelle lassen sich auch unter Benutzer bearbeiten. Die '
        . 'Rolle bestimmt, wer das Admin-Webinterface öffnen darf.'
        => 'All accounts for the admin web interface and the user web client, including those without an '
        . 'extension (e.g. administrators only). Accounts with an extension can also be edited under Users. '
        . 'The role decides who may open the admin web interface.',
    'Benutzerinformationen' => 'User information',
    'Web-Zugang' => 'Web access',
    'Durchwahlen' => 'Direct numbers',
    'Telefone und Smartphones' => 'Phones and smartphones',
    'Berechtigungen' => 'Permissions',
    'Weiterleitung' => 'Forwarding',
    'Optionen' => 'Options',
    'Rechte' => 'Rights',
    'Konten ändern nur Systemadministratoren.' => 'Only system administrators can change accounts.',
    '– kein Web-Zugang –' => '– no web access –',
    '– neues Konto anlegen –' => '– create new account –',
    'Für Sprachnachrichten, verpasste Anrufe und die Anmeldung am Webclient'
        => 'For voice messages, missed calls and signing in to the web client',
    'Konto für Webclient und App' => 'Account for web client and app',
    'Mit diesem Konto meldet sich die Person am Webclient an und verbindet Smartphones.'
        => 'With this account the person signs in to the web client and connects smartphones.',
    'Leer = Nummer der Nebenstelle. Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich, @'
        => 'Empty = extension number. Letters, digits, dot, hyphen, underscore, @',
    'Anmeldung erlaubt' => 'Sign-in allowed',
    'An die E-Mail-Adresse unter Allgemein (Einstellungen > E-Mail)'
        => 'To the email address under General (Settings > Email)',
    'Die Rolle bestimmt, wer das Admin-Webinterface öffnen darf.'
        => 'The role decides who may open the admin web interface.',
    '{name} (gesperrt)' => '{name} (locked)',
    '{count} Tischtelefon(e)' => '{count} desk phone(s)',
    '{count} Smartphone(s)' => '{count} smartphone(s)',
    'Das gewählte Konto gibt es nicht mehr.' => 'The selected account no longer exists.',
    'Den Benutzernamen „{name}“ gibt es schon.' => 'The username “{name}” already exists.',
    'Für den Web-Zugang ist eine E-Mail-Adresse nötig.' => 'Web access needs an email address.',
    'Die E-Mail-Adresse {email} gehört schon zu einem anderen Konto.'
        => 'The email address {email} already belongs to another account.',
    'Ungültige Eingabe: {value}' => 'Invalid input: {value}',
    'Als Benutzer öffnen' => 'Open as user',
    'Dieses Konto gehört zu einer Nebenstelle. Unter Benutzer lassen sich Konto und Nebenstelle gemeinsam '
        . 'bearbeiten.'
        => 'This account belongs to an extension. Under Users, account and extension can be edited together.',
    'Webclient und Desktop-App' => 'Web client and desktop app',
    'Im Webclient sieht die Person die Anwesenheit der Kollegen, telefoniert im Browser, hört die Mailbox ab und '
        . 'stellt Umleitungen ein. Anmeldung mit Benutzername oder E-Mail-Adresse und Passwort.'
        => 'In the web client the person sees colleagues’ presence, makes calls in the browser, listens to '
        . 'voicemail and sets up forwarding. Sign in with username or email address and password.',
    'Adresse kopieren' => 'Copy address',
    'Kopiert' => 'Copied',
    'Nach dem Speichern lassen sich hier Telefone zuordnen.' => 'After saving, phones can be assigned here.',
    'Diesem Benutzer ist noch kein Tischtelefon zugeordnet.' => 'No desk phone is assigned to this user yet.',
    'Konfiguration zuletzt abgerufen' => 'Configuration last fetched',
    'von Hand eingerichtet' => 'set up by hand',
    'Tischtelefon hinzufügen' => 'Add desk phone',
    'SIP-Zugangsdaten' => 'SIP credentials',
    'Noch kein Smartphone verbunden. Den QR-Code dafür gibt es unter Allgemein oder im Webclient unter '
        . 'Einstellungen.'
        => 'No smartphone connected yet. The QR code for it is under General or in the web client under Settings.',
    'wartet auf Scan' => 'waiting for scan',
    'QR-Code abgelaufen' => 'QR code expired',
    'Sperren und Löschen unter Telefone > Smartphones.' => 'Lock and delete under Phones > Smartphones.',
    'Zu den Telefonen' => 'Go to phones',
    'Den QR-Code mit Linphone (oder der TX9-App) scannen. Das Smartphone bekommt einen eigenen Zugang, klingelt '
        . 'mit und hat das Telefonbuch. Der Code gilt {minutes} Minuten und nur einmal.'
        => 'Scan the QR code with Linphone (or the TX9 app). The smartphone gets its own credentials, rings along '
        . 'and has the phone book. The code is valid for {minutes} minutes and only once.',
    'z. B. iPhone Anna' => 'e.g. Anna’s iPhone',
    'QR-Code erzeugen' => 'Create QR code',
    'Verfügbar, sobald der Benutzer gespeichert und aktiv ist und einen Web-Zugang hat.'
        => 'Available once the user is saved, active and has web access.',
    'Den Benutzer gibt es nicht mehr.' => 'This user no longer exists.',
    'Der QR-Code konnte nicht erzeugt werden.' => 'The QR code could not be created.',
    'Gültig für {minutes} Minuten, nur einmal. Danach erscheint das Smartphone unter Telefone.'
        => 'Valid for {minutes} minutes, only once. Afterwards the smartphone appears under Phones.',
    'Diese Rufnummern klingeln direkt bei diesem Benutzer. Angelegt werden sie unter Eingehende Regeln, als '
        . 'einzelne Rufnummer mit diesem Benutzer als Ziel oder als Durchwahlblock (Stammnummer + Nummer der '
        . 'Nebenstelle).'
        => 'These numbers ring directly at this user. They are set up under Inbound rules, as a single number with '
        . 'this user as destination or as a number block (base number + extension number).',
    'Nach dem Speichern sichtbar.' => 'Visible after saving.',
    'Noch keine Durchwahl.' => 'No direct number yet.',
    'Eingehende Regel anlegen' => 'Create inbound rule',
];
