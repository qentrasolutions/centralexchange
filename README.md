# CentralExchange

CentralExchange ist eine selbst betriebene IP-Telefonanlage, die vollständig im Browser verwaltet und bedient wird. Sie läuft auf einem Linux-Server mit LAMP-Stack; Gespräche vermittelt eine dahinterliegende SIP-Engine (Asterisk). Grundlage ist das Lastenheft *CentralExchange – IP-Telefonanlage mit Webinterface*; Anforderungs-IDs wie `F-UI-04` beziehen sich darauf.

![Dashboard des Admin-Webinterface](docs/dashboard.png)

## Stand

| Bereich | Stand |
| --- | --- |
| Datenbankschema: Benutzer, Rollen, Nebenstellen, SIP-Trunks, Durchwahlen, CDR, Audit- und Ereignisprotokoll | fertig |
| Admin-Login mit CSRF-Schutz, Sperre nach Fehlversuchen, Audit-Protokoll | fertig |
| Admin-Layout: Navigation (F-UI-01), Kopfleiste (F-UI-02), einklappbar (F-UI-11) | fertig |
| Dashboard: Systemstatus, Anlagenstatus, Informationen, Schnellzugriff, Ereignisprotokoll (F-UI-03 bis F-UI-09) | fertig, Live-Werte der Engine folgen |
| Anbindung Asterisk (AMI, PJSIP Realtime) | nächster Schritt |
| Verwaltung Nebenstellen und Trunks | nächster Schritt |
| Zwei-Faktor-Anmeldung per Authenticator-App mit Wiederherstellungscodes, global abschaltbar (NF-SEC-04) | fertig |
| Englische Oberfläche (F-ADM-08) | geplant |

## Architektur

```mermaid
flowchart LR
    subgraph Browser
        A[Admin-Webinterface]
        W[Benutzer-Webclient<br/>später, inkl. WebRTC]
    end
    subgraph Server["Linux-Server (Debian/Ubuntu LTS)"]
        AP[Apache 2.4 + PHP 8.2+<br/>CentralExchange]
        DB[(MariaDB<br/>Konfiguration, Benutzer, CDR)]
        AST[Asterisk 22 LTS<br/>SIP, RTP, Voicemail]
    end
    T[SIP-Provider]
    P[Tischtelefone, Apps]

    A -- HTTPS --> AP
    W -- HTTPS / WSS --> AP
    AP -- PDO --> DB
    AP -- AMI: Status, Reload --> AST
    AST -- Realtime: liest Konfiguration --> DB
    AST -- schreibt CDR --> DB
    AST -- SIP/RTP --> T
    P -- SIP/RTP --> AST
```

Die Aufteilung folgt RB-02 bis RB-04 des Lastenhefts:

- **Das Webinterface schreibt nur in die Datenbank.** Nebenstellen, Trunks und Regeln liegen in MariaDB. Konfigurationsdateien für Asterisk werden im Regelbetrieb nicht von Hand bearbeitet.
- **Asterisk liest seine Konfiguration aus derselben Datenbank** (PJSIP Realtime über Sorcery). Nach einer Änderung stößt das Webinterface über AMI ein Reload an.
- **Gespräche laufen nur über Asterisk.** Fällt Apache oder PHP aus, telefoniert die Anlage weiter (NF-VER-03).
- **Live-Status** (Registrierungen, laufende Gespräche) holt das Webinterface über die Schnittstelle `PbxEngine`. Bis die Asterisk-Anbindung steht, liefert `NullEngine` ehrlich „nicht verbunden“.

## Technische Entscheidungen

| Entscheidung | Begründung |
| --- | --- |
| **Asterisk** als SIP-Engine (statt FreeSWITCH) | PJSIP Realtime liest Endpunkte direkt aus MariaDB, das passt genau zu RB-04. AMI/ARI sind gut dokumentiert, `cdr_adaptive_odbc` schreibt Gesprächsdaten in dieselbe Datenbank. Große Community im DACH-Raum, Langzeit-Releases (LTS). |
| **PHP 8.2+ ohne Framework**, Composer für Autoload, Entwicklungswerkzeuge und eine einzige Laufzeitbibliothek (`bacon/bacon-qr-code` für den QR-Code beim zweiten Faktor) | Möglichst wenige Abhängigkeiten, die gepflegt oder sicherheitsgeprüft werden müssen; leicht auf jedem LAMP-Server installierbar. Router, Session, CSRF und Templates sind klein und vollständig getestet. Wächst der Umfang stark, ist ein späterer Umstieg auf Symfony-Komponenten möglich. |
| **Eigene Tabellen statt Asterisk-Originaltabellen** | Das Schema bildet die Fachsicht ab (Nebenstelle, Trunk, Durchwahl). Die von Asterisk erwarteten `ps_*`-Strukturen werden im nächsten Schritt als Views darauf gelegt, damit es nur eine Quelle der Wahrheit gibt. Ausnahme ist `cdr`, das bewusst dem Asterisk-Standard folgt. |
| **Eine Benutzertabelle für Admin und Webclient** | Rollen aus Lastenheft Abschnitt 3 (`system_admin`, `telephony_admin`, `supervisor`, `reception`, `user`). Nur die ersten drei dürfen ins Admin-Webinterface. |
| **Live-Aktualisierung per Abfrage alle 5 s** | Erfüllt F-UI-08 ohne zusätzlichen Dienst. WebSockets (RB-05) kommen mit dem Benutzer-Webclient, wo Präsenz in unter 2 s nötig ist. |
| **Sicherheitsgrundlagen ab dem ersten Commit** | Nur vorbereitete SQL-Anweisungen, Ausgabe-Escaping in jedem Template, CSRF-Token für jedes Formular, strikte Content-Security-Policy, Session-Cookie `HttpOnly`/`SameSite=Strict`, Anmeldesperre nach 5 Fehlversuchen je Konto bzw. 20 je IP in 15 Minuten, Revisionsprotokoll (NF-SEC-03, -07, -08). Keine Standardpasswörter: Konten und SIP-Passwörter werden zufällig erzeugt (NF-SEC-02). |
| **Ausland und Mehrwert standardmäßig gesperrt** | Neue Nebenstellen dürfen höchstens Mobilnetz wählen (NF-SEC-05, Gebührenbetrug). |

## Zwei-Faktor-Anmeldung

Unter **Einstellungen → Sicherheit** legt ein Systemadministrator fest, wie der zweite Faktor gilt:

| Modus | Wirkung |
| --- | --- |
| Aus | Nur Passwort. Eingerichtete Faktoren bleiben gespeichert und gelten wieder, sobald der Modus geändert wird. |
| Freiwillig | Jedes Konto richtet den zweiten Faktor unter **Mein Konto** selbst ein oder schaltet ihn ab. |
| Pflicht für Admin-Rollen (Standard) | Admin-Konten müssen ihn bei der nächsten Anmeldung einrichten und können ihn nicht abschalten. |

Verwendet wird TOTP nach RFC 6238 (jede Authenticator-App). Das Geheimnis liegt mit dem `app_key` verschlüsselt in der Datenbank, der QR-Code wird auf dem Server erzeugt. Für den Notfall gibt es zehn Einmal-Wiederherstellungscodes. Abschalten und neue Codes erfordern das Passwort; jede Änderung landet im Revisionsprotokoll.

## Projektstruktur

```
bin/cx                      Kommandozeile: Migration, Konten anlegen
config/config.example.php   Vorlage für config/config.php (nicht im Repository)
database/migrations/        SQL-Migrationen, in Dateinamen-Reihenfolge
deploy/apache/              Apache-vHost mit HTTPS
public/                     DocumentRoot: index.php, CSS, JS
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
  Telephony/                Fachregeln (Kurzwahlen, SIP-Passwörter)
  Controller/, View/, Navigation/
templates/                  PHP-Templates
tests/Unit, tests/Integration
```

## Installation (Entwicklung)

Voraussetzungen: PHP 8.2+ mit `pdo_mysql` und `mbstring`, Composer, MariaDB 10.6+ oder MySQL 8.

```bash
composer install
cp config/config.example.php config/config.php     # Datenbankzugang eintragen
bin/cx key:generate                                  # Ausgabe als app_key in config/config.php eintragen

mysql -u root -e "CREATE DATABASE centralexchange CHARACTER SET utf8mb4;
  CREATE USER 'centralexchange'@'localhost' IDENTIFIED BY '…';
  GRANT ALL ON centralexchange.* TO 'centralexchange'@'localhost';"

bin/cx migrate
bin/cx user:create admin admin@example.at system_admin   # zeigt das Passwort einmalig an

php -S 127.0.0.1:8080 -t public public/index.php           # nur Entwicklung
```

Für den Betrieb liegt unter `deploy/apache/` ein vHost mit HTTPS-Zwang. Ein Installationsskript für ein frisches Debian/Ubuntu (NF-BED-05) folgt zusammen mit der Asterisk-Anbindung.

## Tests und Codierrichtlinie

```bash
vendor/bin/phpcs      # PSR-12
vendor/bin/phpunit    # Unit-Tests

# Integrationstests gegen eine leere Test-Datenbank (wird dabei komplett geleert!)
CX_TEST_DSN="mysql:host=127.0.0.1;dbname=cx_test" CX_TEST_USER=cx CX_TEST_PASSWORD=… vendor/bin/phpunit
```

Die GitHub-Action in `.github/workflows/ci.yml` führt beides mit PHP 8.2 und 8.3 gegen MariaDB 11.4 aus.

## Nächste Schritte

1. Asterisk-Anbindung: `ps_endpoints`/`ps_auths`/`ps_aors` als Views auf `extensions` und `trunks`, `AmiEngine` für Live-Status und Reload, Wählplan für interne Gespräche und Notrufe.
2. Verwaltungsseiten für Nebenstellen und SIP-Trunks (F-ADM-01) inklusive CSV-Import (F-ADM-02).
3. Installationsskript und webbasierter Installer (NF-BED-05, NF-BED-03), danach Backup (F-ADM-05).
