<?php

// Englisch: Einstellungen > Firewall-Prüfung (STUN, Gegenstelle, SIP-ALG).
return [
    'Firewall-Prüfung' => 'Firewall check',
    'nicht geprüft' => 'not checked',
    'Öffentliche IP-Adresse (STUN)' => 'Public IP address (STUN)',
    'Keiner der STUN-Server hat geantwortet.' => 'None of the STUN servers answered.',
    'Ausgehendes UDP ist blockiert oder die Namensauflösung funktioniert nicht. Ohne ausgehendes UDP '
        . 'erreicht Asterisk weder SIP-Provider noch Telefone unterwegs.'
        => 'Outgoing UDP is blocked or name resolution does not work. Without outgoing UDP, Asterisk can '
        . 'reach neither SIP providers nor remote phones.',
    'Die STUN-Server sehen verschiedene Adressen. Möglicherweise gibt es mehrere Internetanschlüsse '
        . 'oder Lastverteilung. SIP braucht eine feste ausgehende Adresse.'
        => 'The STUN servers see different addresses. There may be several internet connections or load '
        . 'balancing. SIP needs a fixed outgoing address.',
    'NAT und öffentliche Adresse in CENX' => 'NAT and public address in CENX',
    'Ohne Antwort eines STUN-Servers nicht feststellbar.' => 'Cannot be determined without an answer from a STUN server.',
    'Keine NAT: Der Server hat selbst die öffentliche Adresse {ip}.'
        => 'No NAT: the server itself has the public address {ip}.',
    'Eingetragen ist aber {configured}. Das Feld unter Einstellungen > Netzwerk leeren oder korrigieren.'
        => 'But {configured} is entered. Clear or correct the field under Settings > Network.',
    'Intern {local}, öffentlich {public}' => 'Internal {local}, public {public}',
    'Der Server steht hinter NAT, aber in CENX ist keine öffentliche Adresse eingetragen. Unter '
        . 'Einstellungen > Netzwerk {ip} eintragen, sonst hören externe Telefone und Provider einander nicht.'
        => 'The server is behind NAT, but no public address is entered in CENX. Enter {ip} under '
        . 'Settings > Network, otherwise external phones and providers will not hear each other.',
    'Eingetragen ist {configured}, tatsächlich ist der Server unter {ip} zu sehen. Adresse korrigieren; '
        . 'bei wechselnder IP-Adresse einen DynDNS-Namen eintragen.'
        => '{configured} is entered, but the server is actually seen as {ip}. Correct the address; '
        . 'if the IP address changes, enter a dynamic DNS name.',
    'Das interne Netz des Servers fehlt unter „Lokale Netze“ (Einstellungen > Netzwerk). Telefone im '
        . 'eigenen Netz bekommen sonst die öffentliche Adresse genannt. Z. B. {net} eintragen.'
        => 'The server\'s internal network is missing under "Local networks" (Settings > Network). Phones on '
        . 'the local network would otherwise be given the public address. Enter e.g. {net}.',
    'in CENX richtig eingetragen' => 'correctly entered in CENX',
    'NAT-Verhalten des Routers' => 'NAT behaviour of the router',
    'Keine NAT.' => 'No NAT.',
    'Dafür müssen mindestens zwei STUN-Server antworten.' => 'This needs answers from at least two STUN servers.',
    'Der Router behält die Zuordnung bei (Port {port} für alle Ziele).'
        => 'The router keeps the mapping (port {port} for all destinations).',
    'Symmetrisches NAT: je Ziel ein anderer Port ({ports}).'
        => 'Symmetric NAT: a different port for each destination ({ports}).',
    'Ohne Portweiterleitungen für SIP und RTP kommt Sprache von außen dann oft nicht an. Die '
        . 'Weiterleitungen unten unbedingt einrichten.'
        => 'Without port forwarding for SIP and RTP, audio from outside will often not arrive. Be sure to set '
        . 'up the forwards below.',
    'Domainname (Let\'s Encrypt, WebRTC)' => 'Domain name (Let\'s Encrypt, WebRTC)',
    'Kein Domainname eingetragen (Einstellungen > Zertifikat).' => 'No domain name entered (Settings > Certificate).',
    'Ohne Domainname gibt es kein Let\'s-Encrypt-Zertifikat, und Browser lehnen WebRTC mit dem '
        . 'selbst signierten Zertifikat oft ab.'
        => 'Without a domain name there is no Let\'s Encrypt certificate, and browsers often reject WebRTC '
        . 'with the self-signed certificate.',
    '{fqdn} lässt sich nicht auflösen.' => '{fqdn} cannot be resolved.',
    'Beim DNS-Anbieter einen A-Eintrag auf die öffentliche Adresse anlegen.'
        => 'Create an A record pointing to the public address at your DNS provider.',
    'Der Name zeigt nicht auf die öffentliche Adresse {ip} dieses Servers. Let\'s Encrypt und Telefone '
        . 'landen sonst woanders. A-Eintrag korrigieren.'
        => 'The name does not point to this server\'s public address {ip}. Let\'s Encrypt and phones will end '
        . 'up elsewhere. Correct the A record.',
    'Gegenstelle für die Prüfung von außen' => 'Remote probe for checking from outside',
    'Keine Gegenstelle eingerichtet.' => 'No remote probe set up.',
    'Ob Ports von außen erreichbar sind, lässt sich nur von außen prüfen. Dafür das Prüfskript '
        . 'auf einem Rechner außerhalb des eigenen Netzes starten und unten eintragen.'
        => 'Whether ports can be reached from outside can only be checked from outside. Start the probe script '
        . 'on a computer outside your own network and enter it below.',
    'Läuft das Prüfskript, ist der Port der Gegenstelle erreichbar und stimmt der Schlüssel?'
        => 'Is the probe script running, is its port reachable and is the key correct?',
    'Erst die öffentliche Adresse klären, siehe oben.' => 'First sort out the public address, see above.',
    'Prüfte {target} von außen' => 'Checked {target} from outside',
    'Die Gegenstelle sah CENX unter {seen}, STUN unter {public}. Gibt es mehrere Internetanschlüsse?'
        => 'The probe saw CENX as {seen}, STUN as {public}. Are there several internet connections?',
    '80/TCP – HTTP (Let\'s Encrypt)' => '80/TCP – HTTP (Let\'s Encrypt)',
    'Let\'s Encrypt kann das Zertifikat sonst nicht ausstellen oder verlängern. Manche Provider '
        . 'sperren Port 80; dann beim Provider freischalten lassen.'
        => 'Otherwise Let\'s Encrypt cannot issue or renew the certificate. Some providers block port 80; '
        . 'in that case ask the provider to open it.',
    'HTTP {status}' => 'HTTP {status}',
    'Antwortet ({status}).' => 'Answers ({status}).',
    'Ob die Antwort von diesem Server kommt, lässt sich nicht bestätigen: Die Kennung unter '
        . '/.well-known/acme-challenge/cenx-id fehlt. install.sh erneut ausführen.'
        => 'Cannot confirm that the answer comes from this server: the identifier at '
        . '/.well-known/acme-challenge/cenx-id is missing. Run install.sh again.',
    'Antwortet ({status}), aber nicht dieser Server.' => 'Answers ({status}), but it is not this server.',
    'Port 80 führt zu einem anderen Gerät, z. B. zur Weboberfläche des Routers. Weiterleitung 80/TCP '
        . 'auf {ip} richten und die Fernwartung des Routers auf Port 80 abschalten.'
        => 'Port 80 leads to another device, e.g. the router\'s web interface. Point the 80/TCP forward to '
        . '{ip} and turn off the router\'s remote management on port 80.',
    'Von außen erreichbar, es antwortet dieser Server.' => 'Reachable from outside, and this server answers.',
    '443/TCP – HTTPS (Webinterface, Webclient)' => '443/TCP – HTTPS (web interface, web client)',
    'Webinterface, Webclient und Telefonbuch sind von außen sonst nicht erreichbar.'
        => 'Otherwise the web interface, web client and phone book cannot be reached from outside.',
    'WebSocket /ws über 443 (WebRTC)' => 'WebSocket /ws via 443 (WebRTC)',
    'Hängt an Port 443, siehe oben.' => 'Depends on port 443, see above.',
    'Verbindungsaufbau für WebRTC klappt.' => 'Connection setup for WebRTC works.',
    'Antwort HTTP {status} statt 101.' => 'Answer HTTP {status} instead of 101.',
    'Apache leitet /ws an Asterisk (127.0.0.1:8088) weiter. Läuft Asterisk und ist dessen HTTP-Server '
        . 'aktiv? Ein vorgeschalteter Proxy muss WebSocket durchlassen.'
        => 'Apache forwards /ws to Asterisk (127.0.0.1:8088). Is Asterisk running with its HTTP server '
        . 'enabled? A proxy in front must let WebSocket through.',
    '5060/UDP – SIP' => '5060/UDP – SIP',
    'Asterisk antwortet: {response}' => 'Asterisk answers: {response}',
    'Keine Antwort von außen.' => 'No answer from outside.',
    '5060/TCP – SIP' => '5060/TCP – SIP',
    'Verbindung steht, aber keine SIP-Antwort.' => 'Connected, but no SIP answer.',
    'Möglicherweise beantwortet ein anderes Gerät oder ein SIP-ALG im Router den Port.'
        => 'Another device or a SIP ALG in the router may be answering on this port.',
    '5061/TCP – SIP über TLS' => '5061/TCP – SIP over TLS',
    'Telefone mit verschlüsseltem SIP erreichen die Anlage von außen sonst nicht.'
        => 'Otherwise phones using encrypted SIP cannot reach the system from outside.',
    '{start}–{end}/UDP – Sprache (RTP)' => '{start}–{end}/UDP – audio (RTP)',
    'Im RTP-Bereich war kein Port frei, um Testpakete zu empfangen.'
        => 'No port in the RTP range was free to receive test packets.',
    '{got} von {count} Stichproben-Ports kamen an.' => '{got} of {count} sample ports were reached.',
    'Im Router Portweiterleitung {start}–{end}/UDP auf {ip} einrichten.'
        => 'Set up port forwarding {start}–{end}/UDP to {ip} in the router.',
    'Sonst hören Gesprächspartner von außen oft nichts (einseitige oder keine Sprache).'
        => 'Otherwise callers from outside often hear nothing (one-way or no audio).',
    'Nicht angekommen: {ports}' => 'Not reached: {ports}',
    'Die Weiterleitung deckt nicht den ganzen RTP-Bereich ab.' => 'The forward does not cover the whole RTP range.',
    'SIP-ALG im Router' => 'SIP ALG in the router',
    'Konnte nicht geprüft werden: {error}' => 'Could not be checked: {error}',
    'Keine Antwort auf das Test-INVITE.' => 'No answer to the test INVITE.',
    'Ausgehendes SIP zur Gegenstelle wird blockiert oder verworfen. Das kann ein SIP-ALG sein. '
        . 'Läuft die Gegenstelle mit dem eingestellten SIP-Port?'
        => 'Outgoing SIP to the probe is blocked or dropped. This may be a SIP ALG. Is the probe running with '
        . 'the configured SIP port?',
    'Erkannt: Der Router schreibt SIP-Nachrichten um. {lines}' => 'Detected: the router rewrites SIP messages. {lines}',
    'SIP-ALG (auch „SIP Helper“, „SIP Passthrough“ oder „SIP Fixup“) im Router abschalten. '
        . 'Es stört Asterisk: einseitige Sprache, Abbrüche nach 30 Sekunden, Telefone verlieren die Anmeldung.'
        => 'Turn off SIP ALG (also called "SIP helper", "SIP passthrough" or "SIP fixup") in the router. It '
        . 'interferes with Asterisk: one-way audio, calls dropping after 30 seconds, phones losing registration.',
    'Nicht erkannt: Das Test-INVITE kam unverändert an.' => 'Not detected: the test INVITE arrived unchanged.',
    'Port offen, aber kein TLS-Verbindungsaufbau.' => 'Port open, but no TLS handshake.',
    'Möglicherweise führt der Port zu einem anderen Gerät oder Dienst.'
        => 'The port may lead to another device or service.',
    'SIP-Antwort: {response}' => 'SIP answer: {response}',
    'TLS-Verbindung steht.' => 'TLS connection established.',
    'Ob es dieser Server ist, lässt sich nicht bestätigen: Das Zertifikat unter /etc/cenx/tls '
        . 'ist nicht lesbar.'
        => 'Cannot confirm that it is this server: the certificate under /etc/cenx/tls is not readable.',
    'TLS-Verbindung steht, aber mit einem fremden Zertifikat.'
        => 'TLS connection established, but with a different certificate.',
    'Der Port führt zu einem anderen Gerät (z. B. Router oder anderer Server). '
        . 'Weiterleitung {port} auf {ip} richten.'
        => 'The port leads to another device (e.g. the router or another server). Point the {port} forward to {ip}.',
    'Telefone unterwegs und Provider, die SIP an die Anlage schicken, erreichen sie sonst nicht. '
        . 'Wer nur über einen Provider mit Registrierung telefoniert und keine Telefone draußen hat, '
        . 'braucht den Port nicht.'
        => 'Otherwise remote phones and providers that send SIP to the system cannot reach it. If you only use '
        . 'a provider with registration and have no phones outside, you do not need this port.',
    'SIP ist unter Einstellungen > Netzwerk absichtlich auf {nets} beschränkt, die Gegenstelle liegt '
        . 'nicht darin. Für einen vollständigen Test ihre Adresse vorübergehend dort ergänzen.'
        => 'SIP is deliberately restricted to {nets} under Settings > Network, and the probe is not in it. '
        . 'For a full test, add its address there temporarily.',
    'Der Dienst antwortet schon auf dem Server selbst nicht. Erst ihn in Gang bringen '
        . '(Asterisk bzw. Apache neu starten, Protokolle ansehen).'
        => 'The service does not even answer on the server itself. Get it running first (restart Asterisk or '
        . 'Apache, check the logs).',
    'Auf dem Server läuft der Dienst. Im Router fehlt die Portweiterleitung {port} auf {ip}, '
        . 'oder eine Firewall davor blockiert.'
        => 'The service is running on the server. The router is missing the port forward {port} to {ip}, '
        . 'or a firewall in front of it blocks it.',
    'Auf dem Server läuft der Dienst. Eine Firewall vor dem Server (Provider, Rechenzentrum) '
        . 'blockiert {port}.'
        => 'The service is running on the server. A firewall in front of the server (provider, data centre) '
        . 'blocks {port}.',
    'Auch die Firewall auf dem Server selbst (ufw, iptables) prüfen.'
        => 'Also check the firewall on the server itself (ufw, iptables).',
    'Nur mit Gegenstelle von außen prüfbar.' => 'Can only be checked from outside with a remote probe.',
    'Von außen keine Verbindung ({error}).' => 'No connection from outside ({error}).',
    'Von außen keine Verbindung.' => 'No connection from outside.',
    'Ungültiger STUN-Server: {value}' => 'Invalid STUN server: {value}',
    'Adresse der Gegenstelle: bitte z. B. http://prüfer.example.org:8099 eingeben.'
        => 'Probe address: please enter e.g. http://probe.example.org:8099.',
    'Der Schlüssel der Gegenstelle muss mindestens {count} Zeichen lang sein.'
        => 'The probe key must be at least {count} characters long.',
    'Gegenstelle {url} antwortet nicht. {error}' => 'Probe {url} does not answer. {error}',
    'Die Antwort der Gegenstelle ist nicht gültig signiert. Stimmt der Schlüssel?'
        => 'The probe\'s answer is not validly signed. Is the key correct?',
    'Die Antwort der Gegenstelle passt nicht zur Anfrage.' => 'The probe\'s answer does not match the request.',
    'Gegenstelle meldet: {error}' => 'Probe reports: {error}',
    'Keine Gegenstelle eingerichtet: Prüfungen von außen entfallen.'
        => 'No remote probe set up: checks from outside are skipped.',
    'Die öffentliche Adresse ist unbekannt (kein STUN, keine eingetragene Adresse).'
        => 'The public address is unknown (no STUN, no address entered).',
    'Adresse der Gegenstelle lässt sich nicht auflösen.' => 'The probe address cannot be resolved.',
    'Firewall-Prüfung bestanden: Alles wurde geprüft, nichts ist aufgefallen.'
        => 'Firewall check passed: everything was checked and nothing was found.',
    'Firewall-Prüfung: {errors} Fehler, {warnings} Warnungen.' => 'Firewall check: {errors} errors, {warnings} warnings.',
    'Firewall-Prüfung: keine Fehler, aber {warnings} Warnungen.' => 'Firewall check: no errors, but {warnings} warnings.',
    'Kein Fehler gefunden, aber {count} Punkte konnten nicht geprüft werden. '
        . 'Das ist kein vollständiger Test.'
        => 'No errors found, but {count} items could not be checked. This is not a complete test.',
    'Prüfskript nicht gefunden.' => 'Probe script not found.',
    'Gespeichert. Für die Gegenstelle wurde ein Schlüssel erzeugt. Er wird nur jetzt angezeigt:'
        => 'Saved. A key was generated for the probe. It is shown only now:',
    'mit Gegenstelle' => 'with remote probe',
    'ohne Gegenstelle' => 'without remote probe',
    'Prüft, ob die Telefonanlage aus dem Internet richtig erreichbar ist: öffentliche Adresse und NAT, '
        . 'Portweiterleitungen für SIP, RTP, HTTP und HTTPS sowie SIP-ALG im Router. Asterisk läuft dabei '
        . 'weiter, Gespräche werden nicht unterbrochen.'
        => 'Checks whether the phone system can be reached correctly from the internet: public address and NAT, '
        . 'port forwarding for SIP, RTP, HTTP and HTTPS, and SIP ALG in the router. Asterisk keeps running and '
        . 'calls are not interrupted.',
    'Ohne Gegenstelle prüft CENX nur, was vom Server aus geht (öffentliche Adresse, NAT, DNS, lokale '
        . 'Dienste). Ob Ports von außen offen sind, kann man nur von außen feststellen; diese Punkte '
        . 'erscheinen dann als „nicht geprüft“.'
        => 'Without a remote probe, CENX only checks what can be checked from the server (public address, NAT, '
        . 'DNS, local services). Whether ports are open from outside can only be determined from outside; these '
        . 'items then show as "not checked".',
    'Prüfung läuft, bis zu einer Minute …' => 'Check running, up to one minute …',
    'Prüfung starten' => 'Start check',
    'Prüfung' => 'Check',
    'Details und Hinweise' => 'Details and hints',
    'Ablaufprotokoll' => 'Log',
    'Die Gegenstelle ist ein kleines Prüfskript, das auf einem Rechner außerhalb des eigenen Netzes läuft, '
        . 'z. B. auf einem günstigen Cloud-Server, einem Webhosting mit SSH oder einem Laptop am Handy-Hotspot. '
        . 'CENX schickt ihr eine signierte Anfrage, sie versucht von dort, die Ports der Anlage zu erreichen, und '
        . 'meldet das Ergebnis zurück. Sie prüft nur die Adresse, von der die Anfrage kommt, und kann deshalb '
        . 'nicht als Portscanner missbraucht werden.'
        => 'The remote probe is a small script that runs on a computer outside your own network, e.g. a cheap '
        . 'cloud server, web hosting with SSH or a laptop on a mobile hotspot. CENX sends it a signed request, it '
        . 'tries to reach the system\'s ports from there and reports back. It only checks the address the request '
        . 'comes from, so it cannot be misused as a port scanner.',
    'Prüfskript herunterladen' => 'Download probe script',
    'und auf den fremden Rechner kopieren (braucht PHP 7.4 oder neuer).'
        => 'and copy it to the outside computer (needs PHP 7.4 or newer).',
    'Dort starten, mit dem Schlüssel von unten:' => 'Start it there with the key from below:',
    'In der Firewall des fremden Rechners 8099/TCP und 5060/UDP öffnen.'
        => 'Open 8099/TCP and 5060/UDP in that computer\'s firewall.',
    'Adresse hier eintragen, speichern und die Prüfung starten.' => 'Enter its address here, save and start the check.',
    'Leer lassen, um ohne Gegenstelle zu prüfen.' => 'Leave empty to check without a remote probe.',
    'Schlüssel' => 'Key',
    'leer lassen = neu erzeugen' => 'leave empty = generate',
    'Derselbe Schlüssel wie beim Start des Prüfskripts, mindestens 16 Zeichen.'
        => 'The same key used to start the probe script, at least 16 characters.',
    'SIP-Port der Gegenstelle für den SIP-ALG-Test' => 'Probe SIP port for the SIP ALG test',
    '5060 ist am aussagekräftigsten, weil Router-ALGs meist nur diesen Port umschreiben.'
        => '5060 is the most meaningful, because router ALGs usually only rewrite this port.',
    'STUN-Server' => 'STUN servers',
    'Öffentliche STUN-Server zur Ermittlung der öffentlichen Adresse, einer pro Zeile (host:port). '
        . 'Mindestens zwei, damit sich das NAT-Verhalten erkennen lässt.'
        => 'Public STUN servers used to find the public address, one per line (host:port). At least two, so that '
        . 'the NAT behaviour can be detected.',
    'Tipp: Ist fail2ban aktiv, die Adresse der Gegenstelle unter Einstellungen > Netzwerk bei „Nie sperren“ '
        . 'eintragen. Die Test-Anfragen an Asterisk zählen sonst als Fehlversuche.'
        => 'Tip: if fail2ban is active, add the probe\'s address under Settings > Network to "Never block". '
        . 'Otherwise the test requests to Asterisk count as failed attempts.',
];
