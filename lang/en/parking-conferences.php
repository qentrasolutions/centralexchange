<?php

// Englisch: Anruf parken und Audio-Konferenzräume (Admin und Webclient).

return [
    // Parken
    'Parken' => 'Call parking',
    'Parkplatz' => 'Parking lot',
    'Gespräch an die Parknummer weiterverbinden (oder an {code} für den ersten Parkplatz): Der Anrufer '
        . 'wartet mit Musik auf der ersten freien Parkposition. Wer die Position wählt, übernimmt das '
        . 'Gespräch. Positionen als Funktionstaste am Telefon zeigen, ob dort jemand wartet.'
        => 'Transfer a call to the park number (or to {code} for the first parking lot): the caller waits '
        . 'with music on the first free parking slot. Whoever dials the slot takes over the call. Slots on '
        . 'a phone\'s function key show whether someone is waiting there.',
    'Nicht abgeholt' => 'Not picked up',
    'Parknummer' => 'Park number',
    'Hierhin weiterverbinden, um zu parken.' => 'Transfer calls here to park them.',
    'Erste Parkposition' => 'First parking slot',
    'Anzahl Parkpositionen' => 'Number of parking slots',
    'Parkdauer in Sekunden' => 'Parking time in seconds',
    'Danach kommt der Anrufer zurück.' => 'After that, the caller comes back.',
    'Zurück zu dem, der geparkt hat' => 'Back to whoever parked the call',
    'Dort klingeln (Sekunden)' => 'Ring there (seconds)',
    'Danach an' => 'Then to',
    'Wenn niemand abhebt oder „zurück“ aus ist.' => 'If nobody answers or “back” is turned off.',
    'Parkpositionen' => 'Parking slots',
    'Parkdauer' => 'Parking time',
    'Ohne „Zurück zu dem, der geparkt hat“ braucht es ein Ziel, sonst würde der Anrufer aufgelegt.'
        => 'Without “Back to whoever parked the call” a destination is needed, otherwise the caller would be '
        . 'hung up on.',
    'Die Nummer {number} ist eine Parkposition von „{name}“.' => 'The number {number} is a parking slot of “{name}”.',
    'Die Parkpositionen {first} bis {last} müssen gleich viele Ziffern haben.'
        => 'Parking slots {first} to {last} must have the same number of digits.',
    'Die Parknummer darf nicht zwischen den Parkpositionen liegen.'
        => 'The park number must not lie within the parking slots.',
    'Die Parkpositionen {first} bis {last} überschneiden sich mit der Nummer {number}.'
        => 'Parking slots {first} to {last} overlap with the number {number}.',
    'Die Parkpositionen {first} bis {last} überschneiden sich mit „{name}“.'
        => 'Parking slots {first} to {last} overlap with “{name}”.',
    'Anruf parken' => 'Park call',
    'Gespräch an {code} weiterverbinden: Der Anrufer wartet auf der ersten freien Parkposition, '
        . 'abholen durch Wählen der Position (z. B. 701).'
        => 'Transfer the call to {code}: the caller waits on the first free parking slot; pick up by dialling '
        . 'the slot (e.g. 701).',
    'Geparkte Anrufe' => 'Parked calls',
    'Abholen' => 'Pick up',
    'Geparkt: {who}' => 'Parked: {who}',
    'Geparkt. Abholen über die Parkposition oben.' => 'Parked. Pick up via the parking slot at the top.',
    'Parken nicht möglich.' => 'Parking not possible.',

    // Konferenzräume
    'Konferenzräume' => 'Conference rooms',
    'Konferenzraum' => 'Conference room',
    'Konferenzen' => 'Conferences',
    'Telefonkonferenzen: Alle wählen die Nummer des Raums und geben die PIN ein. Moderatoren steuern die '
        . 'Konferenz am Telefon (Taste * für das Menü) oder im Webclient. Von außen erreichbar als Ziel '
        . 'einer eingehenden Regel oder eines Sprachmenüs.'
        => 'Audio conferences: everybody dials the room number and enters the PIN. Moderators control the '
        . 'conference on the phone (* for the menu) or in the web client. Reachable from outside as the '
        . 'destination of an inbound rule or a voice menu.',
    'Höchstens Teilnehmer' => 'Maximum participants',
    'Anzahl der Teilnehmer ansagen' => 'Announce number of participants',
    'Wartemusik, solange man allein ist' => 'Music on hold while alone',
    'Teilnehmer-PIN' => 'Participant PIN',
    'Nur Ziffern. Leer = ohne PIN.' => 'Digits only. Empty = no PIN.',
    'Moderatoren-PIN' => 'Moderator PIN',
    'Nur Ziffern. Wer sie eingibt, ist Moderator.' => 'Digits only. Whoever enters it is a moderator.',
    'Moderatoren' => 'Moderators',
    'Diese Nebenstellen kommen ohne PIN als Moderator hinein.' => 'These extensions join as moderator without a PIN.',
    'Teilnehmer warten auf einen Moderator' => 'Participants wait for a moderator',
    'Konferenz endet, wenn der letzte Moderator geht' => 'Conference ends when the last moderator leaves',
    'Höchstens' => 'Maximum',
    'ohne PIN' => 'without PIN',
    'mit PIN' => 'with PIN',
    '„{field}“ darf nur Ziffern enthalten.' => '“{field}” may only contain digits.',
    'Teilnehmer-PIN und Moderatoren-PIN müssen verschieden sein.'
        => 'Participant PIN and moderator PIN must be different.',
    'Teilnehmer können nur auf einen Moderator warten, wenn es eine Moderatoren-PIN oder '
        . 'Moderatoren-Nebenstellen gibt.'
        => 'Participants can only wait for a moderator if there is a moderator PIN or moderator extensions.',
    'Konferenzraum nicht gefunden.' => 'Conference room not found.',
    'Nur Moderatoren dürfen die Konferenz steuern.' => 'Only moderators may control the conference.',
    'Unbekannte Aktion.' => 'Unknown action.',
    'Der Teilnehmer ist nicht mehr in der Konferenz.' => 'The participant is no longer in the conference.',
    'Einladen nicht möglich: {reason}' => 'Inviting not possible: {reason}',
    'In „{name}“ einladen' => 'Invite to “{name}”',
    'Die Nummer wird angerufen und kommt nach dem Abheben in die Konferenz.'
        => 'The number is called and joins the conference after answering.',
    'Einladen' => 'Invite',
    '{number} wird angerufen.' => 'Calling {number}.',
    'Es gibt keine Konferenzräume.' => 'There are no conference rooms.',
    'leer' => 'empty',
    '1 Teilnehmer' => '1 participant',
    '{count} Teilnehmer' => '{count} participants',
    'gesperrt' => 'locked',
    'Konferenz entsperren' => 'Unlock conference',
    'Konferenz sperren' => 'Lock conference',
    'Moderator' => 'Moderator',
    'stumm' => 'muted',
    'Am Telefon öffnet * in der Konferenz das Menü: 1 stumm, 4/6 leiser/lauter hören, 8 verlassen; '
        . 'Moderatoren: 2 sperren, 3 letzten entfernen.'
        => 'On the phone, * opens the conference menu: 1 mute, 4/6 listen quieter/louder, 8 leave; '
        . 'moderators: 2 lock, 3 remove the last one.',
];
