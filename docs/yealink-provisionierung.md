# Yealink-Telefone an einer neu installierten TX9 in Betrieb nehmen

Stand: 07.12.2026, nach dem Code von TX9 `main` (Commit 1660e01)

Diese Anleitung gilt für euer Netz:

```
Internet ── OPNsense ──┬── ns1  192.168.1.12  (Virtualmin, Apache-Proxy für tx9.qentra.com, 80/443)
                       └── TX9  192.168.1.18  (Asterisk, Apache, Provisionierung)
                       └── Yealink-Telefone im LAN 192.168.1.0/24
```

## So funktioniert die Provisionierung in TX9 (kurz)

- Telefone holen ihre Konfiguration **nur per HTTPS** unter `https://tx9.qentra.com/provision/`. Yealink ruft dort `<MAC>.cfg` ab (z. B. `805ec0123456.cfg`). TFTP, FTP und reines HTTP gibt es nicht.
- **Jedes Telefon muss vorher in TX9 angelegt sein** (Telefone > Neu, mit MAC-Adresse). Ein nicht angelegtes Telefon bekommt nichts. Es erscheint aber unter **Telefone > Unbekannte Telefone** und lässt sich dort mit „Hinzufügen“ übernehmen.
- Jeder Abruf braucht ein Passwort (HTTP Basic Auth). Es gibt zwei Arten:
  - **Erstzugang** (gemeinsamer Benutzer `tx9xxxxxxxx` und Passwort für alle neuen Telefone). Er gilt nur, solange er unter **Telefone > Provisionierung** geöffnet ist, und schließt sich nach **24 Stunden** von selbst. Er liefert nur Telefonen eine Konfiguration, die angelegt sind und sich noch nie mit eigenem Zugang gemeldet haben.
  - **Eigener Zugang** je Telefon (Benutzername = MAC, Passwort erzeugt TX9). Den bekommt das Telefon in seiner ersten Konfiguration mitgeliefert und verwendet ihn ab dann selbst. Damit sieht es nur seine eigene Konfiguration.
- Die Adresse in der Konfiguration (SIP-Server, Provisionierungs-URL, Telefonbuch) ist der Hostname aus **Einstellungen > Zertifikat** (Domain), sonst die öffentliche IP aus **Einstellungen > Netzwerk**. Das Telefon meldet sich also per SIP bei `tx9.qentra.com` an.

Daraus folgt: Das Telefon muss `tx9.qentra.com` erreichen, und zwar **per HTTPS mit gültigem Zertifikat** und **per SIP direkt auf 192.168.1.18**. Das ist bei eurem Aufbau mit dem Proxy der wichtigste Punkt (Schritt 2 und 3).

---

## Schritt 1: TX9 installieren

1. Ubuntu 24.04, feste IP `192.168.1.18`.
2. `git clone https://github.com/qentrasolutions/centralexchange.git && cd centralexchange && sudo ./install.sh`
3. Im Web-Installer bei **Domain / FQDN** `tx9.qentra.com` eintragen.

Wenn ihr statt einer frischen Einrichtung eine **TX9-Datensicherung** einspielt, behalten die Telefone ihren eigenen Zugang und ihr könnt Schritt 6 bis 8 überspringen. Nur die Netzwerkschritte 2 bis 4 müssen dann stimmen.

## Schritt 2: DNS im LAN (OPNsense, Split-DNS)

Die Telefone im LAN müssen `tx9.qentra.com` **direkt auf die TX9** auflösen, nicht auf ns1 und nicht auf die öffentliche IP:

- OPNsense > **Services > Unbound DNS > Overrides > Host Overrides**: Host `tx9`, Domain `qentra.com`, IP `192.168.1.18`. Speichern, Apply.
- Prüfen von einem PC im LAN: `nslookup tx9.qentra.com` muss `192.168.1.18` liefern.
- Die Telefone müssen den OPNsense als DNS-Server bekommen (DHCP Standard).

Warum nicht auf ns1? Über ns1 läuft nur HTTP(S). SIP (5060/5061) und Sprache (RTP) laufen nicht über einen Web-Proxy. Würde `tx9.qentra.com` im LAN auf ns1 zeigen, käme zwar die Konfiguration an, aber das Telefon würde sich bei ns1 anmelden wollen und bliebe „nicht registriert“.

Läuft ns1 selbst als DNS-Server für `qentra.com` und fragen die Telefone dort: denselben Eintrag dann in der internen Zone auf ns1 setzen.

## Schritt 3: Zertifikat und Proxy (ns1 / Virtualmin)

Yealink-Telefone akzeptieren ab Werk **nur vertrauenswürdige Zertifikate** („Only Accept Trusted Certificates“ ist an). Das selbstsignierte Zertifikat, das TX9 nach der Installation hat, lehnen sie ab. Weil die Telefone im LAN wegen Schritt 2 direkt mit der TX9 sprechen, braucht **die TX9 selbst** ein Let's-Encrypt-Zertifikat. Das braucht ihr ohnehin für SIP über TLS, denn Asterisk nutzt dasselbe Zertifikat.

Let's Encrypt prüft über `http://tx9.qentra.com/.well-known/acme-challenge/…`. Von außen landet Port 80 bei ns1. ns1 muss diese Anfragen deshalb an die TX9 weiterreichen.

### 3a. Port 80 auf ns1 (Virtualmin)

In Virtualmin für die Domain `tx9.qentra.com`: **Web Configuration > Edit Directives** (HTTP-Site, Port 80) ergänzen:

```apache
ProxyPreserveHost On
RewriteEngine On
# Liegt die Datei bei ns1 selbst (eigenes Zertifikat von Virtualmin), liefert ns1 sie aus,
# sonst holt ns1 sie bei der TX9 (Zertifikat der TX9).
RewriteCond %{REQUEST_URI} ^/\.well-known/acme-challenge/
RewriteCond %{DOCUMENT_ROOT}%{REQUEST_URI} !-f
RewriteRule ^(.*)$ http://192.168.1.18$1 [P,L]
```

So können sich **beide** (ns1 und TX9) ihr Zertifikat für `tx9.qentra.com` holen und erneuern. Module `proxy`, `proxy_http`, `rewrite` müssen an sein (`a2enmod proxy proxy_http rewrite`).

### 3b. Port 443 auf ns1 (für Zugriffe von außen)

Für Telefone und Webclient außerhalb des Büros. In der SSL-Site von `tx9.qentra.com`:

```apache
SSLProxyEngine On
SSLProxyVerify none
SSLProxyCheckPeerCN off
SSLProxyCheckPeerName off
SSLProxyCheckPeerExpire off
ProxyPreserveHost On
# Webclient/Smartphone (WebSocket) zuerst, dann alles andere
ProxyPass        /ws wss://192.168.1.18/ws
ProxyPassReverse /ws wss://192.168.1.18/ws
ProxyPass        /   https://192.168.1.18/
ProxyPassReverse /   https://192.168.1.18/
```

Module: `proxy proxy_http proxy_wstunnel ssl`. Der Proxy reicht den `Authorization`-Header unverändert weiter, das braucht die Provisionierung. Nicht mit Virtualmins „Proxy-Passwort“ oder einem Login davor schützen, sonst kommen die Telefone nicht durch.

### 3c. Zertifikat in TX9 anfordern

1. TX9 > **Einstellungen > Zertifikat**: Domain `tx9.qentra.com`, E-Mail eintragen, **Anfordern**.
2. Danach auf der TX9 `sudo systemctl restart asterisk`, damit SIP über TLS das neue Zertifikat nimmt.
3. Prüfen im LAN: `https://tx9.qentra.com` im Browser öffnen, es darf keine Zertifikatswarnung kommen (DNS zeigt ja auf 192.168.1.18).

## Schritt 4: OPNsense-Weiterleitungen (nur für Telefone von außen)

Für Telefone **im LAN** ist auf der OPNsense nichts weiter nötig. Für Telefone außerhalb (Homeoffice) unter **Firewall > NAT > Port Forward**, Ziel WAN-Adresse, weiter an **192.168.1.18** (nicht an ns1), gleiche Portnummer innen und außen:

| Port | Protokoll | Zweck |
|---|---|---|
| 5060 | UDP + TCP | SIP (einstellbar unter Einstellungen > Netzwerk > SIP-Ports) |
| 5061 | TCP | SIP über TLS |
| 10000–20000 | UDP | Sprache (RTP, einstellbar) |
| 80, 443 | TCP | gehen schon an ns1 (Schritt 3) |

Läuft im selben Netz noch die 3CX auf denselben Ports, siehe der Anleitung „TX9 neben 3CX hinter OPNsense“.

## Schritt 5: TX9 > Einstellungen > Netzwerk

- **Öffentliche IP-Adresse oder Hostname**: `tx9.qentra.com`
- **Lokale Netze**: `192.168.1.0/24` (plus Telefon-VLANs, falls vorhanden)
- **Webinterface erreichbar aus**: leer lassen, oder mindestens `192.168.1.0/24` eintragen. Achtung: Diese Regel gilt für Port 443 und damit **auch für die Provisionierung**. Fehlt das LAN (und damit ns1 `192.168.1.12`), holen die Telefone nichts.
- **SIP erreichbar aus**: leer lassen (Telefone unterwegs) oder LAN plus Provider.
- **fail2ban > Nie sperren**: `192.168.1.0/24` eintragen. Sonst sperrt fail2ban ein Telefon, das sich während der Umstellung ein paarmal mit falschem Passwort anmeldet.
- **Speichern und anwenden**.

## Schritt 6: Nebenstellen und Telefone anlegen

1. **Nebenstellen** anlegen (oder per **Backup und Wiederherstellung > Aus 3CX übernehmen**. Der 3CX-Import bringt Yealink-Telefone mit MAC, Modell und Nebenstelle gleich mit).
2. **Telefone > Neu** für jedes Telefon:
   - **MAC-Adresse**: steht auf dem Etikett unten am Telefon, oder am Telefon OK-Taste drücken (Status).
   - **Hersteller**: Yealink
   - **Modell**: z. B. T54W (nur zur Anzeige)
   - **Nebenstelle**: zuordnen. Ohne Nebenstelle bekommt das Telefon zwar eine Konfiguration, aber kein aktives Konto.
   - **Verbindung**: für die Ersteinrichtung **UDP**. Auf TLS erst umstellen, wenn alles läuft (Schritt 9).
   - Funktionstasten nach Bedarf (z. B. `101, 102`).

## Schritt 7: Provisionierung vorbereiten

TX9 > **Telefone > Provisionierung**:

1. **Passwort der Telefon-Weboberfläche** setzen oder „Neues zufälliges Passwort erzeugen“. TX9 setzt es für den Benutzer `admin` auf allen Telefonen. Notieren, sonst kommt ihr später nicht mehr in die Weboberfläche der Telefone.
2. **Erstzugang > Für 24 Stunden öffnen**. Die Seite zeigt dann Adresse, Benutzername, Passwort und die **Adresse mit Erstzugang**, z. B.
   `https://tx9abcdefgh:Pa55w0rt...@tx9.qentra.com/provision/`
3. Optional: **Yealink YMCS/RPS** einrichten (Region Europa, Client-ID und Secret aus dem YMCS-Portal unter API). Dann trägt TX9 jedes Telefon beim Speichern automatisch beim Yealink-Dienst ein, mit seinem eigenen Zugang. Den Erstzugang braucht man dann gar nicht.

## Schritt 8: Telefone auf TX9 zeigen lassen

Telefone, die vorher an der 3CX oder einer anderen Anlage hingen, zuerst auf **Werkseinstellungen** zurücksetzen. Sonst behalten sie die alte Provisionierungs-Adresse, das alte Admin-Passwort und eventuell alte Zertifikate.

- Am Telefon: **OK-Taste ca. 10 Sekunden halten**, „Reset to factory?“ bestätigen.
- Oder in der Weboberfläche des Telefons: **Einstellungen > Upgrade > Auf Werkseinstellungen zurücksetzen**.
- Danach ist die Weboberfläche wieder `admin` / `admin`. Die IP des Telefons zeigt die OK-Taste.

Dann **eine** der drei Wege wählen:

### Weg A: Von Hand in der Weboberfläche (für wenige Telefone, zum Testen)

1. `http://<IP des Telefons>` öffnen, `admin` / `admin`.
2. **Einstellungen > Auto Provision**:
   - **Server-URL**: `https://tx9.qentra.com/provision/`
   - **Benutzername / Passwort**: Erstzugang aus Schritt 7
   - (Oder die „Adresse mit Erstzugang“ komplett als Server-URL, dann Benutzer und Passwort leer.)
3. **Bestätigen**, dann **Auto Provision Now**.
4. Das Telefon lädt die Konfiguration, startet eventuell neu und meldet sich an der Nebenstelle an.

Statt des Erstzugangs geht auch der **eigene Zugang** des Telefons: TX9 > Telefone > Telefon > **Konfiguration** > „Eigener Zugang des Telefons“ (Adresse, Benutzername = MAC, Passwort). Das funktioniert auch bei geschlossenem Erstzugang.

### Weg B: DHCP-Option 66 (für viele Telefone im LAN)

OPNsense, je nach DHCP-Dienst:

- **ISC DHCPv4** (Services > ISC DHCPv4 > LAN > Additional Options): Nummer `66`, Typ **Text**, Wert = Adresse mit Erstzugang.
- **Kea DHCP / Dnsmasq**: unter den DHCP-Optionen der LAN-Subnetzes Option 66 (tftp-server-name) mit demselben Text-Wert.

Dann die Telefone (nach Werksreset) einfach einstecken. Sie holen sich beim Start die Adresse per DHCP und ihre Konfiguration bei TX9.

Wichtig bei Option 66:
- Yealink bevorzugt die Adresse aus DHCP gegenüber der im Telefon gespeicherten. Steht in Option 66 noch die **3CX**, holen sich die Telefone nach jedem Neustart wieder die 3CX-Konfiguration, auch wenn ihr in der Weboberfläche TX9 eingetragen habt. Die alte 3CX-Option also ersetzen oder für die Testphase ein eigenes Telefon-VLAN nehmen.
- Wenn alle Telefone eingerichtet sind: **Option 66 wieder entfernen**. Die Telefone haben dann ihren eigenen Zugang und die Adresse gespeichert. Bleibt die Option mit Erstzugang stehen, versuchen sie es nach Ablauf der 24 Stunden immer wieder mit dem geschlossenen Erstzugang. Das Telefon telefoniert weiter, bekommt aber keine Änderungen mehr, und das Ereignisprotokoll füllt sich mit Warnungen.

### Weg C: Yealink YMCS/RPS (Zero-Touch, auch außerhalb des Büros)

1. Schritt 7, Punkt 3 einrichten.
2. Telefon in TX9 anlegen oder neu speichern. Auf der Seite **Konfiguration** des Telefons steht unter „Hersteller-Dienst“ dann **eingetragen**. Sonst „Beim Hersteller-Dienst eintragen“ drücken und die Fehlermeldung lesen.
3. Fabrikneues bzw. zurückgesetztes Telefon einstecken. Es fragt beim ersten Start den Yealink-Dienst und wird an TX9 weitergeleitet.

Ist ein Telefon noch im RPS-/YMCS-Konto der 3CX oder eines Händlers eingetragen, lehnt Yealink den Eintrag ab. Dann dort löschen oder beim Händler freigeben lassen.

## Schritt 9: Prüfen und abschließen

1. TX9 > **Telefone**: Spalte „Provisionierung“ wechselt von „wartet auf ersten Abruf“ auf **eigener Zugang**, „Zuletzt provisioniert“ zeigt Datum und Uhrzeit, „Status“ zeigt **angemeldet**.
2. Am Telefon: Nebenstelle steht im Display, kein „Nicht registriert“. Testanruf intern und extern.
3. **Erstzugang schließen** (Telefone > Provisionierung), sobald alle Telefone da sind. Er schließt sich sonst nach 24 Stunden von selbst.
4. Spätere Änderungen (Tasten, Nebenstelle, Codecs): Telefon > **Konfiguration neu laden**, oder in der Liste **Alle Telefone neu laden**. Das geht per SIP NOTIFY und nur bei angemeldeten Telefonen.
5. Optional **TLS**: Telefone > **Alle Telefone auf TLS umstellen** (oder einzelne markieren). Voraussetzung ist das Let's-Encrypt-Zertifikat aus Schritt 3c und der Asterisk-Neustart. Mit TLS sind auch die Gespräche verschlüsselt (SRTP Pflicht). Hinweis: Die Anzeige „Zertifikat vorhanden“ unter Telefone > Verschlüsselung (TLS) ist auch beim selbstsignierten Zertifikat nach der Installation grün. Die Telefone würden dieses aber ablehnen und sich nicht mehr anmelden. Erst umstellen, wenn Let's Encrypt eingesetzt ist.

---

## Fehlersuche

Die meisten Gründe stehen in TX9 im **Ereignisprotokoll** auf dem Dashboard (Quelle „Provisionierung“, Code TX9-5011) und im Apache-Log der TX9: `sudo tail -f /var/log/apache2/tx9-access.log | grep provision`.

| Was man sieht | Ursache | Lösung |
|---|---|---|
| Im Access-Log der TX9 kommt gar nichts an | Telefon erreicht `tx9.qentra.com` nicht, DNS zeigt woanders hin, Option 66 zeigt auf 3CX, Firewall | `nslookup tx9.qentra.com` im LAN (muss 192.168.1.18 sein). Option 66 prüfen. Einstellungen > Netzwerk > „Webinterface erreichbar aus“ muss das LAN enthalten. Im Telefon unter Status/Systemprotokoll nach der aufgerufenen URL sehen. |
| Telefon meldet Fehler beim Provisioning, im Log nichts oder TLS-Fehler | Zertifikat nicht vertrauenswürdig (selbstsigniert, falscher Name, abgelaufen) oder Uhrzeit am Telefon falsch | Let's Encrypt in TX9 anfordern (Schritt 3c). Im Browser `https://tx9.qentra.com` aus dem LAN prüfen. NTP am Telefon prüfen (nach Werksreset oft 1970). Sehr alte Firmware ohne TLS 1.2 aktualisieren. Notlösung zum Testen: in der Telefon-Weboberfläche unter Sicherheit > Vertrauenswürdige Zertifikate „Nur vertrauenswürdige Zertifikate akzeptieren“ ausschalten. |
| Eintrag unter **Telefone > Unbekannte Telefone** | Telefon fragt an, ist aber nicht angelegt (oder MAC vertippt) | „Hinzufügen“, Nebenstelle wählen, speichern. Danach Provisionierung am Telefon erneut auslösen. |
| Ereignis „Abruf über den geschlossenen Erstzugang“ | 24 Stunden sind um oder der Erstzugang wurde geschlossen | Erstzugang wieder öffnen, oder den eigenen Zugang des Telefons eintragen (Weg A). Bei Option 66: Option entfernen, wenn alle Telefone eingerichtet sind. |
| Ereignis „Erstzugang für … abgelehnt: Das Telefon hat schon einen eigenen Zugang“ | Telefon war schon einmal eingerichtet und wurde auf Werkseinstellungen gesetzt, hat seinen eigenen Zugang also vergessen | Telefon > Konfiguration > **Neuen Zugang erzeugen**. Dann geht der Erstzugang für dieses Telefon wieder. Oder gleich die angezeigte „Adresse mit Zugang“ im Telefon eintragen. |
| Ereignis „Abruf mit falschem Zugang“ | Telefon hat noch einen Zugang von der alten Installation (neue Datenbank, neue Passwörter) | Werksreset und neu provisionieren, oder neue Adresse von Hand eintragen. Bei einer Neuinstallation mit eingespielter TX9-Sicherung tritt das nicht auf. |
| „Gesperrtes Telefon … wollte … abrufen“ | Telefon ist in TX9 gesperrt | In der Telefonliste markieren, Sammelaktion **Entsperren**. |
| Konfiguration kommt an, Telefon bleibt „Nicht registriert“ | SIP erreicht die TX9 nicht. Meist zeigt `tx9.qentra.com` im LAN auf ns1 oder die öffentliche IP. Oder fail2ban hat gesperrt. Oder Nebenstelle deaktiviert/nicht zugeordnet | Split-DNS (Schritt 2). Auf der TX9 `sudo fail2ban-client status asterisk`, ggf. `sudo fail2ban-client set asterisk unbanip <IP>`. Nebenstelle prüfen. Bei TLS: zurück auf UDP und testen. |
| Registriert, aber kein Ton oder Ton nur in eine Richtung | NAT/RTP | Lokale Netze in Einstellungen > Netzwerk richtig? RTP-Ports an 192.168.1.18 weitergeleitet (nur für externe Telefone nötig)? SIP-ALG auf der OPNsense ist standardmäßig aus, so lassen. Einstellungen > Firewall-Prüfung laufen lassen (/settings/firewall-check). |
| Weboberfläche des Telefons: Passwort `admin` geht nicht mehr | TX9 hat das Passwort aus Schritt 7 gesetzt | Passwort unter Telefone > Provisionierung nachsehen. |
| „Konfiguration neu laden“ meldet „Telefon nicht erreicht“ | Telefon ist nicht angemeldet. NOTIFY geht nur an registrierte Telefone | Erst Registrierung herstellen, sonst Telefon neu starten oder Auto Provision Now in der Weboberfläche. |
| Keine Kontakte am Telefon (Taste **Verzeichnis** zeigt nur „Lokales Verzeichnis“) | Telefon wurde vor dem Update provisioniert, die Telefonbücher waren zwar eingetragen, aber nicht im Verzeichnis eingeschaltet. Firmware bis V81 (z. B. T46G 28.81) holt dafür die Vorlagen `favorite_setting.xml` und `super_search.xml` von der TX9 | Telefon neu provisionieren (Telefone > **Konfiguration neu laden**, oder am Telefon Menü > Einstellungen > Auto Provision). Danach unter **Verzeichnis** die Telefonbücher **TX9** (Nebenstellen und Firmenkontakte) und **Persönlich** (Kontakte des Kontos der Nebenstelle). Im Access-Log muss `phonebook-yealink.xml` mit Status 200 erscheinen. |
| Am Telefon „Fail to download remote phonebook“ | Ältere TX9: Telefonbuch-Adresse mit `MAC:Passwort@` in der URL, das nutzt Yealink V81 nicht. Neuere TX9 trägt `https://<host>/provision/t/<mac>/<schlüssel>/…` ein | TX9 aktualisieren, Telefon neu provisionieren. Prüfen: `sudo tail -f /var/log/apache2/tx9-access.log \| grep phonebook` muss beim Öffnen des Telefonbuchs Status 200 zeigen. Bei TLS-Fehlern siehe Zertifikat oben. |
| YMCS: „Yealink lehnt den Eintrag ab“ / „Anmeldung fehlgeschlagen“ | Telefon ist in einem anderen Yealink-Konto, oder Client-ID/Secret/Region falsch | Im anderen Konto löschen lassen. Region Europa, Zugangsdaten neu eintragen. |

### Schnelltest ohne Telefon

Von einem Rechner im LAN (Erstzugang geöffnet, Telefon mit MAC `805ec0123456` angelegt):

```bash
curl -v -u 'tx9abcdefgh:PASSWORT' https://tx9.qentra.com/provision/805ec0123456.cfg
```

- `200` mit `#!version:1.0.0.1` und `account.1.…`: alles in Ordnung, das Problem liegt am Telefon.
- `401`: falscher oder geschlossener Erstzugang.
- `403`: Telefon gesperrt oder hat schon einen eigenen Zugang.
- `404`: Telefon mit dieser MAC nicht als Yealink angelegt.
- Zertifikatsfehler von curl: Schritt 3 ist noch nicht erledigt.

Der Test ändert nichts am Telefon. TX9 trägt ihn nur als „Zuletzt provisioniert“ ein, und der Erstzugang bleibt für dieses Telefon gültig, bis es sich mit eigenem Zugang meldet.
