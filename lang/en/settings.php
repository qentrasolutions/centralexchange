<?php

// Englisch: Einstellungen (Allgemein, Netzwerk und Firewall, Zertifikat).
return [
    'Allgemein' => 'General',
    'Bereiche der Einstellungen' => 'Settings sections',
    'Sicherheit' => 'Security',
    'Das Lastenheft (NF-SEC-04) sieht den zweiten Faktor für Administratoren als Pflicht vor. Ausschalten nur, wenn das Webinterface ausschließlich im internen Netz erreichbar ist.'
        => 'The specification (NF-SEC-04) requires the second factor for administrators. Only switch it off if the web interface is reachable from the internal network only.',
    'Speichern' => 'Save',
    'Nur Systemadministratoren können das ändern.' => 'Only system administrators can change this.',
    'Nur Systemadministratoren dürfen das ändern.' => 'Only system administrators may change this.',
    'Ungültige Auswahl.' => 'Invalid selection.',
    'Gespeichert.' => 'Saved.',

    // Netzwerk und Firewall
    'Netzwerk und Server-Firewall' => 'Network and server firewall',
    'aus' => 'off',
    'nicht installiert' => 'not installed',
    'unbekannt' => 'unknown',
    'Telefone von außen (NAT)' => 'Phones outside the office (NAT)',
    'Steht der Server hinter einem Router, muss Asterisk die öffentliche Adresse kennen, sonst hören externe Telefone und Provider einander nicht (einseitige Sprache). Im Router die Ports aus der Tabelle unten auf diesen Server weiterleiten.'
        => 'If the server is behind a router, Asterisk must know the public address, otherwise external phones and providers cannot hear each other (one-way audio). Forward the ports from the table below to this server on the router.',
    'Öffentliche IP-Adresse oder Hostname' => 'Public IP address or host name',
    '203.0.113.10 oder tel.firma.at' => '203.0.113.10 or pbx.example.com',
    'Leer lassen, wenn der Server selbst eine öffentliche Adresse hat.' => 'Leave empty if the server itself has a public address.',
    'Lokale Netze' => 'Local networks',
    'Eines pro Zeile. Telefone aus diesen Netzen gelten als intern.' => 'One per line. Phones from these networks count as internal.',
    'RTP-Ports von' => 'RTP ports from',
    'bis' => 'to',
    'Pro Gespräch werden zwei Ports gebraucht.' => 'Each call needs two ports.',
    'Firewall' => 'Firewall',
    'Server-Firewall (ufw) von TX9 verwalten lassen' => 'Let TX9 manage the server firewall (ufw)',
    'TX9 setzt die Firewall dann bei jedem Speichern komplett neu auf und lässt nur die Ports der Telefonanlage zu. Eigene ufw-Regeln gehen dabei verloren. SSH und Port 80 (für Let\'s Encrypt) bleiben immer offen.'
        => 'TX9 then rebuilds the firewall completely on every save and only allows the ports of the phone system. Your own ufw rules will be lost. SSH and port 80 (for Let\'s Encrypt) always stay open.',
    'SSH-Port' => 'SSH port',
    'Webinterface erreichbar aus' => 'Web interface reachable from',
    'leer = von überall' => 'empty = from anywhere',
    'Netze, eines pro Zeile. Deine aktuelle Adresse: {ip}' => 'Networks, one per line. Your current address: {ip}',
    'SIP erreichbar aus' => 'SIP reachable from',
    'Für Telefone unterwegs leer lassen; sonst Firmennetz und Provider eintragen.'
        => 'Leave empty for phones on the road; otherwise enter the company network and the provider.',
    'SSH (bzw. eingestellter Port)' => 'SSH (or the configured port)',
    'Let\'s Encrypt, Umleitung auf HTTPS' => 'Let\'s Encrypt, redirect to HTTPS',
    'Webinterface, WebRTC (WebSocket unter /ws)' => 'Web interface, WebRTC (WebSocket at /ws)',
    'SIP über TLS' => 'SIP over TLS',
    'Sprache (RTP)' => 'Voice (RTP)',
    'Sperre nach Fehlversuchen (fail2ban)' => 'Blocking after failed attempts (fail2ban)',
    'aktiv, {count} gesperrt' => 'active, {count} blocked',
    'Adressen nach fehlgeschlagenen SIP-Anmeldungen sperren' => 'Block addresses after failed SIP registrations',
    'Fehlversuche bis zur Sperre' => 'Failed attempts before blocking',
    'innerhalb von 10 Minuten' => 'within 10 minutes',
    'Sperrdauer in Minuten' => 'Block duration in minutes',
    'Nie sperren' => 'Never block',
    'z. B. Firmennetz und Provider' => 'e.g. company network and provider',
    'Speichern und anwenden' => 'Save and apply',
    'Gespeichert und angewendet.' => 'Saved and applied.',
    'Deine Adresse {ip} ist in „Webinterface erreichbar aus“ nicht enthalten. Du würdest dich aussperren. Bitte das eigene Netz ergänzen.'
        => 'Your address {ip} is not included in “Web interface reachable from”. You would lock yourself out. Please add your own network.',
    'Firewall und fail2ban konnten nicht angewendet werden.' => 'Firewall and fail2ban could not be applied.',
    'Gespeichert, aber: {problems}' => 'Saved, but: {problems}',
    'RTP-Start' => 'RTP start',
    'RTP-Ende' => 'RTP end',
    'Der RTP-Bereich muss mindestens 100 Ports umfassen.' => 'The RTP range must span at least 100 ports.',
    'Der RTP-Bereich muss oberhalb von 1023 liegen.' => 'The RTP range must be above 1023.',
    'Port {port} wird schon verwendet und darf nicht im RTP-Bereich liegen.' => 'Port {port} is already in use and must not be inside the RTP range.',
    'Der SSH-Port liegt im RTP-Bereich.' => 'The SSH port is inside the RTP range.',
    'Fehlversuche: 1 bis 100.' => 'Failed attempts: 1 to 100.',
    'Sperrdauer: 1 Minute bis 1 Jahr.' => 'Block duration: 1 minute to 1 year.',
    'Netzliste enthält ungültige Einträge.' => 'The network list contains invalid entries.',
    '{label}: bitte eine Zahl eingeben.' => '{label}: please enter a number.',
    'Öffentliche Adresse: bitte IP-Adresse oder Hostname eingeben.' => 'Public address: please enter an IP address or host name.',
    'Fehlversuche' => 'Failed attempts',
    '{label}: Port zwischen 1 und 65535 erwartet.' => '{label}: port between 1 and 65535 expected.',
    'Ungültiges Netz: {value}' => 'Invalid network: {value}',
    'Ungültiges Präfix in {value}' => 'Invalid prefix in {value}',

    // Zertifikat
    'Zertifikat' => 'Certificate',
    'kein Zertifikat' => 'no certificate',
    'abgelaufen' => 'expired',
    'selbst signiert' => 'self-signed',
    'läuft in {days} Tagen ab' => 'expires in {days} days',
    'gültig' => 'valid',
    'Aktuelles Zertifikat' => 'Current certificate',
    'Gilt für' => 'Valid for',
    'Aussteller' => 'Issuer',
    'Gültig bis' => 'Valid until',
    'd.m.Y H:i' => 'Y-m-d H:i',
    'Automatische Erneuerung' => 'Automatic renewal',
    'aktiv (certbot prüft zweimal täglich, erneuert 30 Tage vor Ablauf)' => 'active (certbot checks twice a day and renews 30 days before expiry)',
    'Timer läuft nicht' => 'timer not running',
    'Das Zertifikat gilt für das Webinterface, SIP über TLS (Port 5061) und WebRTC.'
        => 'The certificate is used for the web interface, SIP over TLS (port 5061) and WebRTC.',
    'Ein selbst signiertes Zertifikat lösen Browser und Telefone nur mit Warnung bzw. gar nicht.'
        => 'Browsers and phones accept a self-signed certificate only with a warning, or not at all.',
    'Voraussetzungen: ein DNS-Eintrag (A bzw. AAAA) für die Domain zeigt auf die öffentliche Adresse dieses Servers, und Port 80 ist aus dem Internet erreichbar (im Router auf diesen Server weiterleiten). Eine Subdomain wie {example} genügt.'
        => 'Requirements: a DNS record (A or AAAA) for the domain points to the public address of this server, and port 80 is reachable from the internet (forward it to this server on the router). A subdomain such as {example} is enough.',
    'DNS für {domain}:' => 'DNS for {domain}:',
    'kein Eintrag gefunden' => 'no record found',
    'weicht von der öffentlichen Adresse {ip} ab' => 'differs from the public address {ip}',
    'abgefragt beim zuständigen Nameserver {server}' => 'queried at the authoritative name server {server}',
    'abgefragt beim öffentlichen DNS-Server {server}' => 'queried at the public DNS server {server}',
    'Öffentliche DNS-Server nicht erreichbar (ausgehend UDP 53 gesperrt?), Ergebnis des DNS dieses Servers'
        => 'Public DNS servers not reachable (outgoing UDP 53 blocked?), result of this server\'s own DNS',
    'Dieser Server selbst löst die Domain zu {local} auf (interner DNS oder Cache). Das ist bei Split-DNS normal, für Let\'s Encrypt zählt nur die öffentliche Auflösung.'
        => 'This server itself resolves the domain to {local} (internal DNS or cache). That is normal with split DNS; for Let\'s Encrypt only the public resolution counts.',
    'Domain des Servers' => 'Domain of the server',
    'E-Mail für Ablaufwarnungen' => 'Email for expiry warnings',
    'Optional. Let\'s Encrypt schreibt nur, wenn die Erneuerung scheitert.' => 'Optional. Let\'s Encrypt only writes if renewal fails.',
    'Zertifikat anfordern' => 'Request certificate',
    'Nur speichern' => 'Save only',
    'Das Anfordern dauert bis zu einer Minute. Danach wird Asterisk neu gestartet, sobald kein Gespräch läuft.'
        => 'Requesting takes up to a minute. Afterwards Asterisk restarts as soon as no call is active.',
    'Zertifikat ausgestellt und eingesetzt. SIP über TLS nutzt es nach dem Neustart von Asterisk.'
        => 'Certificate issued and installed. SIP over TLS uses it after Asterisk restarts.',
    'Let\'s Encrypt hat kein Zertifikat ausgestellt. Häufigste Ursachen: Der DNS-Eintrag zeigt nicht auf diesen Server, oder Port 80 ist von außen nicht erreichbar (Router-Weiterleitung, Firewall).'
        => 'Let\'s Encrypt did not issue a certificate. Most common causes: the DNS record does not point to this server, or port 80 is not reachable from outside (router forwarding, firewall).',
    'Bitte einen vollständigen Domainnamen eingeben, z. B. tel.firma.at (keine IP-Adresse).'
        => 'Please enter a full domain name, e.g. pbx.example.com (not an IP address).',
    'Die E-Mail-Adresse ist ungültig.' => 'The email address is invalid.',
    'Eine IP-Adresse oder ein Netz in CIDR-Schreibweise pro Zeile, z. B. 192.0.2.10 oder 10.0.0.0/24 (IPv6 ebenso, z. B. 2001:db8::/48). Diese Adressen werden von fail2ban nie gesperrt.'
        => 'One IP address or one network in CIDR notation per line, e.g. 192.0.2.10 or 10.0.0.0/24 (IPv6 works too, e.g. 2001:db8::/48). fail2ban never blocks these addresses.',
    'Firewall dieses Linux-Servers (ufw)' => 'Firewall of this Linux server (ufw)',
    'Gemeint ist ausschließlich die Firewall direkt auf dem Server, auf dem TX9 läuft (ufw unter Linux). Router, Hardware-Firewalls oder Firewalls beim Provider werden hier nicht verwaltet; dort müssen die Ports bei Bedarf selbst freigegeben werden.'
        => 'This only refers to the firewall on the server TX9 runs on (ufw on Linux). Routers, hardware firewalls and provider firewalls are not managed here; open the ports there yourself if needed.',

    // Sprache der Systemansagen
    'Sprache der Systemansagen' => 'Language of system prompts',
    'Deutsch' => 'German',
    'Englisch' => 'English',
    'Gilt für Mailbox, Konferenzräume, Parken, Warteschlangen und Zahlenansagen. Eigene Ansagen bleiben, wie sie aufgenommen wurden. Fehlt eine Ansage auf Deutsch, ist sie auf Englisch zu hören.'
        => 'Applies to voicemail, conference rooms, parking, queues and spoken numbers. Your own prompts stay as recorded. Prompts missing in German are played in English.',
];
