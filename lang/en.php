<?php

/**
 * Englische Übersetzung (F-ADM-08). Schlüssel ist der deutsche Text aus t('…'),
 * Wert die Übersetzung. Platzhalter {name} müssen erhalten bleiben.
 * Vorlage für weitere Sprachen: Datei als lang/<code>.php kopieren und übersetzen.
 */

return [
    '@name' => 'English',

    // Allgemein
    'Interner Fehler. Details stehen im Server-Log.' => 'Internal error. Details are in the server log.',
    'Sprache' => 'Language',
    'Wechseln' => 'Switch',
    'Weiter' => 'Continue',
    'Fehler' => 'Error',
    'in Ordnung' => 'OK',
    'Name' => 'Name',
    'E-Mail' => 'Email',
    'Passwort' => 'Password',
    'Benutzername' => 'Username',
    'Code' => 'Code',
    'Port' => 'Port',
    'Transport' => 'Transport',
    'Bezeichnung' => 'Name',

    // Layout und Navigation
    'Menü ein- oder ausblenden' => 'Show or hide menu',
    'Verfügbare Updates' => 'Available updates',
    'Hilfe' => 'Help',
    'Mein Konto' => 'My account',
    'Abmelden' => 'Sign out',
    'Hauptnavigation' => 'Main navigation',
    'Schnellsuche' => 'Quick search',
    'Seiten und Einträge suchen, z. B. Nebenstellen oder Benutzer'
        => 'Search pages and entries, e.g. extensions or users',
    'Suchergebnisse' => 'Search results',
    'Keine Treffer.' => 'No results.',
    'Die Suche ist gerade nicht möglich.' => 'Search is not available right now.',
    'Bereich' => 'Section',
    'Dieser Bereich ist in der Navigation vorgesehen und wird in einem der nächsten Entwicklungsschritte umgesetzt.'
        => 'This section is planned in the navigation and will be implemented in one of the next development steps.',
    'Dashboard' => 'Dashboard',
    'Telefone' => 'Phones',
    'Nebenstellen' => 'Extensions',
    'Gruppen' => 'Groups',
    'Kontakte' => 'Contacts',
    'SIP-Trunks' => 'SIP trunks',
    'Eingehende Regeln' => 'Inbound rules',
    'Ausgehende Regeln' => 'Outbound rules',
    'Sprachmenü (IVR)' => 'Voice menu (IVR)',
    'Klingelgruppen' => 'Ring groups',
    'Warteschlangen' => 'Queues',
    'Standortverbindungen' => 'Site links',
    'Aufzeichnungen' => 'Recordings',
    'Backup und Wiederherstellung' => 'Backup and restore',
    'Anrufliste' => 'Call log',
    'Berichte' => 'Reports',
    'Einstellungen' => 'Settings',

    // Anmeldung
    'Anmelden' => 'Sign in',
    'Admin-Webinterface' => 'Admin web interface',
    'Benutzername oder E-Mail' => 'Username or email',
    'Bestätigung' => 'Verification',
    'Bestätigen' => 'Verify',
    'Bitte den 6-stelligen Code aus der Authenticator-App eingeben.'
        => 'Please enter the 6-digit code from your authenticator app.',
    'Kein Zugriff auf das Handy? Einen der Wiederherstellungscodes eingeben (Format abcd-efgh).'
        => 'No access to your phone? Enter one of your recovery codes (format abcd-efgh).',
    'Zurück zur Anmeldung' => 'Back to sign in',
    'Die Sitzung ist abgelaufen. Bitte erneut anmelden.' => 'The session has expired. Please sign in again.',
    'Benutzername oder Passwort ist falsch.' => 'Username or password is incorrect.',
    'Der Code ist falsch oder wurde schon verwendet.' => 'The code is incorrect or has already been used.',
    'Die Anmeldung ist abgelaufen. Bitte erneut mit Passwort anmelden.'
        => 'The sign-in has expired. Please sign in again with your password.',
    'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.'
        => 'Too many failed attempts. Please try again in 15 minutes.',
    'Dieses Konto hat keinen Zugang zum Admin-Webinterface.'
        => 'This account has no access to the admin web interface.',

    // Rollen und Zwei-Faktor-Einstellung
    'Systemadministrator' => 'System administrator',
    'Telefonie-Administrator' => 'Telephony administrator',
    'Supervisor / Teamleitung' => 'Supervisor / team lead',
    'Empfang / Vermittlung' => 'Reception / operator',
    'Benutzer' => 'User',
    'Aus (nur Passwort)' => 'Off (password only)',
    'Freiwillig (jedes Konto entscheidet selbst)' => 'Optional (each account decides)',
    'Pflicht für Admin-Rollen, freiwillig für alle anderen' => 'Required for admin roles, optional for everyone else',

    // Installer: Rahmen und Token
    'Einrichtung' => 'Setup',
    'Schritte' => 'Steps',
    'Systemprüfung' => 'System check',
    'Admin-Konto' => 'Admin account',
    'Telefonanlage' => 'Phone system',
    'SIP-Trunk' => 'SIP trunk',
    'Abschluss' => 'Finish',
    'Willkommen bei TX9' => 'Welcome to TX9',
    'Sprache der Einrichtung und Standardsprache der Anlage' => 'Language of the setup and default language of the system',
    'Dieser Assistent richtet die Telefonanlage ein. Zur Sicherheit braucht er das Einrichtungs-Token, das {script} am Ende ausgegeben hat. Wer den Link mit Token geöffnet hat, ist schon fertig und muss nur bestätigen.'
        => 'This wizard sets up the phone system. For security it needs the setup token that {script} printed at the end. If you opened the link that contains the token, you are all set and only need to confirm.',
    'Einrichtungs-Token' => 'Setup token',
    'Einrichtung starten' => 'Start setup',
    'Das Token stimmt nicht. Es steht am Ende der Ausgabe von install.sh.'
        => 'The token is incorrect. It is shown at the end of the output of install.sh.',

    // Installer: Systemprüfung
    'PHP 8.2 oder neuer' => 'PHP 8.2 or newer',
    'Version {version}' => 'Version {version}',
    'PHP-Erweiterung {name}' => 'PHP extension {name}',
    'Anwendungsschlüssel (app_key)' => 'Application key (app_key)',
    'wird von install.sh erzeugt' => 'generated by install.sh',
    'keine Verbindung' => 'no connection',
    'Datenbank erreichbar' => 'Database reachable',
    'Asterisk erreichbar (AMI)' => 'Asterisk reachable (AMI)',
    'Asterisk läuft nicht oder AMI-Zugang falsch' => 'Asterisk is not running or the AMI credentials are wrong',
    'Asterisk-Konfigurationsverzeichnis beschreibbar' => 'Asterisk configuration directory writable',
    'Im nächsten Schritt wird das Datenbankschema eingespielt.' => 'The next step installs the database schema.',
    'Datenbank einrichten und weiter' => 'Set up database and continue',
    'Erneut prüfen' => 'Check again',
    'Nicht alle Prüfungen sind bestanden. Bitte die markierten Punkte beheben und neu laden.'
        => 'Not all checks passed. Please fix the marked items and reload.',

    // Installer: Admin-Konto
    'Mit diesem Konto meldest du dich danach im Webinterface an. Es bekommt die Rolle Systemadministrator.'
        => 'You will use this account to sign in to the web interface. It gets the system administrator role.',
    'Passwort (mindestens 12 Zeichen)' => 'Password (at least 12 characters)',
    'Passwort wiederholen' => 'Repeat password',
    'Zwei-Faktor-Anmeldung' => 'Two-factor sign-in',
    'Lässt sich später unter Einstellungen → Sicherheit ändern.' => 'Can be changed later under Settings → Security.',
    'Benutzername: 3 bis 64 Zeichen, nur Buchstaben, Ziffern, Punkt, Binde- und Unterstrich.'
        => 'Username: 3 to 64 characters, only letters, digits, dot, hyphen and underscore.',
    'Bitte eine gültige E-Mail-Adresse angeben.' => 'Please enter a valid email address.',
    'Das Passwort braucht mindestens 12 Zeichen.' => 'The password needs at least 12 characters.',
    'Die Passwörter stimmen nicht überein.' => 'The passwords do not match.',
    'Bitte eine Einstellung für den zweiten Faktor wählen.' => 'Please choose a setting for the second factor.',

    // Installer: Telefonanlage
    'Hostname der Anlage (optional)' => 'Host name of the system (optional)',
    'Öffentliche IP-Adresse (optional, für Telefone im Homeoffice)'
        => 'Public IP address (optional, for phones working from home)',
    'Länge der Kurzwahl' => 'Extension length',
    '3-stellig (100–999)' => '3 digits (100–999)',
    '4-stellig (1000–9999)' => '4 digits (1000–9999)',
    'Erste Nebenstelle' => 'First extension',
    'Wie viele Nebenstellen jetzt anlegen?' => 'How many extensions to create now?',
    'Höchstens gleichzeitige externe Gespräche' => 'Maximum concurrent external calls',
    'Externe Nummern wählt man mit vorangestellter 0. Neue Nebenstellen dürfen Inland und Mobilnetz anrufen; Ausland und Mehrwertnummern bleiben gesperrt, bis sie je Nebenstelle freigegeben werden. Notrufe gehen immer.'
        => 'External numbers are dialled with a leading 0. New extensions may call national and mobile numbers; international and premium-rate numbers stay blocked until they are enabled per extension. Emergency calls always work.',
    'Ungültiger Hostname.' => 'Invalid host name.',
    'Ungültige öffentliche IP-Adresse.' => 'Invalid public IP address.',
    'Die Kurzwahl hat 3 oder 4 Stellen.' => 'Extensions have 3 or 4 digits.',
    'Bitte zwischen 1 und 50 Nebenstellen anlegen.' => 'Please create between 1 and 50 extensions.',
    'Gleichzeitige Gespräche: 1 bis 500.' => 'Concurrent calls: 1 to 500.',
    'Die erste Nebenstelle muss {length} Stellen haben.' => 'The first extension must have {length} digits.',
    'Der Nummernbereich reicht nicht für so viele Nebenstellen.' => 'The number range is too small for that many extensions.',

    // Installer: SIP-Trunk
    'Die Zugangsdaten stehen in den Unterlagen deines SIP-Providers. Den Schritt kannst du überspringen und den Trunk später anlegen; bis dahin funktionieren nur interne Gespräche.'
        => 'You find the credentials in the documents from your SIP provider. You can skip this step and add the trunk later; until then only internal calls work.',
    'z. B. Provider Hauptanschluss' => 'e.g. Provider main line',
    'Provider (optional)' => 'Provider (optional)',
    'SIP-Server (Registrar)' => 'SIP server (registrar)',
    'Anmeldung beim Provider' => 'Authentication with the provider',
    'Mit Benutzername und Passwort (Registrierung)' => 'With username and password (registration)',
    'Über die IP-Adresse (ohne Registrierung)' => 'By IP address (no registration)',
    'Benutzername / Rufnummernblock-ID' => 'Username / number block ID',
    'Rufnummern des Anschlusses (durch Komma getrennt)' => 'Phone numbers of the line (comma-separated)',
    'Anrufer-ID ausgehend (optional, sonst die erste Rufnummer)'
        => 'Outbound caller ID (optional, otherwise the first number)',
    'Eingehende Anrufe auf diese Rufnummern klingeln zunächst an der ersten Nebenstelle. Dieser Trunk wird auch für Notrufe verwendet.'
        => 'Incoming calls to these numbers ring at the first extension for now. This trunk is also used for emergency calls.',
    'Trunk anlegen und weiter' => 'Create trunk and continue',
    'Überspringen' => 'Skip',

    // Installer: Abschluss
    'Fertig' => 'Done',
    'TX9 ist eingerichtet und Asterisk hat die Konfiguration übernommen. Der Einrichtungsassistent ist ab jetzt gesperrt.'
        => 'TX9 is set up and Asterisk has loaded the configuration. The setup wizard is now locked.',
    'Mit „Einrichtung abschließen“ schreibt der Assistent die Konfiguration für Asterisk und lädt sie.'
        => '“Finish setup” writes the Asterisk configuration and loads it.',
    'Zugangsdaten der Nebenstellen' => 'Extension credentials',
    'Diese Daten jetzt sichern oder ausdrucken. Sie lassen sich später in der Verwaltung neu erzeugen, werden hier aber nur einmal angezeigt.'
        => 'Save or print these credentials now. They can be regenerated later in the administration, but are shown here only once.',
    'Nebenstelle' => 'Extension',
    'SIP-Benutzer' => 'SIP user',
    'SIP-Passwort' => 'SIP password',
    'Voicemail-PIN' => 'Voicemail PIN',
    'SIP-Server für die Telefone: diese Adresse, Port 5060 (UDP oder TCP).'
        => 'SIP server for the phones: this address, port 5060 (UDP or TCP).',
    'Zur Anmeldung' => 'Go to sign in',
    'Einrichtung abschließen' => 'Finish setup',
    'Asterisk konnte nicht übernommen werden: {error}' => 'Asterisk could not load the configuration: {error}',

    // Nebenstellen, Trunks und Asterisk-Werte
    'Nebenstelle {number}' => 'Extension {number}',
    'Nebenstelle {number} gibt es schon.' => 'Extension {number} already exists.',
    'Der Name ist zu lang (höchstens 128 Zeichen).' => 'The name is too long (at most 128 characters).',
    'Ungültige E-Mail-Adresse: {email}' => 'Invalid email address: {email}',
    'SIP-Passwörter brauchen mindestens 16 Zeichen.' => 'SIP passwords need at least 16 characters.',
    'Die Länge der Kurzwahl muss zwischen 2 und 6 Ziffern liegen.' => 'The extension length must be between 2 and 6 digits.',
    'Eine Nebenstelle besteht nur aus Ziffern und beginnt nicht mit 0.'
        => 'An extension consists of digits only and does not start with 0.',
    'Eine Nebenstelle hat genau {length} Ziffern.' => 'An extension has exactly {length} digits.',
    '{number} ist eine Notrufnummer und kann keine Nebenstelle sein.'
        => '{number} is an emergency number and cannot be an extension.',
    'Bitte einen Namen für den Trunk angeben (höchstens 64 Zeichen).'
        => 'Please enter a name for the trunk (at most 64 characters).',
    'Ungültiger Port.' => 'Invalid port.',
    'Ungültiger Bezeichner für Asterisk: {value}' => 'Invalid identifier for Asterisk: {value}',
    'Ungültige Rufnummer: {value}' => 'Invalid phone number: {value}',
    'Ungültiger Host: {value}' => 'Invalid host: {value}',
    'Passwort enthält Zeichen, die Asterisk nicht verarbeiten kann.'
        => 'The password contains characters that Asterisk cannot handle.',
    'Ungültiger Codec: {codec}' => 'Invalid codec: {codec}',

    // Smartphones per QR-Code
    'Ihrem Konto ist keine Nebenstelle zugeordnet.' => 'No extension is assigned to your account.',
    'Dieses Smartphone gibt es nicht (mehr).' => 'This smartphone does not exist (anymore).',
    'Dieser QR-Code ist abgelaufen oder wurde schon benutzt.' => 'This QR code has expired or has already been used.',
    'Smartphone „{label}“ gesperrt.' => 'Smartphone “{label}” blocked.',
    'Smartphone' => 'Smartphone',
    'Der Name hat höchstens 64 Zeichen.' => 'The name has at most 64 characters.',
    'Höchstens {max} Smartphones je Nebenstelle. Bitte zuerst ein altes entfernen.' => 'At most {max} smartphones per extension. Please remove an old one first.',
    'Smartphones' => 'Smartphones',
    'Diese Smartphones wurden im Webclient per QR-Code verbunden. Jedes hat einen eigenen Zugang; „Sperren“ meldet nur dieses Gerät ab, „Löschen“ entfernt den Eintrag ganz. Ein Klick auf eine Spaltenüberschrift sortiert.'
        => 'These smartphones were connected by QR code in the web client. Each has its own credentials; “Block” only signs off this device, “Delete” removes the entry completely. Click a column heading to sort.',
    'Alle gesperrten Smartphones endgültig löschen?' => 'Permanently delete all blocked smartphones?',
    'Alle gesperrten löschen ({count})' => 'Delete all blocked ({count})',
    'Smartphone „{label}“ endgültig löschen? Die App muss danach neu verbunden werden.'
        => 'Permanently delete smartphone “{label}”? The app has to be connected again afterwards.',
    'Smartphone „{label}“ gelöscht.' => 'Smartphone “{label}” deleted.',
    '{count} gesperrte Smartphones gelöscht.' => '{count} blocked smartphones deleted.',
    'Sortieren' => 'Sort',
    'ohne Nebenstelle' => 'no extension',
    'Keine Einträge markiert.' => 'No entries selected.',
    'Bitte eine Aktion wählen.' => 'Please choose an action.',
    '{count} Smartphone(s) gesperrt.' => '{count} smartphone(s) blocked.',
    '{count} Smartphone(s) gelöscht.' => '{count} smartphone(s) deleted.',
    'Neu starten' => 'Restart',
    'Entsperren' => 'Unblock',
    'Neuen Provisionierungs-Zugang erzeugen' => 'Create new provisioning credentials',
    'Die markierten Telefone endgültig löschen?' => 'Permanently delete the selected phones?',
    'Die markierten Telefone jetzt neu starten? Laufende Gespräche brechen ab.'
        => 'Restart the selected phones now? Ongoing calls will be dropped.',
    'Die markierten Telefone sperren? Sie bekommen dann keine Konfiguration mehr.'
        => 'Block the selected phones? They will no longer receive a configuration.',
    'Neuen Zugang erzeugen? Die Telefone müssen sich danach über den Erstzugang neu melden.'
        => 'Create new credentials? The phones then have to sign in again via first-time access.',
    'ohne' => 'none',
    '{count} Telefon(e) gesperrt.' => '{count} phone(s) blocked.',
    '{count} Telefon(e) entsperrt.' => '{count} phone(s) unblocked.',
    'Neuer Zugang für {count} Telefon(e). Sie melden sich einmal über den Erstzugang oder den Hersteller-Dienst neu.'
        => 'New credentials for {count} phone(s). They sign in once more via first-time access or the vendor service.',
    '{count} Telefon(e) gelöscht.' => '{count} phone(s) deleted.',
    'Gesperrtes Telefon {mac} wollte {file} abrufen ({ip}).' => 'Blocked phone {mac} tried to fetch {file} ({ip}).',
    'Erstzugang für das gesperrte Telefon {mac} abgelehnt ({ip}).'
        => 'First-time access refused for blocked phone {mac} ({ip}).',
    'Markieren' => 'Select',
    'Markieren …' => 'Select …',
    'Keine' => 'None',
    '{count} markiert' => '{count} selected',
    'Aktion' => 'Action',
    'Aktion für markierte …' => 'Action for selected …',
    'Ausführen' => 'Run',
    'Alle markieren' => 'Select all',
    'Markieren: {name}' => 'Select: {name}',
    'Die markierten Smartphones sperren?' => 'Block the selected smartphones?',
    'Die markierten Smartphones endgültig löschen? Die App muss danach neu verbunden werden.'
        => 'Permanently delete the selected smartphones? The app has to be connected again afterwards.',
    'Mit TLS sind auch die Gespräche verschlüsselt (SRTP, Pflicht). Danach das Telefon neu laden.'
        => 'With TLS, calls are encrypted as well (SRTP, required). Reload the phone afterwards.',
    'App' => 'App',
    'Verbunden am' => 'Connected on',
    'Noch kein Smartphone verbunden.' => 'No smartphone connected yet.',
    'Smartphone verbinden' => 'Connect smartphone',
    'Mit einer Softphone-App wie Linphone telefonieren Sie auch unterwegs über Ihre Nebenstelle. Jedes Smartphone bekommt einen eigenen Zugang.' => 'With a softphone app such as Linphone you can use your extension on the go. Each smartphone gets its own credentials.',
    'Smartphone hinzufügen' => 'Add smartphone',
    'verbunden am {date}' => 'connected on {date}',
    'Smartphone entfernen?' => 'Remove smartphone?',
    '„{label}“ kann danach nicht mehr über Ihre Nebenstelle telefonieren.' => '“{label}” will no longer be able to make calls via your extension.',
    'Smartphone entfernt.' => 'Smartphone removed.',
    'z. B. iPhone oder Diensthandy' => 'e.g. iPhone or work phone',
    'Name des Smartphones' => 'Name of the smartphone',
    'QR-Code anzeigen' => 'Show QR code',
    'Warte auf das Smartphone …' => 'Waiting for the smartphone …',
    'Linphone aus dem App Store oder Google Play installieren.' => 'Install Linphone from the App Store or Google Play.',
    'In Linphone „QR-Code scannen“ wählen (Einrichtung bzw. Fernkonfiguration) und diesen Code scannen.' => 'In Linphone choose “Scan QR code” (setup or remote provisioning) and scan this code.',
    'Android: Linphone Benachrichtigungen erlauben und unter App-Info > Akku „Nicht eingeschränkt“ wählen, sonst klingelt es nur bei offener App.' => 'Android: allow notifications for Linphone and set App info > Battery to “Unrestricted”, otherwise it only rings while the app is open.',
    'Fertig: Das Smartphone klingelt ab jetzt mit, wenn Ihre Nebenstelle angerufen wird.' => 'Done: from now on the smartphone rings along when your extension is called.',
    'Adresse statt QR-Code' => 'Address instead of QR code',
    'Für Apps ohne QR-Scanner: diese Adresse als Fernkonfiguration (Provisioning-URL) eintragen.' => 'For apps without a QR scanner: enter this address as remote provisioning URL.',
    'Der QR-Code ist abgelaufen. Bitte einen neuen erzeugen.' => 'The QR code has expired. Please create a new one.',
    'Gilt noch {time} und nur für ein Smartphone.' => 'Valid for {time} more and for one smartphone only.',
    '„{label}“ ist verbunden.' => '“{label}” is connected.',
    'QR-Code mit dem Smartphone scannen' => 'Scan the QR code with your smartphone',

    // SIP-Ports
    'SIP-Port' => 'SIP port',
    'SIP-Port für TLS' => 'SIP port for TLS',
    'SIP und SIP über TLS brauchen verschiedene Ports.' => 'SIP and SIP over TLS need different ports.',
    'Port {port} ist schon belegt ({service}).' => 'Port {port} is already in use ({service}).',
    '{port}/UDP – SIP' => '{port}/UDP – SIP',
    '{port}/TCP – SIP' => '{port}/TCP – SIP',
    '{port}/TCP – SIP über TLS' => '{port}/TCP – SIP over TLS',
    '{sip} (UDP/TCP), {tls} (TLS)' => '{sip} (UDP/TCP), {tls} (TLS)',
    'SIP-Ports' => 'SIP ports',
    'Ports, auf denen Telefone, Smartphones und Standorte die Anlage erreichen. Ein anderer Port als 5060 hält viele automatische Angriffe aus dem Internet fern und umgeht SIP-ALGs mancher Router. SIP-Trunks zum Provider sind davon nicht betroffen.' => 'Ports on which phones, smartphones and sites reach the system. A port other than 5060 keeps many automated attacks from the internet away and avoids the SIP ALG of some routers. SIP trunks to the provider are not affected.',
    'SIP (UDP und TCP)' => 'SIP (UDP and TCP)',
    'Standard: 5060' => 'Default: 5060',
    'Standard: 5061' => 'Default: 5061',
    'Nach einer Änderung: Tischtelefone mit „Alle Telefone neu laden“ (Telefone) aktualisieren, Smartphones mit einem neuen QR-Code verbinden, Portweiterleitung im Router anpassen. Laufende Gespräche über TCP und TLS können beim Speichern abbrechen.' => 'After a change: update desk phones with “Reload all phones” (Phones), reconnect smartphones with a new QR code, adjust port forwarding in the router. Ongoing calls over TCP and TLS may drop when saving.',

    // Dashboard: Telefone erreichbar und Knotenverbund
    'gerade eben' => 'just now',
    'vor {n} Min.' => '{n} min ago',
    'vor {n} Std.' => '{n} h ago',
    'online' => 'online',
    'eingeschränkt' => 'degraded',
    'offline' => 'offline',
    'Diese Anlage ist nicht Teil eines Knotenverbunds.' => 'This system is not part of a node federation.',
    'zuletzt gesehen {when}' => 'last seen {when}',
    'über {node}' => 'via {node}',
    'Verlauf von {node}, letzte 24 Stunden' => 'History of {node}, last 24 hours',
    'keine Messung' => 'no data',
    'Noch keine anderen Knoten bekannt.' => 'No other nodes known yet.',
    'jetzt' => 'now',
    'Gast' => 'Guest',
    'Telefone: angemeldet, aber nicht erreichbar' => 'Phones: registered but unreachable',
    'Nicht erreichbar, letzte 24 Stunden' => 'Unreachable, last 24 hours',
    'Höchstwert {n}' => 'Peak {n}',
    'Nicht erreichbare Telefone je halbe Stunde, letzte 24 Stunden' => 'Unreachable phones per half hour, last 24 hours',
    '{n} nicht erreichbar von {total} angemeldet' => '{n} unreachable of {total} registered',
    'Ohne Verbindung zu Asterisk ist der Zustand der Telefone unbekannt.' => 'Without a connection to Asterisk the state of the phones is unknown.',
    'Alle angemeldeten Geräte antworten.' => 'All registered devices respond.',
    'Derzeit ist kein Gerät angemeldet.' => 'No device is registered at the moment.',
    'seit {when}' => 'since {when}',
];
