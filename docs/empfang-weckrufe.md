# Empfang und Weckrufe

Die Ansicht **Empfang** im Webclient ist für Konten mit der Rolle „Empfang / Vermittlung“ die Startansicht. System- und Telefonie-Administratoren sehen sie ebenfalls.

## Vermittlungsplatz

- Alle Nebenstellen erscheinen als Tasten mit Zustand und Gesprächspartner. Filter und Suche funktionieren wie in der Team-Ansicht.
- Ist ein eigenes Gespräch verbunden, stellt ein Klick auf eine Taste und dann „Durchstellen“ den Anrufer durch. Das läuft über die Anlage (AMI `BlindTransfer`) und klappt deshalb auch am Tischtelefon.
- „Rückfrage“ ruft die Nebenstelle im Browser an und hält den Anrufer. „Durchstellen“ unter „Mein Gespräch“ verbindet danach beide.
- Klingelt eine Nebenstelle, holt „Heranholen“ den Anruf mit dem Funktionscode für gezieltes Heranholen (Standard `**`).
- Parken legt den Anrufer auf den ersten Parkplatz. Abholen geht über die Liste „Geparkt“.

## Weckrufe

1. Im Empfang „Weckruf stellen“ wählen oder eine Nebenstelle anklicken und „Weckruf“ wählen.
2. Uhrzeit, optional Datum, Wiederholung (einmalig, täglich, werktags) und Notiz eintragen.
3. Zur eingestellten Zeit klingelt die Nebenstelle auf allen Geräten, auch bei „Nicht stören“. Taste **1** bestätigt, Taste **2** schlummert.
4. Ohne Bestätigung ruft die Anlage erneut an. Nach dem letzten Versuch ist der Weckruf im Empfang rot markiert, und das Ereignisprotokoll meldet ihn (TX9-8001).

Die Einstellungen liegen unter **Einstellungen > Weckrufe**: Anrufversuche, Abstand zwischen den Versuchen, Schlummerdauer, Klingeldauer und Ansage. Die mitgelieferten Asterisk-Ansagen sind englisch. Für Deutsch eine eigene Ansage in die Ansagen-Bibliothek laden, zum Beispiel: „Guten Morgen, das ist Ihr Weckruf. Zum Bestätigen drücken Sie die 1, zum Schlummern die 2.“

## Cron-Job `wakeup:run`

Weckrufe ruft der Befehl `bin/tx9 wakeup:run` an. Der Cron-Dienst startet ihn jede Minute. Ohne diesen Job klingelt kein Weckruf.

### Neuinstallation und Update

`install.sh` schreibt `/etc/cron.d/tx9-telephony` aus `deploy/cron/tx9-telephony.template` bei jedem Lauf neu. Nach dem Update auf diese Version reicht deshalb:

```sh
cd /pfad/zum/checkout && git pull && sudo ./install.sh
```

Das spielt auch die Datenbank-Migration `0025_reception_wakeup.sql` ein.

### Von Hand einrichten

Wer `install.sh` nicht erneut ausführen will, ergänzt in `/etc/cron.d/tx9-telephony` diese Zeile. Benutzer und Pfad an die eigene Installation anpassen (Standard: `www-data`, `/opt/tx9`):

```
* * * * * www-data /usr/bin/php /opt/tx9/bin/tx9 wakeup:run >>/var/log/tx9-telephony.log 2>&1
```

Danach die Migration einspielen:

```sh
sudo -u www-data php /opt/tx9/bin/tx9 migrate
```

### Prüfen

- Unter **Einstellungen > Weckrufe** zeigt die Karte „Dienst für Weckrufe“ den Zustand: „läuft“, „steht“ (letzter Lauf über 3 Minuten her) oder „noch nie gelaufen“, dazu den Zeitpunkt des letzten Laufs.
- Läuft der Dienst nicht, sieht der Empfang im Bereich „Weckrufe“ einen roten Hinweis.
- Von Hand starten: `sudo -u www-data php /opt/tx9/bin/tx9 wakeup:run`. Der Befehl gibt nur etwas aus, wenn er angerufen oder ein Ergebnis ausgewertet hat.
- Protokoll: `/var/log/tx9-telephony.log`, Zeilen mit „Weckrufe:“.

### Ablauf im Detail

| Schritt | Was passiert |
| --- | --- |
| Fällig | Asterisk ruft über `Local/<nr>@tx9-wakeup-ring` an, nach dem Abheben läuft `tx9-wakeup`. |
| Ergebnis | Der Wählplan schreibt `confirmed` oder `snooze` in die Asterisk-Datenbank (`tx9-wakeup/<id>`). Der nächste Lauf liest es aus. |
| Keine Antwort | Nach Klingeldauer plus 75 Sekunden zählt der Versuch als unbeantwortet, der nächste folgt nach dem eingestellten Abstand. |
| Zu spät | Ist ein Weckruf über 30 Minuten überfällig (Server war aus), wird nicht mehr angerufen, sondern „nicht bestätigt“ gemeldet. |
| Wiederholung | Täglich und werktags bekommen nach dem Ergebnis gleich den nächsten Termin. |
