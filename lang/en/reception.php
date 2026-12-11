<?php

// Englisch: Empfang (Vermittlungsplatz) und Weckrufe, Webclient und Einstellungen.

return [
    'Empfang' => 'Reception',
    'Die Anlage hat abgelehnt: {reason}' => 'The PBX refused: {reason}',
    'Dieser Weckruf lässt sich nicht mehr ändern.' => 'This wake-up call can no longer be changed.',
    'Die Empfangsansicht ist der Rolle Empfang vorbehalten.' => 'The reception view is reserved for the reception role.',
    'Dieses Gespräch ist nicht (mehr) Ihres.' => 'This call is not (or no longer) yours.',
    'Weckruf' => 'Wake-up call',
    'Weckrufe' => 'Wake-up calls',
    'Weckruf stellen' => 'Set wake-up call',
    'Nur System- und Telefonie-Administratoren dürfen das ändern.'
        => 'Only system and telephony administrators may change this.',
    '{field}: bitte eine Zahl von {min} bis {max}.' => '{field}: please enter a number from {min} to {max}.',
    'Anrufversuche' => 'Call attempts',
    'Abstand zwischen den Versuchen (Minuten)' => 'Interval between attempts (minutes)',
    'Schlummern (Minuten)' => 'Snooze (minutes)',
    'Klingeldauer (Sekunden)' => 'Ring time (seconds)',
    'Einmalig' => 'Once',
    'Werktags (Mo–Fr)' => 'Weekdays (Mon–Fri)',
    'Unbekannte Wiederholung.' => 'Unknown repetition.',
    'Bitte eine Uhrzeit wie 06:30 angeben.' => 'Please enter a time such as 06:30.',
    'Diese Nebenstelle gibt es nicht.' => 'This extension does not exist.',
    'Ungültiges Datum.' => 'Invalid date.',
    'Der Zeitpunkt liegt in der Vergangenheit.' => 'This time is in the past.',
    'zu spät, nicht mehr angerufen' => 'too late, not called any more',
    '{count} offen' => '{count} pending',
    'Weckrufe stellt der Empfang im Webclient (Ansicht „Empfang“, Rolle Empfang / Vermittlung). Zur eingestellten '
        . 'Zeit klingelt die Nebenstelle auf allen Geräten, auch bei „Nicht stören“. Taste 1 bestätigt, Taste 2 '
        . 'schlummert. Ohne Bestätigung ruft die Anlage noch einmal an; nach dem letzten Versuch sieht der Empfang '
        . 'den Weckruf rot markiert und das Ereignisprotokoll meldet ihn.'
        => 'Reception sets wake-up calls in the web client ("Reception" view, role Reception / switchboard). At the '
        . 'set time the extension rings on all devices, even with "Do not disturb". Key 1 confirms, key 2 snoozes. '
        . 'Without confirmation the PBX calls again; after the last attempt reception sees the wake-up call marked '
        . 'red and the event log reports it.',
    'Mitgelieferte Ansage von Asterisk' => 'Asterisk\'s built-in prompt',
    'Eigene Ansage aus der Ansagen-Bibliothek, z. B. „Guten Morgen, das ist Ihr Weckruf. Zum Bestätigen drücken Sie '
        . 'die 1, zum Schlummern die 2.“ Sie wird bis zu dreimal wiederholt, solange keine Taste kommt. Die '
        . 'mitgelieferte Ansage ist englisch.'
        => 'Your own prompt from the prompt library, e.g. "Good morning, this is your wake-up call. Press 1 to '
        . 'confirm, 2 to snooze." It is repeated up to three times until a key is pressed. The built-in prompt is '
        . 'in English.',
    'Legende' => 'Legend',
    'Frei' => 'Free',
    'Mein Gespräch' => 'My call',
    'Geparkt' => 'Parked',
    'Kein verbundenes Gespräch zum Vermitteln.' => 'No connected call to transfer.',
    'Verbunden mit {name}.' => 'Transferred to {name}.',
    'Kein Gespräch. Anruf annehmen (Browser oder Tischtelefon), dann eine Nebenstelle anklicken, um '
        . 'weiterzuverbinden.'
        => 'No call. Answer a call (browser or desk phone), then click an extension to transfer.',
    'Geparkt. Abholen rechts unter „Geparkt“.' => 'Parked. Pick up on the right under "Parked".',
    'wird vermittelt' => 'being transferred',
    'Rückfrage läuft. Gehaltenen Anrufer jetzt durchstellen?' => 'Consultation in progress. Put the held caller through now?',
    'Durchstellen' => 'Put through',
    'Lädt …' => 'Loading …',
    'mit {who}' => 'with {who}',
    'Rückfrage' => 'Consult',
    'Heranholen von {name}' => 'Pick up from {name}',
    'Niemand geparkt.' => 'Nobody parked.',
    'Kein Parkplatz eingerichtet.' => 'No parking lot set up.',
    'heute' => 'today',
    'morgen' => 'tomorrow',
    'Keine Weckrufe. Eine Nebenstelle anklicken oder „Weckruf stellen“.'
        => 'No wake-up calls. Click an extension or "Set wake-up call".',
    'ruft an (Versuch {n})' => 'calling (attempt {n})',
    'bestätigt {time}' => 'confirmed {time}',
    'nicht bestätigt' => 'not confirmed',
    'storniert' => 'cancelled',
    'schlummert bis {time}' => 'snoozing until {time}',
    'nächster Versuch {time}' => 'next attempt {time}',
    'geplant' => 'scheduled',
    'zuletzt nicht bestätigt' => 'last time not confirmed',
    'Weckruf stornieren' => 'Cancel wake-up call',
    'Weckruf storniert.' => 'Wake-up call cancelled.',
    'Aus der Liste entfernen' => 'Remove from list',
    'Nebenstelle wählen …' => 'Choose extension …',
    'z. B. Zimmer 12, bitte zweimal klingeln' => 'e.g. room 12, please ring twice',
    'Datum (leer: nächstes Mal)' => 'Date (empty: next time)',
    'Wiederholung' => 'Repeat',
    'Notiz' => 'Note',
    'Die Nebenstelle klingelt auf allen Geräten. Taste 1 bestätigt, Taste 2 schlummert {minutes} Minuten. Ohne '
        . 'Bestätigung wird wiederholt, danach ist der Weckruf hier rot markiert.'
        => 'The extension rings on all devices. Key 1 confirms, key 2 snoozes for {minutes} minutes. Without '
        . 'confirmation it is repeated, after that the wake-up call is marked red here.',
    'Weckruf gestellt: {when}.' => 'Wake-up call set: {when}.',
    'Dienst für Weckrufe' => 'Wake-up call service',
    'läuft' => 'running',
    'steht' => 'stopped',
    'noch nie gelaufen' => 'never ran',
    'Zuletzt gelaufen: {time}' => 'Last run: {time}',
    'Weckrufe ruft der Befehl bin/tx9 wakeup:run an, den der Cron-Dienst jede Minute startet. install.sh richtet '
        . 'ihn in /etc/cron.d/tx9-telephony ein, auch beim Update. Läuft er nicht, klingelt kein Weckruf, und der '
        . 'Empfang sieht einen roten Hinweis.'
        => 'Wake-up calls are placed by the command bin/tx9 wakeup:run, which cron starts every minute. install.sh '
        . 'sets it up in /etc/cron.d/tx9-telephony, also on updates. If it does not run, no wake-up call rings and '
        . 'reception sees a red notice.',
    'Der Dienst läuft nicht. Auf dem Server als root einmal install.sh aus dem aktuellen Stand ausführen oder diese '
        . 'Zeile in /etc/cron.d/tx9-telephony ergänzen (Benutzer und Pfad anpassen):'
        => 'The service is not running. On the server, run install.sh from the current version once as root, or add '
        . 'this line to /etc/cron.d/tx9-telephony (adjust user and path):',
    'Zum Prüfen: sudo -u www-data php /opt/tx9/bin/tx9 wakeup:run, danach diese Seite neu laden. Protokoll: '
        . '/var/log/tx9-telephony.log'
        => 'To check: sudo -u www-data php /opt/tx9/bin/tx9 wakeup:run, then reload this page. Log: '
        . '/var/log/tx9-telephony.log',
    'Der Dienst für Weckrufe läuft nicht. Gestellte Weckrufe klingeln erst, wenn ein Administrator ihn einrichtet '
        . '(Einstellungen > Weckrufe).'
        => 'The wake-up call service is not running. Wake-up calls only ring once an administrator sets it up '
        . '(Settings > Wake-up calls).',
];
