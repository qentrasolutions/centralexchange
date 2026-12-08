<?php

// Englisch: Notrufnummern (Ausgehende Regeln > Notrufnummern), Benachrichtigung, Webclient.

return [
    'Notrufnummern' => 'Emergency numbers',
    'Notrufnummer' => 'Emergency number',
    'Notrufe' => 'Emergency calls',
    'Notruf' => 'Emergency call',
    'Angelegt: {list}' => 'Created: {list}',
    'Nicht angelegt: {list}' => 'Not created: {list}',
    'Notrufe gehen immer durch: auch ohne Berechtigung für externe Gespräche, trotz Sperren, '
        . 'Beschränkungen und ausgehender Regeln, mit oder ohne Amtsholung ({prefix}112 wie 112). '
        . 'Fällt ein Trunk aus, geht der Notruf über den nächsten.'
        => 'Emergency calls always go through: even without permission for external calls, despite blocks, '
        . 'restrictions and outbound rules, with or without the outside line prefix ({prefix}112 as well as 112). '
        . 'If a trunk fails, the call goes out via the next one.',
    '– automatisch: Notruf-Trunk zuerst, dann alle –' => '– automatic: emergency trunk first, then all –',
    'Wege nach außen' => 'Routes',
    'Benachrichtigung' => 'Notification',
    'Rettung' => 'Ambulance',
    'So, wie sie gewählt wird, ohne Amtsholung.' => 'As dialled, without the outside line prefix.',
    'Nur für die Liste.' => 'Only for the list.',
    'Übertragene Rufnummer' => 'Transmitted number',
    'Damit die Leitstelle weiß, woher der Anruf kommt, z. B. die Stammnummer des Standorts. '
        . 'Leer = Rufnummer der Nebenstelle bzw. des Trunks. Rufnummernunterdrückung gilt nie.'
        => 'So the control centre knows where the call comes from, e.g. the main number of the site. '
        . 'Empty = number of the extension or trunk. Caller ID is never withheld.',
    'Trunk {n}' => 'Trunk {n}',
    'Die weiteren Trunks werden der Reihe nach versucht, wenn einer nicht erreichbar ist.'
        => 'The other trunks are tried in order if one cannot be reached.',
    'Bei Wahl dieser Nummer benachrichtigen' => 'Notify when this number is dialled',
    'E-Mail an' => 'Email to',
    'Mehrere durch Komma getrennt. Kommt innerhalb einer Minute (Einstellungen > E-Mail).'
        => 'Separate several with commas. Arrives within a minute (Settings > Email).',
    'Meldung im Webclient' => 'Alert in the web client',
    'Diese Nebenstellen sehen im Webclient sofort, wer gerade den Notruf gewählt hat.'
        => 'These extensions immediately see in the web client who has just dialled the emergency number.',
    'Trunk 1' => 'Trunk 1',
    'Trunk 2' => 'Trunk 2',
    'Trunk 3' => 'Trunk 3',
    'automatisch' => 'automatic',
    'wie Nebenstelle' => 'as extension',
    '{count} E-Mail' => '{count} email',
    '{count} Webclient' => '{count} web client',
    'Zu viele E-Mail-Adressen.' => 'Too many email addresses.',
    'Nach oben' => 'Move up',
    'Nach unten' => 'Move down',
    'Aktivieren' => 'Enable',
    'Deaktivieren' => 'Disable',
    'Die markierten Notrufnummern löschen? Sie werden dann wie normale Nummern gewählt.'
        => 'Delete the selected emergency numbers? They will then be dialled like normal numbers.',
    'Die markierten Notrufnummern deaktivieren? Sie werden dann wie normale Nummern gewählt.'
        => 'Disable the selected emergency numbers? They will then be dialled like normal numbers.',
    'Reihenfolge geändert.' => 'Order changed.',
    '{count} Notrufnummer(n) aktiviert.' => '{count} emergency number(s) enabled.',
    '{count} Notrufnummer(n) deaktiviert.' => '{count} emergency number(s) disabled.',
    '{count} Notrufnummer(n) gelöscht.' => '{count} emergency number(s) deleted.',
    'Die Nummer {number} ist schon intern vergeben.' => 'The number {number} is already used internally.',
    'Euronotruf' => 'European emergency number',
    'Feuerwehr' => 'Fire brigade',
    'Polizei' => 'Police',
    'Bergrettung' => 'Mountain rescue',
    'Ärztenotdienst' => 'Doctor on call',
    'Gasnotruf' => 'Gas emergency',
    'Rat auf Draht' => 'Helpline for children and young people',
    'Telefonseelsorge' => 'Crisis helpline',
    'Gesundheitsberatung' => 'Health advice line',
    'Euronotruf, Feuerwehr und Rettung' => 'European emergency number, fire brigade and ambulance',
    'Ärztlicher Bereitschaftsdienst' => 'Out-of-hours medical service',
    'Sanität' => 'Ambulance',
    'Rega' => 'Rega air rescue',
    'Vergiftungsnotfall' => 'Poisoning emergency',
    'Eine Notrufnummer hat 2 bis 15 Ziffern und beginnt nicht mit 0.'
        => 'An emergency number has 2 to 15 digits and does not start with 0.',
    'Notruf {label} gewählt von {who}' => 'Emergency number {label} dialled by {who}',
    '{who} hat den Notruf {label} gewählt.' => '{who} has dialled the emergency number {label}.',
    'Zeit: {time}' => 'Time: {time}',
    'Standort: {location}' => 'Location: {location}',
    'Bitte Einsatzkräfte empfangen und bei Bedarf Erste Hilfe leisten.'
        => 'Please meet the emergency services and give first aid if needed.',
    'Diese Nachricht wurde automatisch erstellt. Empfänger: Ausgehende Regeln > Notrufnummern.'
        => 'This message was created automatically. Recipients: Outbound rules > Emergency numbers.',
    'NOTRUF {label}: {who}' => 'EMERGENCY {label}: {who}',
    '{name} (Nebenstelle {number})' => '{name} (extension {number})',
    'Fehlende Nummern eines Landes ergänzen. Trunks, übertragene Rufnummer und Benachrichtigung kommen vom '
        . 'ersten Eintrag der Liste und lassen sich danach je Nummer ändern.'
        => 'Add missing numbers of a country. Trunks, transmitted number and notification are taken from the '
        . 'first entry of the list and can then be changed per number.',
    'alle angelegt' => 'all created',
    '{count} fehlen' => '{count} missing',
    'Ausgewählte anlegen' => 'Create selected',
    'Notruf {number} {label}: {who}' => 'Emergency call {number} {label}: {who}',
    'Notruf {number} {label}' => 'Emergency call {number} {label}',
    '{who} hat den Notruf gewählt.' => '{who} has dialled the emergency number.',
    'Notrufe gehen zuerst über diesen Trunk, wenn bei der Notrufnummer keine Trunks eingestellt sind.'
        => 'Emergency calls go out via this trunk first unless trunks are set for the emergency number.',
];
