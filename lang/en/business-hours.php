<?php

// Englisch: Geschäftszeiten (Eingehende Regeln > Geschäftszeiten), Öffnungszeiten,
// Pausen, Feiertage und Schließtage.

return [
    'Feiertag' => 'Holiday',
    'Jede Rufnummer des Anschlusses führt auf ein Ziel. Ein Durchwahlblock deckt alle Nummern einer Stammnummer '
        . 'ab: die Durchwahl wählt die Nebenstelle mit derselben Nummer. Mit Geschäftszeiten gehen Anrufe außerhalb '
        . 'der Geschäftszeiten an ein anderes Ziel. Unbekannte Nummern werden abgewiesen.'
        => 'Every number of the line leads to a destination. A DID block covers all numbers of a main number: the '
        . 'extension digits select the extension with the same number. With business hours, calls outside business '
        . 'hours go to a different destination. Unknown numbers are rejected.',
    'Geschäftszeiten' => 'Business hours',
    '– immer geöffnet –' => '– always open –',
    'Ansage außerhalb der Geschäftszeiten' => 'Announcement outside business hours',
    'Ziel außerhalb der Geschäftszeiten' => 'Destination outside business hours',
    'Öffnungszeiten und Pausen je Wochentag, gesetzliche Feiertage und eigene Feiertage oder Schließtage. '
        . 'Eingehende Regeln und SIP-Trunks mit Geschäftszeiten leiten außerhalb dieser Zeiten an ein anderes Ziel. '
        . 'Mit *28 und der Nummer der Geschäftszeiten schaltet man am Telefon zwischen Automatik und Nachtbetrieb um.'
        => 'Opening hours and breaks per weekday, public holidays and your own holidays or closing days. Inbound '
        . 'rules and SIP trunks with business hours route calls outside these times to another destination. Dial '
        . '*28 and the number of the business hours on a phone to switch between automatic and night mode.',
    'Geschäftszeiten festlegen' => 'Set business hours',
    'Feiertage und Schließtage' => 'Holidays and closing days',
    'Öffnungszeiten und Pausen' => 'Opening hours and breaks',
    'Gesetzliche Feiertage in Österreich automatisch geschlossen' => 'Closed automatically on Austrian public holidays',
    'Neujahr, Heilige Drei Könige, Ostermontag, Staatsfeiertag, Christi Himmelfahrt, Pfingstmontag, Fronleichnam, '
        . 'Mariä Himmelfahrt, Nationalfeiertag, Allerheiligen, Mariä Empfängnis, Christtag, Stefanitag.'
        => 'New Year, Epiphany, Easter Monday, Labour Day, Ascension, Whit Monday, Corpus Christi, Assumption, '
        . 'National Day, All Saints, Immaculate Conception, Christmas Day, St. Stephen’s Day.',
    'Eigene Feiertage und Schließtage' => 'Own holidays and closing days',
    'Öffnungszeiten' => 'Opening hours',
    'Pausen' => 'Breaks',
    'nach Geschäftszeiten' => 'by business hours',
    'gesetzliche' => 'public',
    '{count} eigene' => '{count} own',
    '{name}: Die gewählte Ansage gibt es nicht mehr.' => '{name}: The selected announcement no longer exists.',
    'Höchstens {max} eigene Feiertage und Schließtage.' => 'At most {max} own holidays and closing days.',
    '– Standardansage –' => '– default announcement –',
    'Rufziel während der Geschäftszeiten' => 'Destination during business hours',
    'Rufziel außerhalb der Geschäftszeiten' => 'Destination outside business hours',
    'Gilt nur mit Geschäftszeiten, auch im Nachtbetrieb (Tag/Nacht-Umschaltung).'
        => 'Only applies with business hours, also in night mode (day/night switch).',
    'Geschäftszeiten für diesen Trunk' => 'Business hours for this trunk',
    'Öffnungszeiten, Pausen und Feiertage stehen unter Eingehende Regeln > Geschäftszeiten.'
        => 'Opening hours, breaks and holidays are under Inbound rules > Business hours.',
    'An Feiertagen und Schließtagen der Geschäftszeiten abspielen, danach geht der Anruf an das Rufziel außerhalb '
        . 'der Geschäftszeiten. Eine eigene Ansage des Feiertags hat Vorrang.'
        => 'Played on holidays and closing days of the business hours; the call then goes to the destination '
        . 'outside business hours. A holiday’s own announcement takes precedence.',
    'Die Feiertagsansage braucht Geschäftszeiten: erst dort stehen die Feiertage.'
        => 'The holiday announcement needs business hours: that is where the holidays are defined.',
    'Außerhalb der Geschäftszeiten: {target}. Geschäftszeiten „{schedule}“ (Mo–Fr 8–17 Uhr, Feiertage) bitte '
        . 'anpassen.'
        => 'Outside business hours: {target}. Please adjust the business hours “{schedule}” (Mon–Fri 8 am–5 pm, '
        . 'holidays).',
    'Eigenes Feiertagsziel ({target}) gibt es in TX9 nicht; an Feiertagen gilt das Ziel außerhalb der '
        . 'Geschäftszeiten.'
        => 'TX9 has no separate holiday destination ({target}); on holidays the destination outside business '
        . 'hours applies.',
    'Die Sicherung enthält keine Geschäftszeiten. Regeln mit eigenem Ziel außerhalb der Geschäftszeiten bekommen '
        . 'die Geschäftszeiten „{name}“.'
        => 'The backup contains no business hours. Rules with their own destination outside business hours get the '
        . 'business hours “{name}”.',
    '{count} eigene Feiertage aus 3CX bitte unter Geschäftszeiten > Feiertage und Schließtage eintragen '
        . '(österreichische Feiertage kennt TX9).'
        => 'Please enter the {count} custom holidays from 3CX under Business hours > Holidays and closing days '
        . '(TX9 knows the Austrian public holidays).',
    'Ungültige Uhrzeit: {time} (Beispiel: 12:00)' => 'Invalid time: {time} (example: 12:00)',
    'Ungültiges Datum: {date} (Beispiel: 24.12.2026)' => 'Invalid date: {date} (example: 2026-12-24)',
    'Bitte eine Bezeichnung für den Feiertag eintragen.' => 'Please enter a name for the holiday.',
    'Die Bezeichnung „{name}“ ist zu lang oder enthält Steuerzeichen.'
        => 'The name “{name}” is too long or contains control characters.',
    '{name}: Bitte ein Datum eintragen.' => '{name}: Please enter a date.',
    '{name}: Das Ende liegt vor dem Beginn.' => '{name}: The end is before the start.',
    '{name}: Ein jährlicher Zeitraum darf höchstens ein halbes Jahr lang sein.'
        => '{name}: A yearly period may be at most half a year long.',
    'ganztägig' => 'all day',
    'ab {time}' => 'from {time}',
    '{code} + Nummer der Geschäftszeiten schaltet Nachtbetrieb ein oder aus.'
        => '{code} + number of the business hours switches night mode on or off.',
    'Gilt sofort, ohne die Geschäftszeiten zu ändern. Am Telefon: {code} und die Nummer der Geschäftszeiten '
        . 'schaltet Nachtbetrieb ein oder aus.'
        => 'Takes effect immediately without changing the business hours. On a phone: {code} and the number of the '
        . 'business hours switches night mode on or off.',
    'In diesen Zeiträumen gilt geschlossen, auch während der Öffnungszeiten. Anrufe hören die Ansage des Feiertags '
        . '(sonst die Feiertagsansage des SIP-Trunks bzw. die Ansage außerhalb der Geschäftszeiten) und gehen an das '
        . 'Ziel außerhalb der Geschäftszeiten.'
        => 'During these periods the business is closed, even within opening hours. Callers hear the holiday’s '
        . 'announcement (otherwise the trunk’s holiday announcement or the announcement outside business hours) and '
        . 'go to the destination outside business hours.',
    'Neu' => 'New',
    'Alle auswählen' => 'Select all',
    'Datum' => 'Date',
    'Uhrzeit' => 'Time',
    'Jährlich' => 'Yearly',
    '{name} auswählen' => 'Select {name}',
    'Noch keine eigenen Feiertage oder Schließtage. Mit „Neu“ z. B. Betriebsurlaub oder den 24.12. ab 12:00 '
        . 'eintragen.'
        => 'No own holidays or closing days yet. Use “New” to add e.g. a company holiday or 24 Dec from 12:00.',
    'Feiertag oder Schließtag eintragen' => 'Add holiday or closing day',
    'Feiertag oder Schließtag ändern' => 'Edit holiday or closing day',
    'z. B. Betriebsurlaub' => 'e.g. company holiday',
    'Datum (erster Tag)' => 'Date (first day)',
    'Bis einschließlich' => 'Until (inclusive)',
    'Leer = nur dieser eine Tag.' => 'Empty = this day only.',
    'Ganztägig' => 'All day',
    'Beginn am ersten Tag' => 'Start on the first day',
    'Ende am letzten Tag' => 'End on the last day',
    'Leer = bis Tagesende.' => 'Empty = until the end of the day.',
    'Jedes Jahr wiederholen' => 'Repeat every year',
    'Ansagen stehen unter Ansagen. Standard: Feiertagsansage des SIP-Trunks oder Ansage außerhalb der '
        . 'Geschäftszeiten.'
        => 'Announcements are managed under Announcements. Default: the trunk’s holiday announcement or the '
        . 'announcement outside business hours.',
    'Änderungen an Zeiten und Feiertagen gelten erst nach „Speichern“.'
        => 'Changes to times and holidays take effect after “Save”.',
    'Öffnungszeiten am {day}' => 'Opening hours on {day}',
    'keine Pause' => 'no break',
    'Pausen am {day}' => 'Breaks on {day}',
    'Außerhalb der Öffnungszeiten und während der Pausen gilt geschlossen: Anrufe gehen dann an das Ziel außerhalb '
        . 'der Geschäftszeiten der eingehenden Regel bzw. des SIP-Trunks.'
        => 'Outside opening hours and during breaks the business is closed: calls then go to the destination '
        . 'outside business hours of the inbound rule or SIP trunk.',
    'Festlegen' => 'Set',
    'Zeitspannen durch Komma getrennt, z. B. 08:00-12:00, 13:00-17:00. Leer = geschlossen bzw. keine Pause.'
        => 'Time ranges separated by commas, e.g. 08:00-12:00, 13:00-17:00. Empty = closed or no break.',
    'Zeitspanne hinzufügen' => 'Add time range',
    'Für Mo–Fr übernehmen' => 'Apply to Mon–Fri',
    'von' => 'from',
    'Zeitspanne entfernen' => 'Remove time range',
    'Verwenden lassen sich Ansagen in Sprachmenüs, bei eingehenden Regeln (Begrüßung und Ansage außerhalb der '
        . 'Geschäftszeiten), bei Feiertagen der Geschäftszeiten, in Klingelgruppen, in Warteschlangen (Begrüßung und '
        . 'wiederkehrende Ansage) und als Ziel „Ansage, dann auflegen“.'
        => 'Announcements can be used in IVR menus, in inbound rules (greeting and announcement outside business '
        . 'hours), for holidays of the business hours, in ring groups, in queues (greeting and periodic '
        . 'announcement) and as the destination “Announcement, then hang up”.',
    'z. B. Büro Wien' => 'e.g. Vienna office',
];
