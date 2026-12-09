# Umstieg von 3CX: Sicherung übernehmen

Unter **Backup und Wiederherstellung > Aus 3CX übernehmen** (`/backup/import-3cx`) liest TX9 eine Sicherung von 3CX Version 18 ein. Nur Systemadministratoren dürfen das.

![Vorschau des 3CX-Imports](import-3cx.png)

## Ablauf

1. In 3CX unter *Sicherung* eine Sicherung erstellen und die ZIP-Datei herunterladen.
2. In TX9 hochladen. Ist die Datei größer als das Upload-Limit von PHP, auf dem Server einlesen:
   `sudo bin/tx9 import:3cx 3CXScheduledBackup.zip`. Danach geht es im Webinterface weiter.
3. Die Vorschau zeigt je Bereich jeden Eintrag mit Status **neu**, **schon vorhanden** oder **nicht übertragbar** und Hinweise, was dabei verloren geht. Neue Einträge sind vorausgewählt.
4. **Ausgewählte übernehmen** legt die Einträge an und erzeugt die Asterisk-Konfiguration neu. Das Ergebnis und ein Bericht (Textdatei) bleiben sichtbar, bis die nächste Sicherung hochgeladen wird.

Es wird nur ergänzt: Was es in TX9 mit gleicher Nummer oder gleichem Namen schon gibt, bleibt unverändert. Ein zweiter Durchlauf mit derselben Sicherung legt also nichts doppelt an.

## Was übernommen wird

| 3CX | TX9 | Hinweise |
| --- | --- | --- |
| Nebenstellen | Nebenstellen | Name, E-Mail, aktiv, Mailbox mit PIN (4–12 Ziffern, sonst neu), Aufzeichnung, Anrufer-ID, Klingeldauer, Umleitungen des Profils „Verfügbar“ bei besetzt, keine Annahme und nicht angemeldet (an Nebenstelle oder extern, extern mit Amtsholung). SIP-Zugangsdaten werden neu erzeugt (NF-SEC-02). Haben alle 3CX-Nebenstellen dieselbe Länge und TX9 noch keine Nebenstellen, wird die Länge der Kurzwahl angepasst. |
| Gruppen | Gruppen | Mitglieder; `__DEFAULT__` heißt „3CX-Standardgruppe“. Rollen und Rechte nicht. |
| Klingelgruppen | Klingelgruppen | Hunt/Prioritized → nacheinander, sonst alle gleichzeitig; Ziel ohne Annahme. Strategie *Paging* wird eine Durchsage-Gruppe. |
| Warteschlangen | Warteschlangen | Strategie, Klingeldauer, Wartezeit, Nachbearbeitung, Agenten, Überlaufziel. |
| Sprachmenüs | Sprachmenüs | Ansage, Zeitüberschreitung, Tasten. Menüs ohne Tasten (z. B. das 3CX-Feiertagsmenü) werden zur Ansage „abspielen, dann auflegen“. Interne 3CX-Menüs (PIN-Schutz, Rückruf aus der Warteschlange) entfallen. |
| Mailbox-Begrüßungen | Ansagen-Bibliothek | Die Mailbox selbst spielt weiter die Standardansage. |
| SIP-Provider + Leitung | SIP-Trunk | Registrar, Proxy, Port, Benutzer und Passwort, Anrufer-ID, gleichzeitige Gespräche, Codecs, SRTP. Der erste Trunk wird Notruf-Trunk. Die Webmeeting-Brücke und ISDN/Analog-Gateways nicht. |
| Eingehende Regeln | Durchwahlen | „Basierend auf DID“ ergibt die Rufnummer, „Alle Anrufe“ alle übrigen Rufnummern der Leitung. Anderes Ziel außerhalb der Geschäftszeiten → Geschäftszeiten „3CX Geschäftszeiten (bitte prüfen)“ (Mo–Fr 8–17 Uhr mit österreichischen Feiertagen), weil die Sicherung keine Geschäftszeiten enthält. Eigenes Feiertagsziel gibt es in TX9 nicht. |
| Ausgehende Regeln | Ausgehende Regeln | Präfixe, Längen, bis zu drei Trunks, Umschreibung des ersten Trunks. Notruf-Regeln entfallen (TX9 wählt Notrufe selbst), Regeln mit Präfix `+` ebenso. Einschränkung auf Nebenstellen/Gruppen entfällt. In TX9 wird mit Amtsholung gewählt. |
| Telefone | Telefone | Yealink, Snom und Grandstream mit MAC, Modell und Nebenstelle; neues Provisionierungs-Passwort. Funktionstasten und Einstellungen nicht. |
| Firmentelefonbuch | Kontakte | Nur wenn die Sicherung es enthält (bei v18 meist leer; dann als CSV aus 3CX exportieren). |

## Was nicht übertragbar ist

Anrufliste, Chats, Aufzeichnungen, Lizenz, 3CX-FQDN und Zertifikate, SMTP-Server, die IP-Sperrliste der Einbruchserkennung, gemeinsame Parkplätze, Konferenz-Einwahl, Fax-Nebenstelle, Statusprofile, Funktionstasten und Provisionierungsdateien. Die Vorschau und der Bericht nennen jeweils, was in der Sicherung davon enthalten ist, und wo man es in TX9 einrichtet.

## Aufbau einer 3CX-v18-Sicherung

Die ZIP-Datei enthält:

- `<Nummer>Db.xml`: die Konfiguration (`PhoneSystem` mit `Parameters`, `Gateways`, `Tenants/Tenant` mit `Groups`, `OutboundRules` und `DN` mit `Extension`, `ExternalLine`, `RingGroup`, `Queue`, `IVR`, `ParkExtension` …). Nur diese Datei und die darin genannten Ansagen werden gelesen.
- `httpprompts/`, `ivrprompts/`, `vmailprompts/<Nebenstelle>/`: Ansagen (WAV) und Mailbox-Begrüßungen (`greetings.xml`).
- `DbTables/*.csv`: Anrufliste, Chat, Berichte. Nur gezählt, nicht gelesen.
- `provisioning/`, `Certificates/`, `ChatFiles/`, `ReportsLogo/`: werden ignoriert.

## Sicherheit

- Die Konfiguration wird ohne DTD und externe Entitäten gelesen, Größen sind begrenzt, Dateinamen aus dem Archiv werden nie als Pfad verwendet.
- Das ZIP wird nach dem Lesen gelöscht. Der Schnappschuss (mit Trunk-Passwort und Mailbox-PINs) liegt bis zur Übernahme mit Rechten 0600 unter `var/import-3cx/` und wird nach Übernahme, Verwerfen oder spätestens nach 24 Stunden gelöscht.
- Lizenzschlüssel, Mail-Passwort, SIP-Passwörter der Nebenstellen, Telefon-Einstellungen, Anrufliste und Chats landen gar nicht erst im Schnappschuss.
- Vorschau, Bericht und Revisionsprotokoll zeigen keine Zugangsdaten.
