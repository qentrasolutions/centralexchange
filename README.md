# TX9

TX9 ist eine selbst betriebene IP-Telefonanlage, die vollständig im Browser verwaltet und bedient wird. Sie läuft auf einem Linux-Server mit LAMP-Stack; Gespräche vermittelt eine dahinterliegende SIP-Engine (Asterisk). Grundlage ist das Lastenheft *TX9 – IP-Telefonanlage mit Webinterface*; Anforderungs-IDs wie `F-UI-04` beziehen sich darauf.

![Dashboard des Admin-Webinterface](docs/dashboard.png)

## Stand

| Bereich | Stand |
| --- | --- |
| Datenbankschema: Benutzer, Rollen, Nebenstellen, SIP-Trunks, Durchwahlen, CDR, Audit- und Ereignisprotokoll | fertig |
| Admin-Login mit CSRF-Schutz, Sperre nach Fehlversuchen, Audit-Protokoll | fertig |
| Admin-Layout: Navigation (F-UI-01), Kopfleiste (F-UI-02), einklappbar (F-UI-11) | fertig |
| Dashboard: Systemstatus, Anlagenstatus, Informationen, Schnellzugriff, Ereignisprotokoll (F-UI-03 bis F-UI-09); Kachel „Telefone: angemeldet, aber nicht erreichbar“ (qualify per SIP OPTIONS, Liste der Geräte mit „seit“, Verlauf je halbe Stunde über 24 Stunden) und Kachel „Knotenverbund“ (online, eingeschränkt ab 10 % Verlust oder 250 ms Laufzeit, offline; Laufzeit, Verlust, zuletzt gesehen, 24-Stunden-Verlauf je Knoten). Messung minütlich per `bin/tx9 dashboard:sample`. Kacheln je Konto frei anordnen („Dashboard anpassen“): ein-/ausblenden, per Ziehen (Maus oder Finger), Pfeiltasten oder Knöpfen verschieben, Breite (ein Drittel bis ganze Breite), Standard wiederherstellen; optionale Kachel „Verschlüsselung (TLS)“ mit Tischtelefonen, Smartphones und Webclients, eingerichtet und angemeldet | fertig |
| Asterisk-Anbindung: Konfiguration aus der Datenbank, Wählplan mit Berechtigungen und Notruf, Live-Status im Dashboard, CDR in die Datenbank | fertig, mit echtem Asterisk 20 getestet |
| Verwaltung der Telefonanlage: Telefone (Provisionierung Yealink/Snom/Grandstream), Nebenstellen, Gruppen, Kontakte, SIP-Trunks, eingehende Regeln mit Geschäftszeiten und Sperrliste, ausgehende Regeln, Sprachmenüs mit Ansagen, Klingelgruppen, Warteschlangen, Standortverbindungen | fertig, Asterisk-Konfiguration wird bei jedem Speichern erzeugt |
| Mehrere Rufnummern und Trunks: Durchwahlblöcke (Stammnummer + Durchwahl → gleichnamige Nebenstelle, mit Präfix, Verhalten bei unbekannter Durchwahl, Durchwahl als Anrufer-ID), Trunk-Vorlagen für A1, Magenta, sipgate, easybell, Telekom DeutschlandLAN und Swisscom, Rufnummernformat (national, +43, 0043) und SRTP je Trunk | fertig, Wählplan mit echtem Asterisk 20 getestet |
| Anrufliste, Berichte, Aufzeichnungen (Rechte, Aufbewahrungsfrist, Revisionsprotokoll) | fertig |
| Zentrale Anrufbeschränkungen (Ausgehende Regeln > Beschränkungen): Vorlagen für Mehrwertnummern, Satellitennetze, Betrugsziele, Länderauswahl, eigene Präfixe, Ausnahmen je Nebenstelle oder Gruppe; Sperrliste einzelner Nummern ein- und/oder ausgehend mit Import (CSV oder Liste) und Export | fertig, mit echtem Asterisk 20 getestet |
| Logo und Kopfleiste (Einstellungen > Logo und Kopfleiste): mitgeliefertes TX9-Logo in heller und dunkler Fassung, eigenes Logo, optionale Variante für helle Flächen und eigenes Browser-/App-Symbol; Name der Anlage, Anzeige (Logo und Name, nur Logo, nur Name), Schaltflächen ein/aus (Design, Nachtmodus, Sprache, Hilfe mit eigenem Ziel) und bis zu 6 eigene Links für Admin-Webinterface und/oder Webclient. Die passende Logo-Variante wählt das Farbschema je Untergrund | fertig |
| Ansagen-Bibliothek: Hochladen, Aufnahme im Browser und per Telefon (`*77`), Einsatz in Sprachmenüs, eingehenden Regeln (Begrüßung, Tag/Nacht), Klingelgruppen, Warteschlangen und als Ziel | fertig |
| Anruf parken (Parken): Parkplätze mit Parknummer und Positionen, Funktionscode `*0`, Besetztlampen (BLF) an den Positionen, Rückruf an den Parkenden und Ziel bei Nichtabholen; im Webclient Knopf „Parken“ und Leiste mit geparkten Anrufen zum Abholen | fertig, mit echtem Asterisk 20 getestet |
| Empfang / Vermittlung (Webclient > Empfang, Rolle „Empfang / Vermittlung“, auch System- und Telefonie-Admins; für den Empfang die Startansicht): alle Nebenstellen als Tasten mit Besetztzustand und Gesprächspartner („mit … · 2:13“), Filter nach Abteilung; mit eigenem Gespräch Durchstellen per Klick oder an eine Nummer (AMI BlindTransfer, klappt im Browser und am Tischtelefon), Rückfrage im Browser mit „Durchstellen“, Parken, Auflegen; klingelnde Nebenstelle heranholen; Geparkt-Liste zum Abholen. Weckrufe: einmalig, täglich oder werktags je Nebenstelle, klingelt auf allen Geräten auch bei „Nicht stören“, Taste 1 bestätigt, Taste 2 schlummert, Wiederholungen und Meldung „nicht bestätigt“ (rot im Empfang, Ereignisprotokoll TX9-8001); Einstellungen > Weckrufe (Versuche, Abstand, Schlummern, Klingeldauer, eigene Ansage); Ablauf minütlich per `bin/tx9 wakeup:run` | fertig, mit Test-Engine geprüft; mit echtem Asterisk noch nicht getestet |
| Audio-Konferenzräume (ConfBridge): Teilnehmer- und Moderatoren-PIN, Moderatoren-Nebenstellen ohne PIN, Warten auf Moderator, Tastenmenü, als Ziel eingehender Regeln und Sprachmenüs; im Webclient Räume mit Teilnehmern, Stummschalten, Entfernen, Sperren und Einladen | fertig, mit echtem Asterisk 20 getestet |
| Durchsagen und Gegensprechen (Durchsagen): Durchsage-Gruppen mit eigener Nummer wie bei 3CX, Strategie Paging (Unicast, jedes Gerät mit Auto-Answer) oder Paging Multicast (Tischtelefone hören per Provisionierung auf Adresse/Port mit, Webclient und Smartphones zusätzlich per Anruf), Mitglieder, wer durchsagen darf, Gegensprechen der Mitglieder, Hinweiston, Höchstdauer, Priorität. Gegensprechen mit einer Nebenstelle per Funktionscode `*55` + Nebenstelle. Auto-Answer per `Call-Info: answer-after=0` und `Alert-Info: info=alert-autoanswer` (Yealink, Snom, Grandstream werden passend provisioniert), Webclient nimmt automatisch an (abschaltbar). Bisherige Durchsage-Nummern an Gruppen werden übernommen. Grundlage für spätere PTT-Sprechgruppen (Lastenheft M-PTT) | fertig; Wählplan mit Unit-Tests und Multicast-Kanal mit echtem Asterisk 20 geprüft, echte Tischtelefone stehen aus |
| Notrufnummern frei einrichtbar (Ausgehende Regeln > Notrufnummern): bis zu 10 Nummern frei eintragen: Name, Nummer, Reihenfolge (nach oben/unten), aktiv; bis zu 5 Trunks in fester Reihenfolge mit Ausweichen bei Ausfall (leer = Notruf-Trunk zuerst, dann alle), übertragene Rufnummer für die Leitstelle (z. B. Stammnummer des Standorts), keine Rufnummernunterdrückung. Notrufe gehen immer durch: ohne Berechtigung, trotz Sperren, Beschränkungen, ausgehender Regeln und Gesprächslimit, mit und ohne Amtsholung. Benachrichtigung: Eintrag im Ereignisprotokoll, E-Mail an eingetragene Adressen (über `bin/tx9 mail:run`, innerhalb einer Minute) und sofort eine rote Meldung mit Name, Nebenstelle und Dauer im Webclient ausgewählter Nebenstellen. Die bisher fest eingebauten Nummern (112, 122, 128, 133, 140, 141, 144, 147) werden übernommen | fertig; Wählplan und Meldedatei mit echtem Asterisk 20 geprüft, echter Notruf-Trunk steht aus |
| Geschäftszeiten wie bei 3CX (Eingehende Regeln > Geschäftszeiten): je Wochentag Öffnungszeiten und Pausen (Kurzfassung je Tag, „Festlegen“ öffnet einen Dialog, „Für Mo–Fr übernehmen“), gesetzliche Feiertage in Österreich automatisch, dazu eigene Feiertage und Schließtage mit Bezeichnung, Datum oder Zeitraum, Uhrzeit (Beginn am ersten, Ende am letzten Tag), jährlicher Wiederholung und eigener Ansage (Vorrang vor der Feiertagsansage des Trunks). Gilt für eingehende Regeln und SIP-Trunks (Weiterleiten an), Tag/Nacht-Umschaltung mit `*28` bleibt. Bisherige Sonderzeiten werden als ganztägige Schließtage übernommen | fertig, Wählplan mit Unit-Tests geprüft |
| Warteschlangen mit Rückruf (Warteschlangen): Rückruf statt Warten per Taste (wählbar, auch \* oder #), Angebot als wiederkehrende Ansage, der Anrufer bleibt dabei in der Schlange; Rufnummer bestätigen oder eintippen; TX9 stellt einen Platzhalter an den alten Platz, ein freier Agent nimmt ihn an und die Anlage wählt den Anrufer (Freizeichen für den Agenten), mit Versuchen, Pause dazwischen, Verfallszeit, eigener Berechtigung und Rufnummer. Ansage der voraussichtlichen Wartezeit. Live-Ansicht (Warteschlangen > Live-Ansicht, alle 3 Sekunden): Wartende mit Position, Agenten mit Zustand, Pause/Weiter, Rückrufe mit Status, Abbrechen und „Jetzt erneut“; im Webclient Wartende, offene Rückrufe und eigene Pause. Dienst `bin/tx9 queue:callbacks` (minütlich per Cron) | fertig; mit echtem Asterisk 20 getestet (Angebot, Taste, Platz behalten, Rückruf über SIP-Trunk, Wiederholung), echte Telefone stehen aus |
| Funktionscodes (Kennziffern wie `*97`, `*77`, Heranholen, Nicht stören, Rufumleitung) systemweit einstellbar (Einstellungen > Funktionscodes) | fertig |
| Mithören, Flüstern, Aufschalten für Teamleitungen (ChanSpy): Stufe und erlaubte Nebenstellen/Gruppen je Nebenstelle, geschützte Nebenstellen, Funktionscodes `*90`/`*91`/`*92` und Knopf in der Team-Ansicht des Webclients | fertig, Wählplan mit Unit-Tests geprüft |
| Follow Me: nach den eigenen Geräten weitere Ziele (intern oder extern) nacheinander oder gleichzeitig, Annahme mit Taste 1 bei externen Zielen, im Admin und im Webclient einstellbar, am Telefon mit `*21` aus/ein | fertig, Wählplan mit Unit-Tests geprüft |
| Benutzerkonten mit Rolle, Nebenstelle, Profilbild und Firmendaten (Firma, Abteilung, Position, Standort, Telefon) | fertig |
| Benutzer und Nebenstellen in einer Ansicht: Kopf mit Nummer, Name, Speichern/Abbrechen und Reitern Allgemein (Benutzerinformationen, Web-Zugang mit Konto anlegen oder zuordnen, Profil, Durchwahlen inkl. Durchwahlblöcke, QR-Code fürs Smartphone), Mailbox, Weiterleitung, Telefone (zugeordnete Tischtelefone mit letzter Provisionierung und verbundene Smartphones), Optionen und Rechte. Konten ohne Nebenstelle (reine Admins) unter dem Reiter „Anmeldekonten“; Kontodaten ändern nur Systemadministratoren | fertig |
| Benutzer-Webclient `/app` (Lastenheft 5.12), Ausbaustufe 1: Browser-Telefon (WebRTC), Präsenz, Team, Anrufliste, Kontakte, Voicemail, Warteschlangen, Umleitungen | fertig, mit echtem Asterisk 20 und zwei Browsern getestet |
| Auto-Provisioning der Tischtelefone: eigener Zugang je Telefon, zeitlich begrenzter Erstzugang, Hersteller-Dienste Yealink YMCS/RPS, Snom SRAPS und Grandstream GDMS, neue Telefone wie bei 3CX (jedes Telefon, das seine Konfiguration abruft, erscheint mit MAC, Modell, Adresse, zuletzt gesehen und Erstzugang-Status oben unter Telefone und im Ereignisprotokoll; Nebenstelle direkt zuweisen, danach darf genau dieses Telefon 24 Stunden den Erstzugang nutzen; ohne Zuweisung kein SIP-Passwort; Anlegen von Hand bleibt), Wert für DHCP-Option 66 (Adresse mit Erstzugang) erzeugt und zum Kopieren mit Anleitung für OPNsense ISC/Dnsmasq/Kea, dhcpd, dnsmasq, Kea und Windows unter Provisionierung, bei neuen Telefonen ohne Erstzugang und beim Anlegen, Konfiguration neu laden und Neustart per Knopfdruck, Passwort der Telefon-Weboberfläche | fertig, Hersteller-Dienste noch nicht mit echten Konten getestet |
| Smartphones per QR-Code verbinden (Webclient > Einstellungen): eigener Zugang und SIP-Endpunkt je Smartphone, Einmal-Adresse 15 Minuten gültig, Fernkonfiguration für Linphone (XML) und Format `tx9-mobile/1` (JSON) für die spätere App, Smartphone klingelt mit; Liste mit „Sperren“ unter Telefone. Telefonbuch (Nebenstellen, Firmen- und persönliche Kontakte) per CardDAV unter `/carddav/`, nur lesend, Anmeldung mit dem Zugang des Smartphones (Digest oder Basic); Linphone bekommt es als Kontaktverzeichnis mitgeliefert. Ohne Zertifikat melden sich Smartphones über TCP an (bleibt im Hintergrund verbunden). Linphone bekommt den Hintergrunddienst eingeschaltet (`keep_service_alive`, Start nach Neustart), weil Asterisk keine Push-Nachrichten senden kann; sonst beendet Android die App, und das Smartphone erscheint abgemeldet. Mit Zertifikat melden sich Smartphones über TLS an, und Gespräche sind Pflicht-verschlüsselt (SRTP, Schlüssel per SDES über TLS, AES-256 bevorzugt); Linphone prüft das Zertifikat samt Namen | fertig; Abruf, Wählplan und Sperren getestet, Linphone auf echtem Gerät steht aus |
| Telefonbuch: Firmentelefonbuch und persönliches Telefonbuch je Konto, am Tischtelefon (Yealink, Snom, Grandstream), im Webclient und über `/app/api/contacts` für die spätere App; Recht „Firmentelefonbuch bearbeiten“ je Konto | fertig |
| Videokonferenzen mit Jitsi Meet (bis 12 Personen): Meetings im Webclient, Einladungslinks für Gäste, Firmenlogo im Meeting, Installation per `install.sh`, Einstellungen > Videokonferenzen | fertig; Webclient, Gastseite und Token getestet, Einrichtung von Jitsi auf echtem Server steht aus |
| Filter in der Team-Ansicht des Webclients wie bei 3CX: Alle, Favoriten, nach Abteilung gruppiert oder genau eine Abteilung (mit Anzahl). Abteilungen sind die Gruppen (Admin > Gruppen, beim 3CX-Import aus den 3CX-Gruppen übernommen) und das Feld „Abteilung“ im Benutzerkonto; die Wahl merkt sich der Browser | fertig |
| Webclient Ausbaustufe 2: interner Chat (Einzel- und Gruppenchats, ungelesen-Zähler, Lesebestätigung, Präsenz, Long-Polling) | fertig, mit zwei Browsern und am Smartphone-Layout getestet |
| Feste Gruppenchats (Gruppen > Gruppenchats): der Admin legt Chats für alle Benutzer oder je Abteilung an (Nebenstelle in der Gruppe oder Feld „Abteilung“ gleich dem Gruppennamen). Mitglieder folgen von selbst, mit Hinweis „… gehört jetzt dazu“ bzw. „… gehört nicht mehr dazu“; Benutzer können sie stumm schalten, aber nicht verlassen, umbenennen oder erweitern. Optional nur Ankündigungen: schreiben dürfen nur Administratoren und Teamleitungen. Im Webclient mit eigenem Symbol, Beschreibung, Anzahl und Mitgliederliste. Eigene Gruppenchats mit „Personen hinzufügen“ bleiben wie bisher | fertig, mit Integrationstests und im Browser (Desktop, Smartphone, klassisch/modern) geprüft |
| Zwei-Faktor-Anmeldung per Authenticator-App mit Wiederherstellungscodes, global abschaltbar (NF-SEC-04) | fertig |
| Installation per Skript und webbasierter Installer (NF-BED-03, NF-BED-05) | fertig, auf frischem Ubuntu 24.04 getestet |
| Let's-Encrypt-Zertifikat, NAT, Firewall (ufw) und fail2ban im Webinterface (NF-SEC-01, NF-SEC-05, NF-SEC-06, S-03) | fertig |
| SIP-Ports einstellbar (Einstellungen > Netzwerk): SIP über UDP/TCP (Standard 5060) und TLS (Standard 5061); gelten für Asterisk, Server-Firewall (ufw), fail2ban, Provisionierung der Tischtelefone und Smartphones, Zugangsdaten und Firewall-Prüfung | fertig, Konfiguration mit Unit-Tests geprüft |
| Generische Telefone und TLS für alle (Telefone): Hersteller „Generisch / andere Marke“ für jedes andere SIP-Telefon, ohne Provisionierung, mit Seite „Einrichtung“ (Server, Port, Verbindung, Zugangsdaten, SRTP, Codecs) zum Eintragen von Hand; beim 3CX-Import werden Telefone anderer Marken generisch übernommen. Verbindung aller oder markierter Telefone per Knopf bzw. Sammelaktion auf TLS (mit SRTP-Pflicht) oder zurück auf UDP/TCP, nur mit Zertifikat; angemeldete Telefone laden danach von selbst neu, Asterisk übernimmt die SRTP-Pflicht. Karte „Verschlüsselung (TLS)“ mit Anzahl der TLS-Telefone, Smartphones und Webclient. Quelle der Wahrheit bleibt `phones.transport` | fertig, mit Integrationstests geprüft; echte Fremd-Telefone stehen aus |
| Gesprächsverschlüsselung: SIP über TLS 1.2 nur mit ECDHE und AEAD (AES-GCM, ChaCha20-Poly1305). SRTP ist Pflicht für Smartphones und für Tischtelefone, deren Telefone alle über TLS laufen (Yealink, Snom, Grandstream werden passend provisioniert); Browser nutzen DTLS-SRTP. Ohne Zertifikat bleibt alles unverschlüsselt, weil SDES-Schlüssel sonst lesbar wären. Ende-zu-Ende (ZRTP) geht über eine Anlage nicht, weil Asterisk die Medien selbst verarbeitet (Aufnahme, Konferenz, Halten) | fertig, Konfiguration mit Unit-Tests geprüft, Linphone am echten Gerät steht aus |
| Firewall-Prüfung (Einstellungen > Firewall-Prüfung): öffentliche Adresse und NAT-Verhalten per STUN, DNS, Ports 80/443, SIP und SIP-TLS (die eingestellten Ports, Standard 5060/5061), RTP-Bereich und WebSocket von außen, SIP-ALG-Erkennung. Prüfungen von außen über eine Gegenstelle `bin/tx9-firewall-probe` auf einem fremden Rechner; ohne sie „nicht geprüft“ statt falschem OK | fertig, mit nachgestellten Diensten und Gegenstelle getestet |
| E-Mail-Versand (Einstellungen > E-Mail): eigener SMTP-Client mit STARTTLS/SSL und Anmeldung, Testnachricht mit Serverantwort, Warteschlange mit Wiederholungen. Sprachnachrichten als WAV-Anhang an die Adresse der Nebenstelle, verpasste Anrufe je Nebenstelle, Systembenachrichtigungen aus dem Ereignisprotokoll (fehlgeschlagene Sicherung, ablaufendes Zertifikat …) an die Administratoren | fertig, Sprachnachricht per E-Mail mit echtem Asterisk 20 getestet |
| Fax (Fax): Faxboxen mit Absenderkennung und Kopfzeile als Ziel eingehender Regeln oder mit interner Nummer, Empfang mit ReceiveFax (T.38, Rückfall auf G.711), Zustellung als PDF per E-Mail und im Webclient, Versand aus dem Webclient per PDF-Upload und per Mail-to-Fax, Faxjournal mit Status, Wiederholversuchen, erneut senden und abbrechen, Mitglieder je Box als Berechtigung, T.38 je SIP-Trunk. Details unter [Fax](#fax) | fertig; Senden und Empfangen über G.711 und T.38 mit echtem Asterisk 20 (Schleife über einen SIP-Trunk) getestet, echte Faxgeräte und Anbieter stehen aus |
| Knotenverbund (M-KNO, B-SW-01/02): mehrere TX9-Anlagen als Knoten mit eigenem Nummernbereich, gegenseitiges Finden und Melden der erreichbaren Nummern (Asterisk sieht Änderungen ohne Neuladen), Abgleich von Firmentelefonbuch, Funktionscodes und Sperrliste ohne Datenbank-Cluster, lokaler Weiterbetrieb bei Trennung und selbstständiges Wiederfinden, Ausweich-Knoten für Tischtelefone und Linphone. Details unter [Knotenverbund](#knotenverbund) | fertig, mit drei Knoten und zwei echten Asterisk 20 getestet; Ausweich-Einstellungen an echten Tischtelefonen stehen aus |
| Backup und Wiederherstellung (F-ADM-05): Export der ganzen Anlage inklusive Voicemails, Aufzeichnungen und Faxe, Zeitplan, Verschlüsselung, Cloud- und Netzwerkziele, Aufbewahrungsregeln je Tag/Woche/Monat (Server und je Ziel), automatische Prüfung jeder Sicherung, Wiederherstellung einzelner Bereiche mit Wiederherstellungsbericht | fertig |
| Umstieg von 3CX (Backup > Aus 3CX übernehmen): 3CX-v18-Sicherung (ZIP) hochladen oder mit `bin/tx9 import:3cx` einlesen, Vorschau mit Auswahl je Eintrag, Übernahme von Nebenstellen, Gruppen, Klingelgruppen (Paging als Durchsage-Gruppe), Warteschlangen, Sprachmenüs mit Ansagen, Mailbox-Begrüßungen, SIP-Trunks, Durchwahlen mit Ziel außerhalb der Geschäftszeiten, ausgehenden Regeln, Telefonen (Yealink, Snom, Grandstream) und Kontakten; Bericht über alles, was nicht übertragbar ist. Siehe [docs/import-3cx.md](docs/import-3cx.md) | fertig; mit einer echten 3CX-18-Sicherung geprüft, Sprachmenü-Tasten und Warteschlangen nur mit nachgebauten Daten |
| Zwei Designs zum Umschalten: klassisch (bisher) und modern (schwarze Kopfleiste, kräftige Schrift, kantige Flächen); Wahl je Konto über die Kopfleiste, Mein Konto oder das Statusmenü im Webclient, gilt für Admin-Webinterface, Webclient (hell/dunkel) und Anmeldung. Umgesetzt als Theme-Schicht `modern-*.css`, die nur unter `<html data-design="modern">` greift | fertig |
| Farbschemen ohne CSS (Einstellungen > Farben): fertige Schemen TX9 Türkis (passend zum Logo), Feldgrau, Oliv, Sand, Marine, Anthrazit, eigene Farben per Farbwähler mit Vorschau und Kontrastprüfung (WCAG AA); Nachtmodus je Browser (Mond in der Kopfleiste, Mein Konto, Statusmenü im Webclient) mit den Schemen TX9 Türkis Nacht, Nacht gedämpft, Marine Nacht und Nachtsicht Rotlicht. Gilt für Admin-Webinterface, Anmeldung und Webclient in beiden Designs; ausgeliefert als erzeugtes `/theme.css` | fertig |
| Mehrsprachigkeit (F-ADM-08): Deutsch und Englisch, weitere Sprachen per Sprachdatei | fertig für alle Seiten; Protokolle des Backup-Dienstes bleiben deutsch |

## Architektur

```mermaid
flowchart LR
    subgraph Browser
        A[Admin-Webinterface]
        W[Benutzer-Webclient /app<br/>inkl. WebRTC]
    end
    subgraph Server["Linux-Server (Debian/Ubuntu LTS)"]
        AP[Apache 2.4 + PHP 8.2+<br/>TX9]
        DB[(MariaDB<br/>Konfiguration, Benutzer, CDR)]
        AST[Asterisk 20 LTS<br/>SIP, RTP, Voicemail]
        CFG[/erzeugte Dateien<br/>/etc/asterisk/tx9/]
    end
    T[SIP-Provider]
    P[Tischtelefone, Apps]

    A -- HTTPS --> AP
    W -- HTTPS / WSS --> AP
    AP -- PDO --> DB
    AP -- schreibt --> CFG
    AP -- AMI: Status, Reload --> AST
    CFG -- "#include" --> AST
    AST -- CDR über ODBC --> DB
    AST -- SIP/RTP --> T
    P -- SIP/RTP --> AST
```

Die Aufteilung folgt RB-02 bis RB-04 des Lastenhefts:

- **Die Datenbank ist die einzige Quelle der Wahrheit.** Nebenstellen, Trunks und Durchwahlen liegen in MariaDB. Konfigurationsdateien für Asterisk werden im Regelbetrieb nicht von Hand bearbeitet.
- **Das Webinterface erzeugt daraus die Asterisk-Dateien** (`pjsip.conf`, `extensions.conf`, `voicemail.conf`) in `/etc/asterisk/tx9/` und stößt über AMI ein Reload an. Die feste Grundkonfiguration unter `deploy/asterisk/` bindet sie per `#include` ein.
- **Gespräche laufen nur über Asterisk.** Fällt Apache oder PHP aus, telefoniert die Anlage weiter (NF-VER-03).
- **Live-Status** (Registrierungen, laufende Gespräche) holt das Webinterface über die Schnittstelle `PbxEngine`. Bis die Asterisk-Anbindung steht, liefert `NullEngine` ehrlich „nicht verbunden“.

## Technische Entscheidungen

| Entscheidung | Begründung |
| --- | --- |
| **Asterisk** als SIP-Engine (statt FreeSWITCH) | In Ubuntu 24.04 LTS als Paket enthalten (Asterisk 20 LTS), AMI ist gut dokumentiert, `cdr_adaptive_odbc` schreibt Gesprächsdaten direkt in die Anwendungsdatenbank. Große Community im DACH-Raum. |
| **Erzeugte Konfigurationsdateien statt PJSIP Realtime** | Ursprünglich waren Realtime-Views geplant. Dateien haben im Test überzeugt: Asterisk telefoniert weiter, auch wenn die Datenbank ausfällt (NF-VER-03), die erzeugte Konfiguration ist mit `bin/tx9 asterisk:show` lesbar, der Generator ist eine reine Funktion und vollständig unit-getestet, und es braucht kein ODBC für die Konfiguration. Jeder Wert wird vor dem Schreiben geprüft, damit kein Name Optionen einschleusen kann. |
| **PHP 8.2+ ohne Framework**, Composer für Autoload, Entwicklungswerkzeuge und eine einzige Laufzeitbibliothek (`bacon/bacon-qr-code` für den QR-Code beim zweiten Faktor) | Möglichst wenige Abhängigkeiten, die gepflegt oder sicherheitsgeprüft werden müssen; leicht auf jedem LAMP-Server installierbar. Router, Session, CSRF und Templates sind klein und vollständig getestet. Wächst der Umfang stark, ist ein späterer Umstieg auf Symfony-Komponenten möglich. |
| **Eigene Tabellen statt Asterisk-Originaltabellen** | Das Schema bildet die Fachsicht ab (Nebenstelle, Trunk, Durchwahl). Ausnahme ist `cdr`, das bewusst dem Asterisk-Standard folgt. |
| **Eine Benutzertabelle für Admin und Webclient** | Rollen aus Lastenheft Abschnitt 3 (`system_admin`, `telephony_admin`, `supervisor`, `reception`, `user`). Nur die ersten drei dürfen ins Admin-Webinterface. |
| **Live-Aktualisierung per Abfrage alle 5 s** | Erfüllt F-UI-08 ohne zusätzlichen Dienst. Der Webclient fragt die Präsenz alle 2,5 s ab (ein gemeinsamer Zwischenspeicher hält die Last auf Asterisk konstant); ein eigener Echtzeitdienst (WebSocket + AMI, RB-05) kommt mit Chat und Konferenzen. |
| **Sicherheitsgrundlagen ab dem ersten Commit** | Nur vorbereitete SQL-Anweisungen, Ausgabe-Escaping in jedem Template, CSRF-Token für jedes Formular, strikte Content-Security-Policy, Session-Cookie `HttpOnly`/`SameSite=Strict`, Anmeldesperre nach 5 Fehlversuchen je Konto bzw. 20 je IP in 15 Minuten, Revisionsprotokoll (NF-SEC-03, -07, -08). Keine Standardpasswörter: Konten und SIP-Passwörter werden zufällig erzeugt (NF-SEC-02). |
| **Ausland und Mehrwert standardmäßig gesperrt** | Neue Nebenstellen dürfen höchstens Mobilnetz wählen (NF-SEC-05, Gebührenbetrug). |

## Benutzer-Webclient

![Benutzer-Webclient](docs/webclient.png)

Unter `https://<domain>/app` melden sich alle Benutzerkonten an, mit Benutzername, E-Mail oder Nebenstelle und dem eigenen Passwort, bei aktivem zweitem Faktor auch mit Code. Ausgeschaltet wird der Webclient mit der Einstellung `webclient_enabled`.

| Bereich | Umsetzung |
| --- | --- |
| Browser-Telefon | SIP über WebSocket (`wss://<domain>/ws`, Apache leitet an Asterisk weiter) mit SIP.js. Jede Nebenstelle hat dafür einen zweiten Endpunkt `<sip_username>-web` (WebRTC, DTLS-SRTP, Opus). Tischtelefon und Browser klingeln gleichzeitig. Annehmen, Ablehnen, Halten, Stumm, Tastatur (DTMF), Weiterverbinden direkt und mit Rückfrage, Dreierkonferenz. Alternativ „Anrufen über Tischtelefon“: das Telefon klingelt und wählt dann. Optionaler STUN-Server über die Einstellung `webrtc_stun_server`. |
| Präsenz | Status Verfügbar, Abwesend, Nicht stören, Mittagspause, Dienstreise, mit Nachricht und Ablaufzeit. Dazu der Telefonzustand aus den Hints von Asterisk (im Gespräch, klingelt, gehalten, nicht angemeldet). „Nicht stören“ gilt sofort auch für Anrufe aufs Tischtelefon; für die anderen Status lässt sich ein eigenes Umleitungsziel setzen. Asterisk liest beides ohne Neuladen aus seiner Datenbank. |
| Team | Kacheln mit Bild, Abteilung und Status, Favoriten, Gruppierung nach Abteilung, kompakte Ansicht, Suche über Personen und Kontakte, direkt wählen. |
| Anrufliste | Eigene Gespräche aus der CDR, verpasste Anrufe mit Zähler, Rückruf, als Kontakt speichern. |
| Kontakte | Firmentelefonbuch und eigenes persönliches Telefonbuch. Firmeneinträge anlegen, ändern und löschen dürfen Admin-Rollen und Konten mit dem Recht „Firmentelefonbuch bearbeiten“. |
| Voicemail | Nachrichten anhören, als gehört markieren, löschen. Die eigene Ansage nimmt man am Telefon über `*97` auf. |
| Warteschlangen | An- und Abmelden je Warteschlange; Agenten klingeln auf Tischtelefon und Browser. |
| Chat | Einzelchats zwischen zwei Konten und Gruppenchats mit Namen. Neuer Chat über „Neuer Chat“ oder die Sprechblase bei einer Person im Team. Ungelesen-Zähler je Chat und in der Navigation, Lesebestätigung (✓ zugestellt, ✓✓ gelesen; in Gruppen „gelesen von 2 von 3“), Präsenzpunkt und Status der Gegenseite, Anrufen direkt aus dem Chat. Gruppen umbenennen, Personen hinzufügen, verlassen; einzelne Chats stumm schalten. Benachrichtigung und kurzer Ton bei neuen Nachrichten, wenn der Chat nicht offen ist. Links sind anklickbar, Nachrichten bis 4000 Zeichen. Zustellung in Echtzeit per Long-Polling (`/app/api/chat/poll`), siehe unten. |
| Einstellungen | Umleitungen der eigenen Nebenstelle, Lautsprecher, Klingelton, Ton bei Chatnachrichten, helle/dunkle Darstellung, Desktop-Benachrichtigungen. |
| Smartphone | Läuft im normalen Browser (Chrome auf Android, Safari auf iOS) und lässt sich auf den Startbildschirm legen. Details unter [Webclient am Smartphone](#webclient-am-smartphone). |

Voraussetzungen, die `install.sh` einrichtet: `www-data` ist in der Gruppe `asterisk` (Voicemail lesen), der AMI-Benutzer hat zusätzlich die Rechte `agent`, `originate` und `user`.

**Chat in Echtzeit ohne eigenen Dienst:** Jeder offene Webclient hält eine Anfrage an `/app/api/chat/poll` offen, bis eine neue Nachricht oder ein neuer Gelesen-Stand da ist, höchstens 25 Sekunden (Long-Polling). Die Session wird vorher freigegeben, damit andere Anfragen nicht warten. Jede offene Anfrage belegt einen Apache-Prozess; bei mehr als etwa 100 gleichzeitig offenen Webclients `MaxRequestWorkers` erhöhen oder die Wartezeit in `config.php` mit `'webclient' => ['chat_poll_seconds' => 10]` verkürzen (0 = der Client fragt alle zwei Sekunden). Der Verlauf liegt in der Datenbank (Tabellen `chat_*`) und ist Teil der Sicherung. Am Smartphone kommen Chatnachrichten wie Anrufe nur an, solange der Webclient läuft (keine Push-Benachrichtigungen).

### Webclient am Smartphone

![Webclient am Smartphone: Team, eingehender Anruf, Gespräch](docs/webclient-mobil.png)

Bis zur eigenen App telefoniert man mit dem Webclient im normalen Smartphone-Browser: Chrome auf Android, Safari (oder jeder andere Browser) auf iOS ab Version 15.

**Was angepasst ist:** Bis 640 px Breite liegt die Navigation als Leiste unten (bis 480 px nur mit Symbolen, der Titel steht oben), das Telefon öffnet als Vollbild, eingehende Anrufe zeigen große Knöpfe für Annehmen und Ablehnen. Auf Touch-Geräten sind alle Bedienflächen mindestens 44 px groß, Eingabefelder haben 16 px Schrift (sonst zoomt iOS hinein), das Wählfeld öffnet keine Bildschirmtastatur und „0“ lange gedrückt ergibt „+“. Notch und Home-Leiste werden freigehalten. Dialoge öffnen als Blatt von unten.

**Ton und Mikrofon:** Der Browser fragt beim ersten Anruf nach dem Mikrofon. Das klappt nur über HTTPS (Let's-Encrypt-Zertifikat unter Einstellungen > Zertifikat); ohne HTTPS zeigt der Webclient einen Hinweis. Klingelton und Gesprächston schaltet der Browser erst nach dem ersten Tippen auf die Seite frei. Sollte der Browser den Gesprächston trotzdem blockieren, erscheint im Gespräch der Knopf „Ton einschalten“. Auf iOS 17 und neuer meldet der Webclient eine Telefon-Audiositzung an (`navigator.audioSession`), damit Mikrofon und Lautsprecher zusammen laufen. Ob der Ton aus Hörmuschel oder Lautsprecher kommt, entscheidet das Smartphone; eine Auswahl des Lautsprechers gibt es nur in Chrome auf Android und am Desktop. Android vibriert beim Klingeln.

**Bildschirm und Hintergrund:** Während eines Gesprächs hält der Webclient den Bildschirm an (Wake Lock), weil Smartphones den Browser beim Sperren anhalten und das Gespräch sonst abbricht. Kehrt man zur Seite zurück, meldet sich das Browser-Telefon sofort neu an.

**Eingehende Anrufe – Einschränkung:** Es gibt keine Push-Benachrichtigungen. Anrufe kommen im Browser nur an, solange der Webclient geöffnet ist und im Vordergrund läuft. Wechselt man in eine andere App oder sperrt den Bildschirm, trennt das Smartphone nach kurzer Zeit die Verbindung (iOS sofort, Android nach wenigen Minuten). Für unterwegs gilt deshalb:

- Den Webclient auf den Startbildschirm legen (Android: Menü > „App installieren“; iOS: Teilen > „Zum Home-Bildschirm“). Er startet dann ohne Browserleiste wie eine App.
- Android-Chrome zeigt eingehende Anrufe als Benachrichtigung mit „Annehmen“ und „Ablehnen“, solange der Browser im Hintergrund noch läuft (über einen Service Worker, `/webclient-sw.js`). iOS zeigt Benachrichtigungen nur für die auf den Home-Bildschirm gelegte Web-App (ab iOS 16.4).
- Für verlässliche Erreichbarkeit eine Umleitung aufs Handy setzen (Einstellungen > „Bei Nichtmelden an“ oder „Wenn kein Gerät angemeldet ist, an“) oder eine SIP-App nutzen. Zuverlässig im Hintergrund klingeln kann erst die eigene App mit Push.

Getestet mit Playwright in den Ansichten iPhone 13, Galaxy S8, iPhone quer und Desktop (Layout, Wählen, Annehmen, Auflegen); auf echten Geräten mit Asterisk steht der Test noch aus.

Nächste Ausbaustufen: Echtzeitdienst über WebSocket, Dateien im Chat, Audio- und Videokonferenzen bis 12 Personen (Jitsi Meet für Video, ConfBridge für Audio). Eine eigene Mobil-App ist noch offen.

## Videokonferenzen (Jitsi Meet)

Video-Meetings bis 12 Personen laufen über [Jitsi Meet](https://jitsi.org/jitsi-meet/), das `install.sh` auf demselben Server mitinstalliert. Einwahl per Telefon und reine Telefonkonferenzen bleiben bei Asterisk.

- **Webclient > Meet:** Meetings anlegen oder sofort starten, beitreten (Jitsi läuft eingebettet im Webclient weiter, auch beim Wechsel in andere Ansichten), Einladungslink kopieren, Link erneuern, löschen.
- **Gäste** öffnen den Einladungslink `https://<tx9>/meet/<code>`, geben ihren Namen ein und sind im Meeting, ohne Konto. Wer mit einem TX9-Konto angemeldet ist, kommt über denselben Link als Moderator hinein.
- **Zugang nur mit Token:** Jitsi ist auf Token-Anmeldung (`jitsi-meet-tokens`) gestellt. TX9 stellt für jeden Beitritt ein HS256-Token aus, das nur für den einen Raum gilt (`Tx9\Meet\MeetingToken`). Konten sind Moderatoren, Gäste nicht. Aufnahme, Streaming und Wählen nach außen sind im Token abgeschaltet.
- **Firmenlogo:** Jitsi zeigt dasselbe Logo wie Webinterface und Webclient (Einstellungen > Logo und Kopfleiste). TX9 liefert es per dynamischem Branding (`/meet/branding`); läuft Jitsi auf demselben Server, holt Jitsi Logo und Branding über `127.0.0.1`, ganz ohne zusätzliche Einstellung. Die Gastseite und der eingebettete Raum zeigen das Logo zusätzlich in der Kopfzeile.
- **Einstellungen > Videokonferenzen** (Systemadministratoren): an/aus, Adresse des Jitsi-Servers, Teilnehmer je Meeting (Standard 12), Gäste erlaubt, Logo an/aus, App-ID und Token-Geheimnis (verschlüsselt mit `app_key` gespeichert, nie im Protokoll), Medien-Port der Videobridge. Beim Speichern trägt `tx9-system jitsi-apply` die Werte in Prosody (Token-Pflicht, `muc_max_occupants`), Videobridge (Port) und die Jitsi-Oberfläche ein und öffnet den Port in der Server-Firewall, wenn TX9 sie verwaltet. Alle Änderungen stehen in markierten Abschnitten („TX9 begin/end“), der Rest der Jitsi-Konfiguration bleibt unberührt.

Installation: `install.sh` fragt nach einem eigenen Namen für Jitsi (z. B. `meet.firma.at`, braucht einen DNS-Eintrag auf den Server). Ohne Rückfrage: `sudo TX9_JITSI=meet.firma.at ./install.sh` bzw. `--no-jitsi`. Jitsi richtet sich als zweite Apache-Site ein (kein nginx), zunächst mit selbst signiertem Zertifikat; **Einstellungen > Zertifikat** holt danach ein Let's-Encrypt-Zertifikat für beide Namen und setzt es auch bei Jitsi ein. Zusätzlich weiterzuleiten: UDP 20500 (Medien der Videobridge, liegt bewusst außerhalb des RTP-Bereichs von Asterisk). Ein eigener Jitsi-Server geht ebenso: dort `jitsi-meet-tokens` mit derselben App-ID und demselben Geheimnis einrichten und in der `config.js` `dynamicBrandingUrl: 'https://<tx9>/meet/branding'` setzen.

## Zwei-Faktor-Anmeldung

Unter **Einstellungen → Sicherheit** legt ein Systemadministrator fest, wie der zweite Faktor gilt:

| Modus | Wirkung |
| --- | --- |
| Aus | Nur Passwort. Eingerichtete Faktoren bleiben gespeichert und gelten wieder, sobald der Modus geändert wird. |
| Freiwillig | Jedes Konto richtet den zweiten Faktor unter **Mein Konto** selbst ein oder schaltet ihn ab. |
| Pflicht für Admin-Rollen (Standard) | Admin-Konten müssen ihn bei der nächsten Anmeldung einrichten und können ihn nicht abschalten. |

Verwendet wird TOTP nach RFC 6238 (jede Authenticator-App). Das Geheimnis liegt mit dem `app_key` verschlüsselt in der Datenbank, der QR-Code wird auf dem Server erzeugt. Für den Notfall gibt es zehn Einmal-Wiederherstellungscodes. Abschalten und neue Codes erfordern das Passwort; jede Änderung landet im Revisionsprotokoll.

## Telefonie (Asterisk)

| Funktion | Umsetzung |
| --- | --- |
| Interne Gespräche (F-TEL-01) | Kurzwahl der Nebenstelle; jede Nebenstelle darf bis zu drei Geräte gleichzeitig registrieren (Tischtelefon, Browser, App). |
| Externe Gespräche (F-TEL-02, F-TEL-08) | Amtsholung `0` (Einstellung `outbound_prefix`), danach Einordnung in Inland, Mobil, Ausland, Mehrwert. Jede Nebenstelle hat eine Berechtigungsstufe; neue Nebenstellen dürfen höchstens ins Mobilnetz. Trunks werden nach Priorität gewählt, bei technischem Fehler der nächste (Ausfallroute, S-01). |
| Notruf (F-TEL-07) | 112, 122, 133, 144 usw. mit und ohne Amtsholung, unabhängig von der Berechtigung, über den als Notruf-Trunk markierten Trunk zuerst. Die Anrufer-ID wird nie unterdrückt. |
| Durchwahlen (F-TEL-03) | Eingehende Nummer in allen drei üblichen Schreibweisen (`+4312…`, `4312…`, `012…`) auf Nebenstelle oder Mailbox; unbekannte Nummern werden abgewiesen. |
| Umleitungen, Nicht stören (F-TEL-05) | Sofort, bei besetzt, bei Nichtmelden, bei Nichterreichbarkeit. Umleitungen nach außen wählen mit der Berechtigung des Umleitenden. Zusätzlich am Telefon per Funktionscode ein- und ausschaltbar. |
| Voicemail (F-VM-01) | Mailbox je Nebenstelle mit PIN, eigene Mailbox über `*97` (Funktionscode, einstellbar). |
| Gebührenbetrug (NF-SEC-05) | Obergrenze gleichzeitiger externer Gespräche (`max_concurrent_calls`), Ausland und Mehrwert standardmäßig gesperrt, zentrale Anrufbeschränkungen (Länder, Mehrwert, Satellit, eigene Präfixe) mit Ausnahmen je Nebenstelle oder Gruppe. |
| Gesprächsdatensätze (F-REP-01) | Asterisk schreibt jede Verbindung über ODBC in die Tabelle `cdr`. |

Geprüft mit SIP-Testclients (SIPp) gegen Asterisk 20.6: Registrierung, interner Anruf mit Voicemail, Mobilfunk über Trunk mit Anrufer-ID, Sperre von Ausland, Mehrwert und Festnetz je Berechtigung, Notruf aus einer Nebenstelle ohne Amtsberechtigung, eingehende Durchwahl in zwei Schreibweisen, unbekannte Durchwahl, CDR-Einträge.

### Funktionscodes

Unter **Einstellungen → Funktionscodes** stehen alle Kennziffern mit Standardwert und Kurzanleitung. Systemadministratoren können sie ändern; beim Speichern wird der Wählplan neu erzeugt, und auch die Provisionierung der Telefone (Mailbox-Taste) und die Hinweise im Webinterface verwenden ab dann die neuen Codes. Ein Code beginnt mit `*` oder `#`, hat 2 bis 6 Zeichen und darf nicht der Anfang eines anderen Codes sein.

| Funktion | Standard |
| --- | --- |
| Eigene Mailbox abhören | `*97` |
| Heranholen (Gruppe) | `*8` |
| Heranholen von Nebenstelle | `**` + Nebenstelle |
| Nicht stören ein / aus | `*78` / `*79` |
| Rufumleitung sofort ein / aus | `*72` + Ziel / `*73` |
| Ansage aufnehmen | `*77`, `*77` + Nr. |
| Warteschlange anmelden / abmelden | `*45` / `*46` + Nummer der Warteschlange |
| Tag/Nacht umschalten | `*28` + Nummer der Geschäftszeiten |
| Follow Me aus / wieder ein | `*21` |
| Mithören / Flüstern / Aufschalten | `*90` / `*91` / `*92` + Nebenstelle |

„Nicht stören“ und „Rufumleitung“ per Code liegen in der Asterisk-Datenbank und wirken zusätzlich zu den Einstellungen der Nebenstelle im Webinterface.

Kommen nach einem Update neue Codes dazu und ist ihr Standardwert schon durch einen selbst eingestellten Code belegt, bekommen nur die neuen Codes einen freien Wert; die eigenen Codes bleiben.

### Codecs

Unter Einstellungen > Codecs gibt es eine Standardliste und je Gerätetyp eine
eigene Auswahl: Tischtelefone, Smartphone-App (per QR-Code verbunden) und
Webclient. Je Nebenstelle lassen sich Tischtelefon und Smartphone zusätzlich
abweichend einstellen (Nebenstelle > Codecs, z. B. `g729,alaw`). Die
Reihenfolge ist die Priorität; sie steht so in `pjsip.conf` und geht über die
Provisionierung an Yealink, Snom, Grandstream und Linphone. Trunks behalten
ihre eigene Liste je Trunk.

Der Webclient (WebRTC) bekommt nur Opus, G.722 und G.711, G.711 bleibt dort
immer als Rückfall. Die Seite zeigt, welche Codecs Asterisk umkodieren kann
(geladene `codec_*`-Module) und wo zwischen Gerätetypen und Trunks voraussichtlich
umkodiert wird.

**G.729:** Die Patente sind abgelaufen, das Modul `codec_g729` gehört aber nicht
zu den Asterisk-Paketen. `sudo bash /opt/tx9/bin/tx9-install-g729` (oder
`install.sh --g729`) baut es aus [asterisk-g72x](https://github.com/arkadijs/asterisk-g72x)
mit der freien Bibliothek bcg729 aus dem Paketarchiv. War es installiert, baut
`install.sh` es bei jedem Update neu. Ohne das Modul geht G.729 nur durch, wenn
beide Seiten G.729 sprechen; deshalb sollte G.711 in jeder Liste als Rückfall
stehen.

### Mithören, Flüstern, Aufschalten

Unter **Nebenstellen → bearbeiten → „Mithören, Flüstern, Aufschalten“** bekommt die Nebenstelle einer Teamleitung eine Stufe (nur mithören, zusätzlich flüstern, zusätzlich aufschalten) und die Nebenstellen, bei denen sie das darf: alle, einzelne Nebenstellen oder alle Mitglieder bestimmter Gruppen. Nebenstellen mit „Diese Nebenstelle darf niemand mithören“ (z. B. Betriebsrat) sind immer ausgenommen.

- Mithören (`*90` + Nebenstelle): still, niemand hört die Teamleitung.
- Flüstern (`*91` + Nebenstelle): nur die Nebenstelle hört die Teamleitung, der Gesprächspartner nicht (Coaching).
- Aufschalten (`*92` + Nebenstelle): beide Seiten hören die Teamleitung.

Die Berechtigung prüft der Wählplan selbst (Stufe als Endpunkt-Variable, erlaubte Ziele als eigener Kontext je Teamleitung), egal ob vom Tischtelefon oder aus dem Webclient gewählt. Im Webclient zeigt die Team-Ansicht bei Kolleginnen und Kollegen, die gerade telefonieren, einen Kopfhörer-Knopf mit den erlaubten Stufen. Mithören ist datenschutzrechtlich heikel: Mitarbeitende und ggf. Betriebsrat vorher informieren.

### Follow Me

Unter **Nebenstellen → bearbeiten → „Follow Me“** oder im Webclient unter **Einstellungen** trägt man bis zu sechs Ziele mit eigener Klingeldauer ein: interne Nebenstellen oder externe Nummern (mit Amtsholung oder als `+43…`). Zuerst klingeln immer die eigenen Geräte; danach die Ziele der Reihe nach, oder alles gleichzeitig. Interne Ziele klingeln direkt auf ihren Geräten (ohne deren Umleitung oder Mailbox). Externe Ziele wählen mit der Berechtigung und Rufnummer der Nebenstelle; mit „Externe Ziele nehmen mit Taste 1 an“ muss der Angerufene 1 drücken, sonst klingelt es beim nächsten Ziel weiter, damit keine Handy-Mailbox den Anruf annimmt. Nimmt niemand ab, gilt wie sonst „Bei Nichtmelden“ bzw. die Mailbox. „Sofort umleiten“ und „Nicht stören“ haben Vorrang. Mit `*21` schaltet man Follow Me am Telefon vorübergehend aus und wieder ein; Speichern im Webclient schaltet es wieder ein.

```bash
bin/tx9 asterisk:show extensions.conf   # erzeugte Datei ansehen
bin/tx9 asterisk:apply                  # schreiben und Asterisk neu laden (nur bei Änderungen)
```

## Ansagen aufnehmen und verwenden

Alle Ansagen liegen in einer Bibliothek unter **Sprachmenü (IVR) → Ansagen und Wartemusik**. Die Nr. in der Liste braucht man für die Aufnahme per Telefon.

| Weg | So geht's |
| --- | --- |
| Datei hochladen | „Neu anlegen“, Namen vergeben, WAV, MP3, OGG oder FLAC wählen (höchstens 15 MB). sox wandelt in 8 kHz, 16 bit, mono um. |
| Im Browser aufnehmen | „Neu anlegen“, „Aufnahme starten“, sprechen, „Aufnahme beenden“, anhören, „Speichern“. Braucht Mikrofon und HTTPS; der Browser liefert schon das Telefonformat. |
| Per Telefon | Zuerst unter **Nebenstellen → bearbeiten → „Ansagen per Telefon aufnehmen“** freischalten. Dann `*77` wählen (Funktionscode, einstellbar), nach dem Piepton sprechen, mit `#` beenden. Die Aufnahme wird vorgespielt: `1` oder Auflegen speichert, `2` nimmt neu auf. `*77` + Nr. (z. B. `*775`) ersetzt die Ansage Nr. 5. Neue Aufnahmen übernimmt TX9 jede Minute per Cron (`bin/tx9 prompts:import`) oder sofort über „Jetzt übernehmen“. |

Verwendung:

| Wo | Feld |
| --- | --- |
| Sprachmenü (IVR) | Ansage; jede Taste kann auch auf „Ansage, dann auflegen“ zeigen |
| Eingehende Regeln | Begrüßung (vor dem Ziel) und Ansage außerhalb der Geschäftszeiten (gilt auch im Nachtmodus der Tag/Nacht-Umschaltung) |
| Klingelgruppen | Ansage vor dem Klingeln |
| Warteschlangen | Begrüßung beim Eintritt, wiederkehrende Ansage mit Intervall, Wartemusik |
| Jedes Ziel (Überlauf, Taste, Nachtziel) | „Ansage, dann auflegen“, z. B. für Öffnungszeiten |
| Aufzeichnungen | Hinweis vor der Aufzeichnung |

Eine Ansage, die noch verwendet wird, lässt sich nicht löschen.

## Benutzerkonten

Unter **Benutzerkonten** legt ein Systemadministrator Konten an: Benutzername, E-Mail, Rolle, Passwort (mindestens 10 Zeichen), zugeordnete Nebenstelle und das Profil mit Bild (JPEG, PNG, GIF, WebP; wird auf 256 × 256 Pixel zugeschnitten und ohne Metadaten gespeichert), Vor- und Nachname, Firma, Abteilung, Position, Standort, Telefon geschäftlich und mobil. Dieselben Konten melden sich am Benutzer-Webclient an; `Tx9\Auth\UserProfile` liefert die Profildaten ohne Passwort und zweiten Faktor. Mit **Firmentelefonbuch bearbeiten** darf ein Konto ohne Admin-Rolle im Webclient Einträge im Firmentelefonbuch anlegen, ändern und löschen (jede Änderung steht im Revisionsprotokoll). Das eigene Konto und der letzte aktive Systemadministrator können nicht gelöscht, deaktiviert oder herabgestuft werden.

## Telefonbuch

Firmentelefonbuch und persönliche Telefonbücher liegen gemeinsam in `contacts` (`owner_user_id` leer = Firma). Das Firmentelefonbuch pflegen Admin-Rollen unter **Kontakte** (auch per CSV) und Konten mit dem Recht **Firmentelefonbuch bearbeiten** im Webclient; das persönliche Telefonbuch pflegt jede Person im Webclient selbst. Firmeneinträge zeigen die Telefone auch als Namen bei eingehenden Anrufen an.

Tischtelefone bekommen bei der Provisionierung beide Telefonbücher. „Persönlich“ sind die Kontakte des Kontos, dem die Nebenstelle des Telefons zugeordnet ist.

| Hersteller | Firmentelefonbuch | Persönliches Telefonbuch |
| --- | --- | --- |
| Yealink | Fernes Telefonbuch „TX9“ (`phonebook-yealink.xml`) | zweites fernes Telefonbuch „Persönlich“ (`phonebook-yealink-<mac>.xml`) |
| Snom | gemeinsam in `phonebook-snom-<mac>.xml` (Snom kennt nur ein Telefonbuch) | |
| Grandstream | gemeinsam in `pb-<mac>/phonebook.xml` (Phonebook-XML-Download, P331) | |

Webclient und spätere App lesen und schreiben über dieselbe Schnittstelle: `GET /app/api/contacts?book=all|company|personal&q=…` liefert je Eintrag `personal` und `editable`, `POST /app/api/contacts/save` (mit `book=company` für einen neuen Firmeneintrag) und `POST /app/api/contacts/delete`. `GET /app/api/bootstrap` meldet unter `user.can_edit_phonebook`, ob das Konto das Firmentelefonbuch ändern darf.

### Auto-Provisioning der Tischtelefone

Jedes Telefon holt seine Konfiguration unter `https://<host>/provision/` mit **eigenem Zugang** (HTTP Basic: Benutzername ist die MAC-Adresse, das Passwort erzeugt TX9). Damit bekommt es nur seine eigene Konfiguration, sein persönliches Telefonbuch und das Firmentelefonbuch; Abrufe fremder Dateien werden abgelehnt und im Ereignisprotokoll vermerkt.

Neue Telefone kommen auf zwei Wegen zu ihrem Zugang (**Telefone → Provisionierung**):

- **Hersteller-Dienst (Zero-Touch):** Mit hinterlegtem API-Zugang trägt TX9 jedes angelegte Telefon beim Dienst des Herstellers ein. Yealink YMCS/RPS bekommt Adresse und Zugang je Telefon, Snom SRAPS die Einstellung `setting_server` mit Zugang. Grandstream GDMS bekommt das Gerät mit Seriennummer in den Standort; den Konfigurationsserver setzt man in GDMS einmal im Standort auf die Adresse mit Erstzugang.
- **Erstzugang:** der gemeinsame Zugang für DHCP-Option 66 oder die Eingabe am Telefon. Er gilt nur, solange er geöffnet ist (24 Stunden, verlängerbar), und nur für angelegte Telefone, die sich noch nie mit eigenem Zugang gemeldet haben. Die ausgelieferte Konfiguration enthält den eigenen Zugang (Yealink `static.auto_provision.server.*`, Snom `setting_server`, Grandstream P237/P1360/P1361), danach wechselt das Telefon von selbst. Bestehende Anlagen öffnen ihn nach dem Update für 14 Tage, damit bereits eingerichtete Telefone umsteigen.

Telefone, die eine Konfiguration abrufen wollen, aber nicht angelegt sind, erscheinen unter **Telefone** als „Unbekannte Telefone“ mit Hersteller, Modell (aus der Kennung) und Adresse und lassen sich mit einem Klick übernehmen. **Konfiguration neu laden** und **Telefon neu starten** schicken ein SIP NOTIFY `check-sync` an das angemeldete Telefon (auch für alle Telefone auf einmal). Ein unter Provisionierung eingetragenes Passwort setzt TX9 auf allen Telefonen für die Weboberfläche (Benutzer `admin`).

## Fax

Faxe laufen über `res_fax` mit spandsp (im Paket `asterisk-modules`). Verwaltung unter **Fax** mit den Reitern Faxboxen, Faxjournal und Einstellungen; im Webclient gibt es den Bereich **Fax**.

| Teil | Umsetzung |
| --- | --- |
| Faxbox | Name, optionale interne Nummer (z. B. Faxgerät am Analogadapter), Absenderkennung (CSID/TSI), Kopfzeile, E-Mail-Empfänger, Rufnummer und Berechtigungsstufe beim Senden, Senderecht. Mitglieder sind Nebenstellen: Ihre Konten sehen die Faxe der Box im Webclient und dürfen (wenn erlaubt) daraus senden. |
| Empfang | Eine eingehende Regel bekommt als Ziel „Faxbox“. Asterisk nimmt mit `ReceiveFax` an; bietet der Trunk T.38 an, läuft das Fax über UDPTL, sonst als Audio über G.711 (Option `f`). Das TIFF liegt in `/var/spool/asterisk/tx9-fax/in`, daneben eine Ergebnisdatei. `bin/tx9 fax:run` (minütlich per Cron) wandelt es mit `tiff2pdf` in ein PDF im Faxarchiv `/var/lib/tx9/fax`, trägt es ins Faxjournal ein und mailt es an die Adressen der Box (und auf Wunsch an die Mitglieder). Im Webclient zählt ein Abzeichen die ungelesenen Faxe. |
| Versand | Im Webclient PDF hochladen (höchstens 20 MB, 100 Seiten) und Nummer eingeben. Ghostscript rechnet es auf A4 in Feinauflösung (TIFF G4, 204×196 dpi) um; das Archiv bekommt genau das gesendete Dokument als PDF. `fax:run` startet den Anruf per AMI über `Local/<auftrag>-<nummer>@tx9-faxdial-<box>`: Der Anruf geht wie bei einer Nebenstelle durch die ausgehenden Regeln, Berechtigungen, Sperren und Trunks; nach der Annahme sendet `SendFax` aus `tx9-faxout-<box>`. Höchstens „Gleichzeitige Sendungen“ laufen parallel. |
| Wiederholung | Bei besetzt, keiner Annahme, Abbruch oder Übertragungsfehler plant der Dienst einen neuen Versuch nach der eingestellten Zeit (Standard 3 Versuche im Abstand von 10 Minuten). Danach steht das Fax als fehlgeschlagen im Journal, mit Grund; Ereignis TX9-7103. Fehlgeschlagene oder abgebrochene Faxe lassen sich im Journal und im Webclient erneut senden. |
| Mail-to-Fax | Optional (Fax > Einstellungen). Der Mailserver übergibt E-Mails an `<faxnummer>@<faxdomain>` an `bin/tx9 fax:mail <empfänger>`; die PDF-Anhänge gehen als ein Fax hinaus. Absender muss ein Konto sein, dessen Nebenstelle Mitglied einer Box mit Senderecht ist; `[Name der Box]` im Betreff wählt die Box. Empfohlen: Kennwort im Betreff. Der Absender bekommt einen Sendebericht per E-Mail. |
| T.38 | Je SIP-Trunk unter **SIP-Trunks** (`t38_udptl`, Redundanz, NAT). Ohne T.38 muss A-law oder µ-law unter den Codecs stehen. ECM und höchste Rate unter Fax > Einstellungen. |
| Aufbewahrung | Standard 365 Tage, danach löscht `fax:run` Eintrag und PDF; 0 = behalten. |

Mail-to-Fax mit Postfix, z. B. für `fax.example.at` (nur aus dem eigenen Netz annehmen):

```
# /etc/postfix/master.cf
tx9fax   unix  -       n       n       -       2       pipe
  flags=R user=www-data argv=/usr/bin/php /opt/tx9/bin/tx9 fax:mail ${recipient}
# /etc/postfix/transport (danach postmap)
fax.example.at   tx9fax:
```

Von der Kommandozeile: `bin/tx9 fax:send <box-id> <nummer> <pdf>…` stellt ein Fax in die Warteschlange.

## Knotenverbund

Mehrere TX9-Anlagen arbeiten als Verbund (Lastenheft M-KNO, Ausfallsicherheit B-SW-01/02). Jeder Knoten ist eine vollständige Telefonanlage mit eigener Datenbank und eigenem Nummernbereich; es gibt keinen Datenbank-Cluster und keinen zentralen Server. Einstellungen unter **Knotenverbund** (nur Systemadministratoren), Testanleitung in [docs/knotenverbund-test.md](docs/knotenverbund-test.md).

| Teil | Umsetzung |
| --- | --- |
| Finden | Ein Nachbar wird unter **Standortverbindungen** mit „TX9-Knoten im Verbund“ eingetragen; eine Richtung reicht. Die Knoten melden sich alle 10 Sekunden (einstellbar) per HTTPS `POST /mesh/v1/hello` und geben dabei weiter, welche Knoten sie über welchen Weg erreichen (Pfadvektor, höchstens 8 Sprünge, Kosten je Verbindung). So finden sich auch Knoten, die keine direkte Verbindung haben. |
| Sicherheit | Alle Meldungen sind mit dem gemeinsamen Verbundschlüssel verschlüsselt und signiert (libsodium secretbox), mit Zeitfenster von 5 Minuten und Schutz gegen Wiederholung. Das SIP-Passwort zwischen den Knoten wird aus demselben Schlüssel abgeleitet. |
| Wege in Asterisk | Der Dienst schreibt je Nummernbereich den nächsten Knoten in die Asterisk-Datenbank (Familie `tx9route`, per AMI). Der Wählplan `tx9-mesh` sucht den längsten passenden Bereich und wählt über den SIP-Endpunkt `tx9-node-<kennung>`; ein Kopffeld `X-TX9-Hops` verhindert Schleifen. Neue oder weggefallene Knoten brauchen kein Neuladen; nur neue direkte SIP-Verbindungen erzeugen die Konfiguration einmal neu. |
| Ausfall | Ein Knoten gilt als nicht erreichbar, wenn er 30 Sekunden (einstellbar) nicht antwortet oder sein SIP-Endpunkt nicht mehr erreichbar ist (qualify). Anrufe dorthin hören sofort eine Ansage (wählbar) statt zu warten. Interne Gespräche und die eigenen Trunks laufen auf jedem Knoten weiter. Kommen die Knoten wieder zusammen, gelten die Wege ohne Eingriff wieder. Ereignisse TX9-7001 (erreichbar), TX9-7002 (nicht erreichbar), TX9-7003 (Konflikt), TX9-7004 (abgeglichen), TX9-7006 (Asterisk nicht erreichbar). |
| Gemeinsame Daten | Firmentelefonbuch, Funktionscodes und Sperrliste (je abwählbar). Jede Änderung bekommt Zeitstempel und Ursprungsknoten; Knoten vergleichen eine Prüfsumme und holen bei Abweichung die neueren Einträge (`POST /mesh/v1/pull`). Nach einer Trennung gilt je Eintrag die jüngste Änderung; wurde ein Eintrag auf beiden Seiten geändert, steht das im Ereignisprotokoll. |
| Ausweich-Knoten | Je Knoten wählbar. Er bekommt die Zugangsdaten der Tischtelefone und Smartphones dieses Knotens und legt dafür Gast-Endpunkte an. Tischtelefone bekommen ihn als zweiten SIP-Server (Yealink Server 2 mit Fallback, Snom Identität 2 als Failover, Grandstream zweiter Proxy), Linphone im QR-Code als zweites Konto. Fällt der Knoten aus, melden sich die Geräte beim Ausweich-Knoten an; der meldet ihre Nummern dann selbst im Verbund, bis der Ursprungsknoten zurück ist. Notrufe gehen über die Trunks des Ausweich-Knotens. |
| Dienst | `bin/tx9 mesh:run` startet minütlich per Cron (`/etc/cron.d/tx9-telephony`) und läuft fast eine Minute; Protokoll `/var/log/tx9-mesh.log`. `bin/tx9 mesh:status` zeigt die Knoten. |

Grenzen: Gruppen, Nebenstellen und Trunks bleiben je Knoten. Als Zeitpunkt einer Änderung gilt der Moment, in dem der Dienst sie bemerkt. Linphone wählt ausgehend über das Standardkonto. Die Knoten brauchen verschiedene IP-Adressen und Uhren, die höchstens 5 Minuten auseinanderliegen.

## Empfang und Weckrufe

Ansicht **Empfang** im Webclient (Rolle „Empfang / Vermittlung“, dazu System- und Telefonie-Admins): Vermittlungsplatz mit allen Nebenstellen, Durchstellen, Rückfrage, Parken und Heranholen per Klick sowie Weckrufe. Anleitung und Ablauf in [docs/empfang-weckrufe.md](docs/empfang-weckrufe.md).

| Teil | Umsetzung |
| --- | --- |
| Dienst | `bin/tx9 wakeup:run` startet minütlich per Cron (`/etc/cron.d/tx9-telephony`), ruft fällige Weckrufe an und wertet Bestätigung (Taste 1), Schlummern (Taste 2) und Wiederholungen aus; Protokoll `/var/log/tx9-telephony.log`. `install.sh` richtet den Job ein, auch beim Update. Von Hand: `* * * * * www-data /usr/bin/php /opt/tx9/bin/tx9 wakeup:run >>/var/log/tx9-telephony.log 2>&1` |
| Prüfen | **Einstellungen > Weckrufe** zeigt, ob der Dienst läuft und wann zuletzt. Steht er länger als 3 Minuten, sieht auch der Empfang einen roten Hinweis. |

## Backup und Wiederherstellung

Unter **Backup und Wiederherstellung** (nur Systemadministratoren) wird die ganze Anlage als ein Archiv gesichert, heruntergeladen, auf einen anderen Server übertragen und wieder eingespielt.

| Inhalt der Sicherung | Beim Einspielen |
| --- | --- |
| Datenbank: Benutzer, Nebenstellen, Trunks, Durchwahlen, Einstellungen, Revisions- und Ereignisprotokoll, Anrufliste (abwählbar) | ersetzt; danach Schema-Update, falls die Sicherung älter ist |
| Voicemails und Mailbox-Ansagen, Gesprächsaufzeichnungen, Faxarchiv (je abwählbar) | ersetzt, auf Wunsch nur einzelne Bereiche |
| `/etc/asterisk` (Grund- und erzeugte Konfiguration), `/etc/tx9` (Zertifikat) | nicht zurückgespielt: die Grundkonfiguration enthält die Zugangsdaten dieses Servers, die erzeugten Dateien entstehen neu aus der Datenbank |
| `app_key` | zweite Faktoren und gespeicherte Passwörter werden auf den Schlüssel dieses Servers umgeschlüsselt; Wiederherstellungscodes müssen neu erzeugt werden |

- **Zeitplan:** täglich oder wöchentlich zu einer Uhrzeit (Zeitzone des Servers). War der Server zur geplanten Zeit aus, wird die Sicherung einmal nachgeholt.
- **Aufbewahrung** (Großvater-Vater-Sohn), auf dem Server und je Speicherziel einzeln: die neuesten *n* Sicherungen (Standard 7), dazu je Tag, je Woche und je Monat die jüngste für eine wählbare Zahl von Tagen, Wochen und Monaten (0 = aus, Vorgabe für neue Ziele 7/14/8/12). Gelöscht wird nur, was keine Regel behält; Tage ohne Sicherung zählen nicht mit.
- **Prüfung:** Jede neue Sicherung wird gleich entschlüsselt, ausgepackt und gegen das Manifest geprüft (Prüfsumme der Datenbank, Vollständigkeit, Anzahl der Dateien je Bereich); erst dann geht sie an die Speicherziele. Schlägt das fehl, gibt es eine Meldung TX9-5004. „Prüfen“ in der Liste prüft jede vorhandene Sicherung ohne Einspielen und legt einen Prüfbericht ab.
- **Speicherziele:** S3-kompatibler Cloudspeicher (AWS, Hetzner, Wasabi, IONOS, MinIO …), WebDAV/Nextcloud, SFTP, Windows-Freigabe oder NAS per SMB 2/3 und ein eingehängtes Verzeichnis (z. B. NFS per `/etc/fstab`, erlaubt unter `/mnt`, `/media`, `/srv`, `/backup`, `/var/backups`). Mehrere Ziele gleichzeitig sind möglich, jedes mit eigener Aufbewahrung. Gelöscht werden dort nur Dateien `tx9-backup-*`. Zugangsdaten liegen mit dem `app_key` verschlüsselt in der Datenbank; „Testen“ prüft die Verbindung sofort. Bei SFTP wird der Host-Schlüssel beim Speichern abgerufen (optional gegen einen angegebenen SHA256-Fingerabdruck geprüft) und danach bei jeder Verbindung verlangt.
- **Verschlüsselung:** mit einer Passphrase (Argon2id, XChaCha20-Poly1305 von libsodium, blockweise authentisiert). Pflicht, sobald ein Speicherziel eingerichtet ist, weil Sicherungen alle SIP-Passwörter enthalten. Die Passphrase getrennt vom Server aufbewahren.
- **Einspielen:** eine Sicherung vom Server auswählen oder hochladen, dabei wählen, was eingespielt wird (Datenbank, Voicemails, Aufzeichnungen, Faxe; z. B. nur versehentlich gelöschte Voicemails zurückholen). Danach steht am Auftrag ein **Wiederherstellungsbericht**: Prüfungen, je Bereich eingespielt/nicht gewählt/nicht enthalten mit Dateien gesichert und eingespielt, Zeilen je Tabelle vorher/nachher, Hinweise (fehlende Fax-Dateien, andere Version oder anderer Server, Sicherung älter als 30 Tage) und die Sicherheitskopie. Vorher entsteht automatisch eine Sicherheitskopie des aktuellen Stands; danach werden die Asterisk-Dateien neu erzeugt und alle Anmeldungen beendet. Archive werden vor dem Entpacken geprüft (keine Verknüpfungen, keine Pfade außerhalb, Prüfsumme der Datenbank).
- **Backup-Dienst:** Sichern und Einspielen braucht Zugriff auf Voicemails und `/etc/asterisk`, den der Webserver nicht hat. `install.sh` richtet deshalb `/etc/cron.d/tx9-backup` ein, das `bin/tx9 backup:worker` minütlich als root startet; das Webinterface legt nur Aufträge an. Protokoll: `/var/log/tx9-backup.log`.

Umzug auf einen neuen Server oder Wiederherstellung nach einem Totalausfall:

```bash
sudo ./install.sh                                   # neuer Server, Web-Installer nicht nötig
sudo /opt/tx9/bin/tx9 backup:restore /pfad/tx9-backup-20261201-023000.tar.gz.enc
```

Weitere Befehle: `sudo bin/tx9 backup:create [--no-upload]` (sofort sichern), `sudo bin/tx9 backup:verify <archiv>` (prüfen, ohne einzuspielen), `sudo bin/tx9 backup:restore <archiv> --only=voicemail,fax` (nur einzelne Bereiche), `bin/tx9 backup:list`.

## Zertifikat, NAT und Firewall

Unter **Einstellungen > Zertifikat** und **Einstellungen > Netzwerk und Server-Firewall**. Gemeint ist immer die Firewall auf dem Linux-Server selbst (ufw), nicht ein Router oder eine Firewall davor.

![Netzwerk und Firewall](docs/netzwerk.png)

| Funktion | Umsetzung |
| --- | --- |
| Zertifikat | Domain (eine Subdomain wie `tel.firma.at` genügt) eintragen, „Zertifikat anfordern“. certbot holt es per HTTP-Prüfung (Port 80), TX9 setzt es für Apache, SIP über TLS (Port 5061) und WebRTC ein. Die Seite zeigt Aussteller, Ablaufdatum und ob der DNS-Eintrag zur öffentlichen Adresse passt. |
| Erneuerung | `certbot.timer` prüft zweimal täglich; der Deploy-Hook setzt ein erneuertes Zertifikat automatisch ein und startet Asterisk neu, sobald kein Gespräch läuft. |
| NAT | Öffentliche IP oder Hostname und lokale Netze; daraus werden `external_media_address`, `external_signaling_address` und `local_net` der Transports. RTP-Portbereich frei wählbar. |
| WebRTC | Apache nimmt `wss://<domain>/ws` an und reicht an den nur lokal erreichbaren HTTP-Server von Asterisk weiter. |
| Server-Firewall | Auf Wunsch verwaltet TX9 die ufw des Servers komplett: nur SSH, 80, 443, SIP und RTP offen, Webinterface und SIP optional nur aus bestimmten Netzen. TX9 verhindert, dass man die eigene Adresse aussperrt. |
| fail2ban | Sperrt Adressen nach fehlgeschlagenen SIP-Anmeldungen (Fehlversuche, Sperrdauer, Ausnahmen einstellbar). SSH schützt die von Ubuntu eingeschaltete Jail `sshd`. |

Das Webinterface läuft als `www-data` und darf nichts als root. Für Zertifikat und Firewall gibt es den Helfer `bin/tx9-system` (installiert als `/usr/local/sbin/tx9-system`), den `www-data` über sudo nur mit drei festen Befehlen ohne Argumente aufrufen darf (`/etc/sudoers.d/tx9`). Alle Werte liest der Helfer selbst aus der Datenbank und prüft sie erneut.

```bash
sudo tx9-system status              # Firewall, fail2ban, Erneuerungs-Timer als JSON
sudo tx9-system network-apply       # Firewall und fail2ban nach den Einstellungen
sudo tx9-system certificate-issue   # Zertifikat für die eingetragene Domain holen
```

Geprüft auf Ubuntu 24.04 mit Asterisk 20.6: `install.sh`, NAT-Angaben und RTP-Bereich landen nach dem Speichern ohne Neustart in Asterisk, TLS auf 5061 und WebSocket über Apache (`/ws`, Antwort 101) funktionieren, ufw-Regeln und fail2ban-Jail werden angelegt, der fail2ban-Filter erkennt fehlgeschlagene SIP-Registrierungen, der Deploy-Hook tauscht das Zertifikat in Apache und Asterisk. Die Ausstellung bei Let's Encrypt selbst braucht eine echte Domain und ist daher nur bis zum Aufruf von certbot getestet.

## Sprachen

TX9 ist auf **Deutsch** und **Englisch** verfügbar (F-ADM-08). Deutsch ist die Quellsprache: Jeder Text steht im Code als `t('Deutscher Text')`, Platzhalter als `{name}`:

```php
t('Nebenstelle {number} gibt es schon.', ['number' => $number])
```

Die Übersetzungen liegen in `lang/<code>.php` als Array deutsch => übersetzt; größere Bereiche dürfen eigene Dateien unter `lang/<code>/*.php` haben (z. B. `lang/en/backup.php`), die automatisch dazugeladen werden. Fehlt ein Eintrag, erscheint der deutsche Text. Ein Test (`tests/Unit/I18n/CatalogTest.php`) sammelt alle `t('…')` aus `src/` und `templates/` und schlägt fehl, wenn eine Sprachdatei einen Text nicht übersetzt oder Platzhalter verliert. JavaScript bekommt die Texte der aktuellen Sprache über das Layout und übersetzt mit `window.tx9T('Text', {name: …})`.

Welche Sprache gilt: ausdrücklich gewählt (Auswahl in der Kopfleiste oder `?lang=en`, gemerkt in Sitzung und Cookie), sonst die Standardsprache der Anlage (die Sprache, in der der Web-Installer durchlaufen wurde), sonst die Browsersprache, sonst Deutsch.

`install.sh` fragt die Sprache im Terminal ab; ohne Terminal gilt `TX9_LANG=en`, `--lang=en` oder `$LANG`. Der ausgegebene Link öffnet den Web-Installer in derselben Sprache. Die Texte des Skripts liegen in `lang/install/<code>.sh`.

**Neue Sprache hinzufügen:** `lang/en.php` nach z. B. `lang/fr.php` kopieren, `'@name' => 'Français'` setzen und die Werte übersetzen; für das Installationsskript ebenso `lang/install/en.sh` nach `lang/install/fr.sh`. Die Sprache erscheint danach automatisch in allen Auswahllisten.

## Projektstruktur

```
bin/tx9                      Kommandozeile: Migration, Konten anlegen
bin/tx9-system               Privilegierter Helfer (root, über sudo): Zertifikat, Firewall, fail2ban
config/config.example.php   Vorlage für config/config.php (nicht im Repository)
database/migrations/        SQL-Migrationen, in Dateinamen-Reihenfolge
install.sh                  Installation auf frischem Ubuntu 24.04
lang/                       Übersetzungen (en.php, …) und Texte von install.sh (lang/install/)
deploy/apache/              Apache-vHost mit HTTPS (Vorlage für install.sh)
deploy/asterisk/            Grundkonfiguration für Asterisk (AMI, ODBC, Module, RTP, HTTP, Logs)
deploy/system/              sudoers-Regel und Wrapper für den Helfer
deploy/cron/, deploy/php/   Backup-Dienst (Cron) und Upload-Limits für PHP
public/                     DocumentRoot: index.php, CSS, JS (SIP.js in public/assets/vendor/sipjs/)
src/
  Kernel.php                Verdrahtung und Routen
  Http/                     Request, Response, Router, Session, CSRF, Sicherheits-Header
  Auth/                     Anmeldung, Rollen, Anmeldesperre, zweiter Faktor
  Security/                 TOTP, Verschlüsselung (libsodium), QR-Code
  Settings/                 Systemeinstellungen
  Audit/                    Revisionsprotokoll
  Event/                    Ereignisprotokoll fürs Dashboard
  Dashboard/                Systemkennzahlen aus /proc, Dashboard-Daten
  Pbx/                      Schnittstelle zur SIP-Engine
  Webclient/                Benutzer-Webclient: Präsenz, Team, Anrufliste, Kontakte, Voicemail
  Meet/                     Videokonferenzen: Jitsi-Einstellungen, Meetings, Token, Anpassung der Jitsi-Dateien
  Asterisk/                 Konfigurationsgenerator, AMI-Client, Live-Status
  Telephony/                Fachregeln und Anlegen von Nebenstellen und Trunks
  Installer/                Web-Installer, Systemprüfung, Einrichtungs-Token
  Backup/                   Sicherung, Wiederherstellung, Verschlüsselung, Zeitplan, Backup-Dienst
  Backup/Target/            Speicherziele: S3, WebDAV, SFTP, SMB, Verzeichnis
  Network/                  NAT-, RTP- und Firewall-Einstellungen, Netze (CIDR)
  Certificate/              Zertifikat lesen, Domain prüfen
  System/                   Aufruf des Helfers, ufw-Regeln, fail2ban-Jail
  I18n/                     Übersetzer, Sprachwahl
  Controller/, View/, Navigation/
templates/                  PHP-Templates
tests/Unit, tests/Integration
```

## Installation

TX9 wird mit einem Befehl auf einem frischen **Ubuntu 24.04 LTS** installiert (Server oder VM, mindestens 2 vCPU, 4 GB RAM). Asterisk muss nicht separat installiert werden.

```bash
git clone https://github.com/qentrasolutions/centralexchange.git
cd centralexchange
sudo ./install.sh
```

Das Skript installiert Apache, PHP, MariaDB und Asterisk aus den Paketquellen, legt Datenbank, AMI-Zugang und Anwendungsschlüssel mit Zufallspasswörtern an, richtet Asterisk mit der Grundkonfiguration aus `deploy/asterisk/` und Apache mit HTTPS ein. Zu Beginn fragt es nach der Sprache (Deutsch oder Englisch, ohne Rückfrage: `sudo TX9_LANG=en ./install.sh`). Am Ende gibt es einen Link mit Einrichtungs-Token aus:

```
https://<server-ip>/install?token=…&lang=de
```

Dort führt der **Web-Installer** durch den Rest:

1. Systemprüfung (PHP, Datenbank, Asterisk, Schreibrechte) und Einspielen des Datenbankschemas
2. Admin-Konto und Einstellung für den zweiten Faktor
3. Hostname, Kurzwahllänge, erste Nebenstellen (Zugangsdaten werden erzeugt und einmal angezeigt)
4. Erster SIP-Trunk mit Rufnummern (optional)
5. Abschluss: Konfiguration nach Asterisk übernehmen

![Web-Installer](docs/installer.png)

Ohne gültiges Token ist der Installer nicht nutzbar, und nach dem Abschluss ist er gesperrt (`var/installed.lock`). Ein erneuter Aufruf von `install.sh` aktualisiert eine bestehende Installation, ohne Daten oder Zugangsdaten zu ändern. Dabei läuft auch die Datenbank-Migration; `bin/tx9` gehört ins installierte Verzeichnis, nicht in den Git-Checkout (von Hand: `sudo -u www-data php /opt/tx9/bin/tx9 migrate`). Das Installationsprotokoll liegt unter `/var/log/tx9-install.log`.

### Update von CENX auf TX9

Das Produkt hieß früher CENX. Bestehende Anlagen werden wie jedes Update mit `sudo ./install.sh` aus einem aktuellen Checkout umgestellt:

- Anwendung (`/opt/cenx` → `/opt/tx9`), Konfiguration und Zertifikat (`/etc/cenx` → `/etc/tx9`), Daten (`/var/lib/cenx`, Aufzeichnungen, Ansagen-, Fax- und Mail-Warteschlangen) und `/etc/asterisk/cenx` werden verschoben; unter dem alten Pfad bleibt ein Verweis.
- Cron-Jobs, Apache-Site, PHP-Einstellungen, sudo-Regel, Logrotate, fail2ban-Jail und Systemhelfer laufen danach unter `tx9`; Protokolle unter `/var/log/tx9-*.log`.
- Datenbank, Datenbankbenutzer, Zugangsdaten und die Jitsi-App-ID bleiben, wie sie sind. Die Datenbank-Migration `0019_rename_tx9` passt alte Anrufdatensätze, Ereigniskennungen und den Absendernamen an.
- Nicht stören, Rufumleitungen, Follow Me, Status und angemeldete Warteschlangen-Agenten werden in der Asterisk-Datenbank übernommen.
- Die Let's-Encrypt-Zertifikatsreihe `cenx` läuft weiter und wird erst bei einer neuen Domain als `tx9` neu angelegt.
- Sicherungen aus der Zeit vor der Umbenennung (`cenx-backup-…`, auch verschlüsselt) lassen sich weiter einspielen und werden in den Zielen gefunden und aufgeräumt.
- Knotenverbund: Alle Knoten zeitnah aktualisieren. Neue Knoten verstehen Meldungen älterer, umgekehrt nicht; bis dahin arbeiten die Knoten getrennt weiter.
- Die Firewall-Gegenstelle (`bin/tx9-firewall-probe`, früher `bin/cenx-firewall-probe`) versteht alte und neue Server; die alte Gegenstelle funktioniert mit neuen Servern weiter. `CENX_PROBE_TOKEN` gilt weiter.
- Die früheren Optionen `CENX_DIR`, `CENX_LANG`, `CENX_JITSI` und `CENX_SKIP_APT` gelten weiter.

Freizugebende bzw. im Router weiterzuleitende Ports: 80/tcp (Let's Encrypt), 443/tcp (Webinterface, WebRTC, Jitsi), 5060/udp+tcp (SIP), 5061/tcp (SIP über TLS), 10000–20000/udp (Sprache), mit Jitsi zusätzlich 20500/udp (Video).

Getestet in einem frischen `ubuntu:24.04`-Container: `install.sh`, alle Schritte des Web-Installers, Anmeldung mit Einrichtung des zweiten Faktors, Registrierung eines Telefons mit den erzeugten Zugangsdaten und ein zweiter Lauf von `install.sh` als Update.

### Entwicklung

Voraussetzungen: PHP 8.2+ mit `pdo_mysql`, `mbstring` und `sodium`, Composer, MariaDB 10.6+ oder MySQL 8. Asterisk ist optional; ohne Asterisk zeigt das Dashboard „nicht verbunden“.

```bash
composer install
cp config/config.example.php config/config.php     # Datenbankzugang eintragen
bin/tx9 key:generate                                  # Ausgabe als app_key in config/config.php eintragen
bin/tx9 migrate
bin/tx9 user:create admin admin@example.at system_admin   # zeigt das Passwort einmalig an
php -S 127.0.0.1:8080 -t public public/index.php           # nur Entwicklung
```

## Tests und Codierrichtlinie

```bash
vendor/bin/phpcs      # PSR-12
vendor/bin/phpunit    # Unit-Tests

# Integrationstests gegen eine leere Test-Datenbank (wird dabei komplett geleert!)
TX9_TEST_DSN="mysql:host=127.0.0.1;dbname=tx9_test" TX9_TEST_USER=tx9 TX9_TEST_PASSWORD=… vendor/bin/phpunit
```

Die GitHub-Action in `.github/workflows/ci.yml` führt beides mit PHP 8.2 und 8.3 gegen MariaDB 11.4 aus.

## Nächste Schritte

1. Webclient Ausbaustufe 2: Echtzeitdienst (WebSocket + AMI) und interner Chat.
2. Telefon-Einwahl in Audiokonferenzen (ConfBridge).
