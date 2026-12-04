# Knotenverbund testen (2–3 VMs im LAN)

Kurzanleitung, um den Knotenverbund (Lastenheft M-KNO, B-SW-01/02) neben dem bestehenden Testsystem in einem normalen LAN auszuprobieren.

## Aufbau

| VM | Adresse (Beispiel) | Knotenkennung | Nummernbereich |
| --- | --- | --- | --- |
| A | 10.0.0.11 | `knoten-a` | `41` (41000–41999) |
| B | 10.0.0.12 | `knoten-b` | `42` |
| C (optional) | 10.0.0.13 | `knoten-c` | `43` |

Jede VM ist eine normale CENX-Installation (`sudo ./install.sh`, Ubuntu 24.04). Die Nebenstellen jedes Knotens beginnen mit seinem Bereich, also z. B. 41100 und 41101 auf A, 42100 auf B. Die Bereiche dürfen sich nicht überschneiden.

Voraussetzungen:

- Jede VM hat eine eigene IP-Adresse. Die Knoten erkennen sich bei SIP an der Absender-IP; zwei Knoten hinter derselben Adresse funktionieren nicht.
- Die Uhren weichen höchstens 5 Minuten voneinander ab (NTP genügt). Ältere Meldungen werden verworfen.
- Zwischen den Knoten sind 443/tcp (Abgleich), der SIP-Port (Standard 5060 udp/tcp) und 10000–20000/udp (Sprache) offen. Wer unter **Einstellungen > Netzwerk und Server-Firewall** „Webinterface erreichbar aus“ eingeschränkt hat, nimmt die Adressen der anderen Knoten dort mit auf.
- Ein Zertifikat ist nicht nötig. Der Abgleich ist selbst verschlüsselt und signiert, das Zertifikat der Gegenstelle wird nicht geprüft.

## Einrichten

1. **Auf A:** Admin > **Knotenverbund**. Knotenkennung `knoten-a`, Name, Adresse `10.0.0.11`, eigener Nummernbereich `41`. **Neuen Schlüssel erzeugen**, „Knotenverbund einschalten“, Speichern. Den Verbundschlüssel kopieren.
2. **Auf B (und C):** dasselbe mit eigener Kennung, Adresse und Bereich, aber den **Schlüssel von A** einfügen. Er muss auf allen Knoten gleich sein.
3. **Nachbarn bekannt machen:** auf A unter **Standortverbindungen** eine Verbindung zu B anlegen: Adresse `10.0.0.12`, Haken „CENX-Knoten im Verbund“, Kosten 10. Vorwahl, Nummernbereich und Zugang bleiben leer. Eine Richtung reicht: B lernt A aus der ersten Meldung, C lernt A über B.
4. Nach höchstens einer Minute steht auf allen Knoten unter **Knotenverbund** „Dienst läuft“, und die Tabelle zeigt die anderen Knoten als „erreichbar“ mit Weg, Laufzeit und Nummern.

Im Terminal:

```bash
sudo -u www-data php /opt/cenx/bin/cenx mesh:status        # Knoten, Zustand, Weg, Nummern
sudo -u www-data php /opt/cenx/bin/cenx mesh:run --once -v # ein Durchlauf mit Ausgabe
tail -f /var/log/cenx-mesh.log                             # Protokoll des Dienstes
asterisk -rx 'database show cenxroute'                     # aktuelle Wegetabelle in Asterisk
asterisk -rx 'pjsip show endpoints' | grep cenx-node       # SIP-Verbindungen zu den Knoten
```

## Testfälle

| # | Schritt | Erwartung |
| --- | --- | --- |
| 1 | Von 41100 (A) die 42100 (B) anrufen, und umgekehrt | Es klingelt, Sprache in beide Richtungen. Die Anrufer-ID ist 41100. |
| 2 | Nur mit 3 VMs: Verbindung A–C nicht anlegen, nur A–B und B–C. Von A die 43100 anrufen | Der Anruf läuft über B (Weg „knoten-b → knoten-c“ in der Tabelle auf A). |
| 3 | Auf A im Firmentelefonbuch einen Kontakt anlegen, eine Nummer auf die Sperrliste setzen, einen Funktionscode ändern | Innerhalb von etwa 10 Sekunden auf B und C sichtbar. Ereignis CENX-7004 im Ereignisprotokoll. |
| 4 | **Trennung:** auf B `sudo iptables -I INPUT -s 10.0.0.11 -j DROP; sudo iptables -I OUTPUT -d 10.0.0.11 -j DROP` (oder den Netzwerkadapter der VM trennen) | Nach etwa 30 Sekunden ist A auf B „nicht erreichbar“ (Ereignis CENX-7002) und umgekehrt. Interne Gespräche auf jedem Knoten gehen weiter. Ein Anruf von B zur 41100 hört sofort die Ansage („All circuits are busy now …“ oder die gewählte Ansage). |
| 5 | Während der Trennung denselben Kontakt auf A und auf B unterschiedlich ändern | Nach der Wiedervereinigung gilt auf beiden die jüngere Änderung; Ereignis CENX-7003 (Konflikt) nennt den Eintrag. |
| 6 | **Wiedervereinigung:** `sudo iptables -D INPUT -s 10.0.0.11 -j DROP; sudo iptables -D OUTPUT -d 10.0.0.11 -j DROP` | Innerhalb von 10–20 Sekunden wieder „erreichbar“ (CENX-7001), Anrufe gehen wieder durch, die Daten gleichen sich ab. Kein Eingriff, kein Neustart. |
| 7 | **Ausweich-Knoten:** auf A unter Knotenverbund > Notbetrieb „Ausweich-Knoten“ = `knoten-b`. Ein Tischtelefon von A neu provisionieren (Telefone > Konfiguration neu laden) | Das Telefon hat B als zweiten SIP-Server (Yealink: Server 2, Snom: Identität 2, Grandstream: zweiter Proxy). Auf B gibt es danach die Gast-Endpunkte `asterisk -rx 'pjsip show endpoints'`. |
| 8 | A ausschalten (oder wie in 4 trennen, aber für das Telefon erreichbar lassen) | Nach spätestens etwa 2 Minuten meldet sich das Telefon bei B an und behält die Nummer 41100. Von B und C aus ist die 41100 erreichbar (`database show cenxroute` auf B zeigt `local:…`), der Notruf geht über die Trunks von B. |
| 9 | Smartphone: im Webclient von A unter Einstellungen den QR-Code neu einlesen (Linphone) | Linphone hat ein zweites Konto auf B. Fällt A aus, nimmt das zweite Konto Anrufe an. |
| 10 | A wieder einschalten | Das Telefon kehrt zu A zurück, B gibt die 41100 wieder ab. |

## Bekannte Grenzen

- Abgeglichen werden Firmentelefonbuch, Funktionscodes und Sperrliste. Gruppen, Nebenstellen und Trunks bleiben je Knoten, weil sie an lokale Nebenstellen gebunden sind.
- Als Zeitpunkt einer Änderung gilt der Moment, in dem der Dienst sie bemerkt (alle paar Sekunden), nicht die Sekunde des Speicherns.
- Linphone wählt ausgehend immer über das Standardkonto. Ist der eigene Knoten weg, muss man das Konto in Linphone umstellen oder das zweite als Standard setzen.
- Die Ausweich-Einstellungen für Yealink, Snom und Grandstream sind nach Herstellerdoku gesetzt, aber noch nicht an echten Geräten geprüft. Bitte bei Test 7 und 8 genau hinsehen.
- Die Standardansage ist englisch (Asterisk-Grundausstattung). Eine eigene Ansage lässt sich unter Notbetrieb wählen.
- Wird ein Knoten mit **Entfernen** aus der Liste genommen, gelten seine Nummern als unbekannt statt als nicht erreichbar, bis er sich wieder meldet.
