<?php

// Englisch: Telefone > Provisionierung (eigener Zugang je Telefon, Erstzugang,
// Hersteller-Dienste, Neu laden, unbekannte Telefone).
return [
    'Das Passwort der Telefone hat 6 bis 32 Zeichen: Buchstaben, Ziffern und ! # % + , . = @ _ -'
        => 'The phone password has 6 to 32 characters: letters, digits and ! # % + , . = @ _ -',
    'Ohne app_key in der Konfiguration kann TX9 keine Zugänge verschlüsselt speichern.'
        => 'Without an app_key in the configuration, TX9 cannot store credentials encrypted.',
    'Gespeichert. Telefone übernehmen das beim nächsten Abruf der Konfiguration.'
        => 'Saved. Phones apply this the next time they fetch their configuration.',
    'Erstzugang geöffnet bis {time} UTC.' => 'Enrollment access open until {time} UTC.',
    'Erstzugang geschlossen.' => 'Enrollment access closed.',
    'Neuer Erstzugang erzeugt. Der alte gilt nicht mehr.'
        => 'New enrollment access created. The old one no longer works.',
    'Kein Telefon mit Nebenstelle: Ohne Anmeldung erreicht TX9 das Telefon nicht.'
        => 'No phone with an extension: TX9 cannot reach a phone that is not registered.',
    'Telefon nicht erreicht: {error}' => 'Phone not reached: {error}',
    'Neustart an {count} Telefon(e) geschickt.' => 'Restart sent to {count} phone(s).',
    'Aufforderung zum Neuladen an {count} Telefon(e) geschickt. '
        . 'Angemeldete Telefone holen ihre Konfiguration jetzt neu.'
        => 'Reload request sent to {count} phone(s). Registered phones now fetch their configuration again.',
    'Neuer Zugang erzeugt. Das Telefon muss sich einmal über den Erstzugang oder den '
        . 'Hersteller-Dienst neu melden.'
        => 'New credentials created. The phone has to enroll once more through the enrollment access or the '
        . 'vendor service.',
    'Aus der Liste entfernt.' => 'Removed from the list.',
    'Tischtelefone von Yealink, Snom und Grandstream holen ihre Einstellungen beim Start per HTTPS von dieser '
        . 'Anlage, jedes mit eigenem Zugang. Neue Telefone kommen über den Dienst des Herstellers oder den '
        . 'Erstzugang (DHCP-Option 66) zu ihrer Konfiguration.'
        => 'Yealink, Snom and Grandstream desk phones fetch their settings from this system over HTTPS at '
        . 'startup, each with its own credentials. New phones get their configuration through the vendor '
        . 'service or the enrollment access (DHCP option 66).',
    'Seriennummer' => 'Serial number',
    'Nur für Grandstream GDMS nötig, steht auf dem Etikett des Telefons'
        => 'Only needed for Grandstream GDMS, printed on the phone\'s label',
    'eigener Zugang' => 'own credentials',
    'wartet auf ersten Abruf' => 'waiting for first fetch',
    'Die Seriennummer besteht aus Buchstaben und Ziffern.' => 'The serial number consists of letters and digits.',
    'Eingabe zu lang.' => 'Input too long.',
    'GDMS-Standort: bitte die Nummer (Site-ID) eingeben.' => 'GDMS site: please enter the number (site ID).',
    'Yealink lehnt den Eintrag ab: {error}' => 'Yealink rejected the entry: {error}',
    'Anmeldung bei {service} fehlgeschlagen (HTTP {status}). Client-ID und Secret prüfen.'
        => 'Login to {service} failed (HTTP {status}). Check client ID and secret.',
    '{service} antwortet mit HTTP {status}: {body}' => '{service} answered with HTTP {status}: {body}',
    'GDMS verlangt die Seriennummer des Telefons (steht auf dem Etikett).'
        => 'GDMS requires the phone\'s serial number (printed on the label).',
    '{service}: keine Firma zum API-Zugang gefunden.' => '{service}: no company found for the API credentials.',
    '{service}: Einstellung setting_server nicht gefunden.' => '{service}: setting setting_server not found.',
    '{service}: unerwartete Antwort.' => '{service}: unexpected response.',
    'Für diesen Hersteller ist kein Dienst eingerichtet.' => 'No service is set up for this vendor.',
    'Die Anlage hat noch keine öffentliche Adresse. '
        . 'Unter Einstellungen > Netzwerk den Hostnamen eintragen.'
        => 'The system has no public address yet. Enter the host name under Settings > Network.',
    'Unerwarteter Fehler: {error}' => 'Unexpected error: {error}',
    'Eingetragen bei {service}' => 'Registered with {service}',
    'Telefon {mac} wollte die Datei {file} eines anderen Telefons abrufen ({ip}).'
        => 'Phone {mac} tried to fetch file {file} of another phone ({ip}).',
    'Abruf über den geschlossenen Erstzugang von {ip}' => 'Fetch through the closed enrollment access from {ip}',
    'Erstzugang für {mac} abgelehnt: Das Telefon hat schon einen eigenen Zugang ({ip}).'
        => 'Enrollment access refused for {mac}: the phone already has its own credentials ({ip}).',
    'Erstzugang offen bis {time} UTC' => 'Enrollment access open until {time} UTC',
    'Erstzugang geschlossen' => 'Enrollment access closed',
    'Jedes Telefon holt seine Konfiguration mit eigenem Zugang. Erstzugang, Passwort der Telefone und '
        . 'Hersteller-Dienste stehen unter Provisionierung.'
        => 'Each phone fetches its configuration with its own credentials. Enrollment access, phone password '
        . 'and vendor services are under Provisioning.',
    'Alle Telefone neu laden' => 'Reload all phones',
    'Unbekannte Telefone' => 'Unknown phones',
    'Diese Telefone wollten ihre Konfiguration abrufen, sind aber nicht angelegt. Mit „Hinzufügen“ übernehmen '
        . 'und einer Nebenstelle zuordnen.'
        => 'These phones tried to fetch their configuration but have not been added. Use "Add" to take them '
        . 'over and assign an extension.',
    'Zuletzt gesehen' => 'Last seen',
    'Hinzufügen' => 'Add',
    'Ignorieren' => 'Ignore',
    'Neu laden schickt dem angemeldeten Telefon die Aufforderung, seine Konfiguration sofort neu zu holen '
        . '(SIP NOTIFY). Das Telefon muss dafür an seiner Nebenstelle angemeldet sein.'
        => 'Reload asks the registered phone to fetch its configuration again right away (SIP NOTIFY). The phone '
        . 'has to be registered to its extension for this.',
    'Konfiguration neu laden' => 'Reload configuration',
    'Telefon neu starten' => 'Restart phone',
    'Eigener Zugang des Telefons' => 'Phone\'s own credentials',
    'in Verwendung seit {time} UTC' => 'in use since {time} UTC',
    'Mit diesem Zugang bekommt nur dieses Telefon seine Konfiguration. Für eine Einrichtung von Hand die '
        . 'Adresse mit Zugang im Telefon eintragen.'
        => 'With these credentials only this phone gets its configuration. For manual setup, enter the address '
        . 'with credentials in the phone.',
    'Der Erstzugang ist geschlossen. Ohne Hersteller-Dienst oder eingetragene Adresse mit Zugang findet das '
        . 'Telefon seine Konfiguration nicht.'
        => 'The enrollment access is closed. Without a vendor service or an entered address with credentials, '
        . 'the phone will not find its configuration.',
    'Neuen Zugang erzeugen' => 'Create new credentials',
    'Hersteller-Dienst' => 'Vendor service',
    'eingetragen' => 'registered',
    'nicht eingetragen' => 'not registered',
    'Beim Hersteller-Dienst eintragen' => 'Register with vendor service',
    'Dienste einrichten' => 'Set up services',
    'Erzeugte Konfiguration' => 'Generated configuration',
    'eingerichtet' => 'set up',
    'So kommen Telefone zu ihrer Konfiguration' => 'How phones get their configuration',
    'Telefon unter „Telefone“ mit MAC-Adresse anlegen und einer Nebenstelle zuordnen.'
        => 'Add the phone under "Phones" with its MAC address and assign an extension.',
    'Mit Hersteller-Dienst (unten): Das Telefon wird automatisch eingetragen und holt sich beim ersten '
        . 'Einschalten seine Konfiguration, auch außerhalb des Büros.'
        => 'With a vendor service (below): the phone is registered automatically and fetches its configuration '
        . 'when first switched on, even outside the office.',
    'Ohne Hersteller-Dienst: Erstzugang öffnen und die Adresse mit Erstzugang im Telefon oder per '
        . 'DHCP-Option 66 eintragen.'
        => 'Without a vendor service: open the enrollment access and enter the address with enrollment access in '
        . 'the phone or via DHCP option 66.',
    'Beim ersten Abruf bekommt jedes Telefon einen eigenen Zugang. Danach braucht es den Erstzugang nicht '
        . 'mehr und sieht nur seine eigene Konfiguration.'
        => 'On its first fetch every phone gets its own credentials. After that it no longer needs the '
        . 'enrollment access and only sees its own configuration.',
    'Erstzugang neues Telefon' => 'Enrollment access for a new phone',
    'offen bis {time} UTC' => 'open until {time} UTC',
    'Der Erstzugang liefert nur Telefonen eine Konfiguration, die hier angelegt sind und sich noch nie mit '
        . 'eigenem Zugang gemeldet haben. Er schließt sich nach 24 Stunden von selbst.'
        => 'The enrollment access only serves phones that have been added here and have never fetched with their '
        . 'own credentials. It closes by itself after 24 hours.',
    'Adresse mit Erstzugang' => 'Address with enrollment access',
    'Erstzugang schließen' => 'Close enrollment access',
    'Um 24 Stunden verlängern' => 'Extend by 24 hours',
    'Für 24 Stunden öffnen' => 'Open for 24 hours',
    'Neuen Erstzugang erzeugen' => 'Create new enrollment access',
    'Passwort der Telefon-Weboberfläche' => 'Phone web interface password',
    'TX9 setzt dieses Passwort für den Benutzer „admin“ auf allen Telefonen. Leer lassen, um das Passwort '
        . 'der Telefone nicht zu ändern.'
        => 'TX9 sets this password for the user "admin" on all phones. Leave empty to keep the phones\' '
        . 'password unchanged.',
    'Neues zufälliges Passwort erzeugen' => 'Generate a new random password',
    'Hersteller-Dienste (Zero-Touch)' => 'Vendor services (zero touch)',
    'Fabrikneue Telefone fragen beim ersten Start den Dienst ihres Herstellers, wo sie ihre Konfiguration '
        . 'bekommen. Ist ein Dienst eingerichtet, trägt TX9 jedes neue Telefon dort mit seinem eigenen Zugang ein.'
        => 'Factory-new phones ask their vendor\'s service at first start where to get their configuration. If a '
        . 'service is set up, TX9 registers every new phone there with its own credentials.',
    'Im Yealink-Management-Portal (YMCS) unter API eine Client-ID und ein Secret anlegen.'
        => 'Create a client ID and secret under API in the Yealink management portal (YMCS).',
    'Client-ID' => 'Client ID',
    'Secret' => 'Secret',
    'gespeichert, leer lassen zum Behalten' => 'saved, leave empty to keep',
    'Im SRAPS-Portal unter „API Tokens“ einen Zugang anlegen.' => 'Create credentials under "API Tokens" in the SRAPS portal.',
    'Access Key ID' => 'Access Key ID',
    'In GDMS unter Systemeinstellungen > API Developer eine Client-ID und einen Secret Key beantragen. Im '
        . 'Standort in GDMS einmal den Konfigurationsserver auf die Adresse mit Erstzugang setzen; GDMS verlangt '
        . 'zu jedem Telefon die Seriennummer.'
        => 'Request a client ID and secret key in GDMS under System settings > API Developer. Set the config '
        . 'server of the GDMS site once to the address with enrollment access; GDMS requires the serial number '
        . 'of every phone.',
    'Standort-ID (optional)' => 'Site ID (optional)',
    'Zum Abschalten eines Dienstes die Client-ID bzw. Access Key ID leeren.'
        => 'To switch a service off, clear its client ID or access key ID.',
    'Europa' => 'Europe',
    'USA' => 'USA',
    'Neues Telefon gefunden: {device} {mac} ({ip}). '
        . 'Unter Telefone > Neue Telefone einer Nebenstelle zuweisen.'
        => 'New phone found: {device} {mac} ({ip}). Assign it to an extension under Phones > New phones.',
    'hat Telefon' => 'has phone',
    'bereit' => 'ready',
    'falscher Zugang' => 'wrong credentials',
    'ohne Erstzugang' => 'no enrollment access',
    'Schickt den Erstzugang mit und bekommt seine Konfiguration nach der Zuweisung beim nächsten Abruf.'
        => 'Sends the enrollment access and gets its configuration on the next request after assignment.',
    'Schickt falsche Zugangsdaten (z. B. noch von einer anderen Anlage). Telefon auf Werkseinstellungen '
        . 'zurücksetzen oder den Erstzugang eintragen.'
        => 'Sends wrong credentials (e.g. still from another PBX). Reset the phone to factory settings or enter '
        . 'the enrollment access.',
    'Ruft ohne Zugangsdaten ab. Am Telefon oder per DHCP-Option 66 die Adresse mit Erstzugang eintragen '
        . '(Telefone > Provisionierung).'
        => 'Requests without credentials. Enter the address with enrollment access on the phone or via DHCP '
        . 'option 66 (Phones > Provisioning).',
    'Neue Telefone ({count})' => 'New phones ({count})',
    'Diese Telefone haben ihre Konfiguration abgerufen, sind aber noch nicht angelegt. Sie bekommen nichts, '
        . 'auch kein SIP-Passwort, bis du ihnen eine Nebenstelle zuweist. Danach darf genau dieses Telefon den '
        . 'Erstzugang {hours} Stunden lang nutzen, auch wenn er sonst geschlossen ist. Es holt seine '
        . 'Konfiguration beim nächsten Abruf, meist nach einem Neustart am Gerät.'
        => 'These phones requested their configuration but have not been added yet. They get nothing, not even '
        . 'a SIP password, until you assign them an extension. After that, exactly this phone may use the '
        . 'enrollment access for {hours} hours, even if it is otherwise closed. It fetches its configuration on '
        . 'the next request, usually after a restart on the device.',
    'Es gibt noch keine Nebenstelle. Zuerst unter Benutzer eine Nebenstelle anlegen.'
        => 'There is no extension yet. Create an extension under Users first.',
    'Erstzugang' => 'Enrollment access',
    'Nebenstelle zuweisen' => 'Assign extension',
    'Zuerst gesehen: {time} UTC, {count} Abruf(e)' => 'First seen: {time} UTC, {count} request(s)',
    'Nebenstelle für {mac}' => 'Extension for {mac}',
    '– Nebenstelle wählen –' => '– choose extension –',
    'Zuweisen' => 'Assign',
    'Diesen Wert im DHCP-Server als Option 66 eintragen. Neue Telefone von Yealink, Snom und Grandstream '
        . 'finden TX9 damit beim Start von selbst und erscheinen unter Telefone > Neue Telefone.'
        => 'Enter this value as option 66 in the DHCP server. New Yealink, Snom and Grandstream phones then find TX9 '
        . 'on their own when they start and appear under Phones > New phones.',
    'DHCP-Option 66 (Text)' => 'DHCP option 66 (text)',
    'Kopieren' => 'Copy',
    'Der Erstzugang ist gerade geschlossen. Telefone, denen du unter „Neue Telefone“ eine Nebenstelle '
        . 'zuweist, bekommen ihre Konfiguration trotzdem (24 Stunden lang). Für von Hand angelegte '
        . 'Telefone den Erstzugang unter Telefone > Provisionierung öffnen.'
        => 'Enrollment access is currently closed. Phones you assign an extension under "New phones" still get '
        . 'their configuration (for 24 hours). For phones added by hand, open enrollment access under Phones > '
        . 'Provisioning.',
    'So trägst du Option 66 ein' => 'How to enter option 66',
    'OPNsense, ISC DHCP' => 'OPNsense, ISC DHCP',
    'Services > ISC DHCPv4 > LAN > Additional BOOTP/DHCP Options: Nummer 66, Typ Text, Wert wie oben.'
        => 'Services > ISC DHCPv4 > LAN > Additional BOOTP/DHCP Options: number 66, type text, value as above.',
    'OPNsense, Dnsmasq' => 'OPNsense, Dnsmasq',
    'Services > Dnsmasq DNS & DHCP > DHCP options: Option 66 (tftp-server), Wert wie oben.'
        => 'Services > Dnsmasq DNS & DHCP > DHCP options: option 66 (tftp-server), value as above.',
    'OPNsense, Kea' => 'OPNsense, Kea',
    'Services > Kea DHCP > Kea DHCPv4 > Subnetz bearbeiten: TFTP-Server bzw. Option tftp-server-name, Wert wie oben.'
        => 'Services > Kea DHCP > Kea DHCPv4 > edit subnet: TFTP server or option tftp-server-name, value as above.',
    'Windows-Server, FRITZ!Box u. a.' => 'Windows Server, FRITZ!Box etc.',
    'Bereichsoption 066 „Hostname des Startservers“ mit dem Wert wie oben. Die FRITZ!Box kann Option 66 nicht '
        . 'setzen; dort den Wert am Telefon unter Auto Provision eintragen.'
        => 'Scope option 066 "Boot Server Host Name" with the value as above. A FRITZ!Box cannot set option 66; '
        . 'enter the value on the phone under Auto Provision instead.',
    'Jedes Gerät im Netz kann Option 66 mitlesen. Das ist so gewollt: Ein Telefon bekommt nur etwas, wenn es '
        . 'hier angelegt oder zugewiesen ist. Am besten nur im Telefon-Netz (VLAN) setzen. Läuft im selben Netz '
        . 'noch eine andere Anlage (z. B. 3CX), holen sich nach dem nächsten Start alle Telefone die TX9-Adresse.'
        => 'Every device on the network can read option 66. That is intended: a phone only gets something once it '
        . 'has been added or assigned here. Preferably set it only in the phone network (VLAN). If another PBX '
        . '(e.g. 3CX) runs on the same network, all phones fetch the TX9 address after their next restart.',
    'DHCP-Option 66' => 'DHCP option 66',
    'Nach „Neuen Erstzugang erzeugen“ ändert sich der Wert; dann auch im DHCP-Server ändern.'
        => 'After "Create new enrollment access" the value changes; update it in the DHCP server as well.',
    'Telefone „ohne Erstzugang“ oder mit „falschem Zugang“ brauchen die Adresse mit Erstzugang, am einfachsten '
        . 'per DHCP-Option 66. Den Wert erzeugt TX9:'
        => 'Phones with "no enrollment access" or "wrong credentials" need the address with enrollment access, '
        . 'easiest via DHCP option 66. TX9 generates the value:',
    'Damit das Telefon seine Konfiguration von selbst holt: diesen Wert als Option 66 im DHCP-Server eintragen '
        . '(einmal für alle Telefone) oder am Telefon unter Auto Provision als Server-Adresse. Mit Hersteller-Dienst '
        . '(Telefone > Provisionierung) ist beides nicht nötig.'
        => 'So the phone fetches its configuration on its own: enter this value as option 66 in the DHCP server (once '
        . 'for all phones) or on the phone under Auto Provision as the server address. With a vendor service '
        . '(Phones > Provisioning) neither is needed.',
    'IP-Adresse' => 'IP address',
    'In neuem Tab öffnen' => 'Open in new tab',
    'Weboberfläche des Geräts in neuem Tab öffnen' => 'Open the device web interface in a new tab',
    'Weboberfläche des Telefons in neuem Tab öffnen' => 'Open the phone web interface in a new tab',
];
