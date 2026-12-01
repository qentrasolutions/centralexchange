<?php

// Englisch: zentrale Anrufbeschränkungen und Sperrliste mit Import/Export.
return [
    'Vorlagen und Länder' => 'Presets and countries',
    'Nichts ausgewählt oder schon angelegt.' => 'Nothing selected, or already added.',
    'Gesperrt: {list}' => 'Blocked: {list}',
    '{added} Nummern neu gesperrt, {updated} geändert, {skipped} schon vorhanden.'
        => '{added} numbers newly blocked, {updated} changed, {skipped} already present.',
    'Sperrliste importieren' => 'Import block list',
    'Anrufbeschränkung' => 'Call restriction',
    'Gesperrte Nummernbereiche gelten für alle Nebenstellen, auch wenn deren Berechtigung mehr erlaubt, und für '
        . 'Weiterleitungen nach außen. Ausnahmen lassen sich je Nebenstelle oder Gruppe festlegen. Präfixe ohne '
        . 'Amtsholung, international mit 00 (z. B. 0900 oder 0053). Notrufe sind nie betroffen.'
        => 'Blocked number ranges apply to every extension, even if its permission would allow more, and to '
        . 'forwards to external numbers. Exceptions can be set per extension or group. Prefixes without the '
        . 'outside-line digit, international ones with 00 (e.g. 0900 or 0053). Emergency calls are never affected.',
    'Einzelne Nummern sperren' => 'Block single numbers',
    'ein- und ausgehend' => 'inbound and outbound',
    'z. B. Mehrwertnummern' => 'e.g. premium-rate numbers',
    'Eingehend: Anrufer mit diesen Vorwahlen werden abgewiesen.'
        => 'Inbound: callers from these prefixes are rejected.',
    'Gesperrte Präfixe' => 'Blocked prefixes',
    'Durch Komma oder Zeilenumbruch getrennt. +49 wird als 0049 gespeichert.'
        => 'Separated by commas or line breaks. +49 is stored as 0049.',
    'Ausnahmen: Nebenstellen' => 'Exceptions: extensions',
    'Diese Nebenstellen dürfen trotzdem wählen (nur ausgehend; die Berechtigung der Nebenstelle gilt weiter).'
        => 'These extensions may still dial (outbound only; the extension\'s own permission still applies).',
    'Ausnahmen: Gruppen' => 'Exceptions: groups',
    'Ausnahmen' => 'Exceptions',
    '{list} und {count} weitere' => '{list} and {count} more',
    '{count} Nebenstellen' => '{count} extensions',
    '{count} Gruppen' => '{count} groups',
    'keine' => 'none',
    'Bitte mindestens einen Präfix angeben.' => 'Please enter at least one prefix.',
    'Höchstens {max} Präfixe je Eintrag.' => 'At most {max} prefixes per entry.',
    'Unbekanntes Land.' => 'Unknown country.',
    'Land: {country}' => 'Country: {country}',
    'Unbekannte Vorlage.' => 'Unknown preset.',
    'Wegewahl' => 'Routing',
    'Beschränkungen' => 'Restrictions',
    'Eingehend gesperrte Nummern werden abgewiesen, egal welche Rufnummer sie wählen; ausgehend gesperrte kann '
        . 'keine Nebenstelle anrufen. Mit „anonym“ werden Anrufe mit unterdrückter Nummer abgewiesen.'
        => 'Numbers blocked inbound are rejected whichever number they dial; numbers blocked outbound cannot be '
        . 'called by any extension. Use “anonym” to reject calls with a withheld number.',
    'Export' => 'Export',
    'Import' => 'Import',
    'nur eingehend' => 'inbound only',
    'nur ausgehend' => 'outbound only',
    'Sperren' => 'Block',
    'Mehrwertnummern (0900, 0901, 0930, 0931, 0939)' => 'Premium-rate numbers (0900, 0901, 0930, 0931, 0939)',
    'Kostenpflichtige Dienste mit frei festgelegtem Tarif, auch Erotik- und Gewinnspielnummern.'
        => 'Paid services with freely set rates, including adult and prize-draw lines.',
    'Dienste mit Tarifobergrenze (0810, 0820, 0821, 0828)' => 'Services with capped rates (0810, 0820, 0821, 0828)',
    'Service-Hotlines, die mehr als ein normales Gespräch kosten können.'
        => 'Service hotlines that can cost more than a normal call.',
    'Auskunftsdienste (118)' => 'Directory enquiries (118)',
    'Telefonauskünfte, die oft teuer weiterverbinden.' => 'Directory services that often connect onwards at high rates.',
    'Satellitentelefone und internationale Netze' => 'Satellite phones and international networks',
    'Inmarsat, Iridium, Thuraya und andere Netze ohne Land (+870, +881, +882, +883). Sehr hohe Minutenpreise.'
        => 'Inmarsat, Iridium, Thuraya and other networks without a country (+870, +881, +882, +883). '
        . 'Very high per-minute rates.',
    'Internationale Sonderdienste' => 'International special services',
    'Internationale Mehrwert- und Sondernummern (+979, +808, +878).'
        => 'International premium-rate and special numbers (+979, +808, +878).',
    'Häufige Ziele von Gebührenbetrug' => 'Frequent toll-fraud destinations',
    'Länder und Inselstaaten, die oft für Rückruf-Betrug („Ping-Anrufe“) und gekaperte Anlagen genutzt werden. '
        . 'Eine Auswahl, keine vollständige Liste.'
        => 'Countries and island states often used for callback scams (“wangiri”) and hijacked phone systems. '
        . 'A selection, not a complete list.',
    'Alle Auslandsgespräche' => 'All international calls',
    'Sperrt jedes Gespräch ins Ausland. Einzelne Nebenstellen oder Gruppen lassen sich als Ausnahme freigeben.'
        => 'Blocks every call abroad. Individual extensions or groups can be allowed as exceptions.',
    'Keine Rufnummer.' => 'No phone number.',
    'Unbekannte Richtung: {value}' => 'Unknown direction: {value}',
    'Vorlagen' => 'Presets',
    'Jede Vorlage wird als eigener Eintrag angelegt und lässt sich danach anpassen, abschalten oder mit '
        . 'Ausnahmen versehen.'
        => 'Each preset is added as its own entry, which you can then adjust, disable or give exceptions.',
    'angelegt' => 'added',
    'Länder' => 'Countries',
    'Gespräche in die ausgewählten Länder werden gesperrt, je Land ein Eintrag. Inlandsgespräche sind nie betroffen.'
        => 'Calls to the selected countries are blocked, one entry per country. Domestic calls are never affected.',
    'Land suchen' => 'Search country',
    'Land suchen …' => 'Search country …',
    'Ausgewählte sperren' => 'Block selected',
    'Eine Datei hochladen oder Nummern einfügen. Erkannt werden:'
        => 'Upload a file or paste numbers. Recognised formats:',
    'CSV mit Kopfzeile, Trennzeichen Semikolon oder Komma: number;direction;description (wie der Export, auch '
        . 'Rufnummer;Richtung;Grund)'
        => 'CSV with a header row, separated by semicolons or commas: number;direction;description (like the '
        . 'export; German Rufnummer;Richtung;Grund also works)',
    'Einfache Liste: eine Nummer pro Zeile, optional mit Grund nach einem Semikolon. Zeilen mit # werden '
        . 'übersprungen.'
        => 'Plain list: one number per line, optionally followed by a semicolon and a reason. Lines starting with '
        . '# are skipped.',
    'Datei (CSV oder Text)' => 'File (CSV or text)',
    'Sperren, wenn in der Datei nicht angegeben' => 'Block, if the file does not say',
    'oder Nummern einfügen' => 'or paste numbers',
    'Vorhandene Nummern mit Richtung und Grund aus der Datei überschreiben'
        => 'Overwrite existing numbers with the direction and reason from the file',
    'Aktuelle Liste exportieren' => 'Export current list',
    'Es gibt noch keine Gruppen.' => 'There are no groups yet.',
    'Alle Mitglieder dieser Gruppen dürfen trotzdem wählen.' => 'All members of these groups may still dial.',
];
