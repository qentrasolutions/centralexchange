<?php

// Englisch: Fax (Faxboxen, Faxjournal, Einstellungen, Webclient, E-Mails, Mail-to-Fax).

return [
    // Admin: Faxboxen
    'Fax' => 'Fax',
    'Faxbox' => 'Fax box',
    'Faxboxen' => 'Fax boxes',
    'Faxjournal' => 'Fax log',
    'Fax-Einstellungen' => 'Fax settings',
    'Einstellungen gespeichert.' => 'Settings saved.',
    'Eine Faxbox empfängt Faxe, wenn eine eingehende Regel sie als Ziel hat, und schickt sie als PDF '
        . 'per E-Mail. Mitglieder sehen die Faxe im Webclient und senden von dort PDF-Dateien als Fax.'
        => 'A fax box receives faxes when an inbound rule uses it as destination and emails them as PDF. '
        . 'Members see the faxes in the web client and send PDF files as faxes from there.',
    'z. B. Buchhaltung' => 'e.g. Accounting',
    'Optional, z. B. für ein Faxgerät am Analogadapter. Von außen über eine eingehende Regel.'
        => 'Optional, e.g. for a fax machine on an analog adapter. From outside via an inbound rule.',
    'Absenderkennung' => 'Station ID',
    'Erscheint bei der Gegenstelle (CSID/TSI), meist die eigene Faxnummer. Ziffern, + und Leerzeichen.'
        => 'Shown to the remote side (CSID/TSI), usually your own fax number. Digits, + and spaces.',
    'PDF an diese E-Mail-Adressen' => 'Send PDF to these email addresses',
    'Mehrere Adressen durch Komma trennen. Versand über Einstellungen > E-Mail.'
        => 'Separate several addresses with commas. Sent via Settings > Email.',
    'PDF auch an die E-Mail-Adressen der Mitglieder' => 'Also send the PDF to the members\' email addresses',
    'Mitglieder dürfen aus dieser Box senden' => 'Members may send from this box',
    'Kopfzeile' => 'Header line',
    'z. B. Muster GmbH' => 'e.g. Example Ltd',
    'Steht oben auf jeder gesendeten Seite. Umlaute werden umschrieben.'
        => 'Printed at the top of every sent page. Umlauts are transliterated.',
    'Rufnummer beim Senden' => 'Caller number when sending',
    'Leer = Standard-Rufnummer des Trunks.' => 'Empty = default number of the trunk.',
    'Mitglieder (sehen die Faxe im Webclient)' => 'Members (see the faxes in the web client)',
    'Neue Faxe' => 'New faxes',
    'Bitte Mitglieder oder eine E-Mail-Adresse angeben, sonst kommt kein Fax an.'
        => 'Please add members or an email address, otherwise no fax will arrive.',

    // SIP-Trunks
    'Fax über T.38' => 'Fax via T.38',
    'Nur einschalten, wenn der Anbieter T.38 unterstützt. Ohne T.38 gehen Faxe als Audio über '
        . 'G.711 (A-law/µ-law muss bei den Codecs stehen).'
        => 'Only enable if the provider supports T.38. Without T.38 faxes are sent as audio over '
        . 'G.711 (A-law/µ-law must be among the codecs).',

    // Faxjournal
    'Filtern' => 'Filter',
    'Versuche' => 'Attempts',
    'Noch keine Faxe.' => 'No faxes yet.',
    'per E-Mail' => 'via email',
    'nächster Versuch {time}' => 'next attempt {time}',
    'Ansehen' => 'View',
    'Erneut senden' => 'Send again',
    'empfangen' => 'received',
    'wartet' => 'waiting',
    'wird gesendet' => 'sending',
    'neuer Versuch geplant' => 'retry scheduled',
    'gesendet' => 'sent',
    'fehlgeschlagen' => 'failed',
    'abgebrochen' => 'cancelled',
    'Das Fax wird erneut gesendet.' => 'The fax will be sent again.',
    'Die Sendung wurde abgebrochen.' => 'The transmission was cancelled.',

    // Einstellungen
    'Der E-Mail-Versand ist noch nicht eingerichtet (Einstellungen > E-Mail). Empfangene Faxe liegen bis dahin nur im Webclient und im Faxjournal.'
        => 'Sending email is not set up yet (Settings > Email). Until then received faxes are only in the web client and the fax log.',
    'Versuche je Fax' => 'Attempts per fax',
    'Minuten bis zum nächsten Versuch' => 'Minutes until the next attempt',
    'Gleichzeitige Sendungen' => 'Simultaneous transmissions',
    'Bei besetzt, keiner Annahme oder Abbruch wird es nach der eingestellten Zeit erneut versucht. Den Stand zeigt das Faxjournal und der Webclient.'
        => 'If busy, unanswered or interrupted, it is retried after the set time. The fax log and the web client show the status.',
    'Übertragung' => 'Transmission',
    'Fehlerkorrektur (ECM)' => 'Error correction (ECM)',
    'Höchste Übertragungsrate' => 'Maximum transmission rate',
    'T.38 wird je SIP-Trunk eingeschaltet. Ohne T.38 laufen Faxe als Audio über G.711; bei Abbrüchen hilft oft 9600 bit/s.'
        => 'T.38 is enabled per SIP trunk. Without T.38 faxes run as audio over G.711; if transmissions break off, 9600 bit/s often helps.',
    'Aufbewahrung' => 'Retention',
    'Aufbewahrung in Tagen' => 'Retention in days',
    'Danach werden Faxe samt PDF gelöscht. 0 = nicht automatisch löschen.'
        => 'Afterwards faxes and their PDFs are deleted. 0 = never delete automatically.',
    'Mail-to-Fax' => 'Mail-to-fax',
    'Eine E-Mail mit PDF-Anhang an <faxnummer>@<faxdomain> geht als Fax hinaus. Der Mailserver übergibt solche E-Mails an „bin/cenx fax:mail“ (Anleitung im README). Absender muss ein Benutzerkonto sein, das Mitglied einer Faxbox mit Senderecht ist; mit [Name der Box] im Betreff wird eine bestimmte Box gewählt.'
        => 'An email with a PDF attachment to <faxnumber>@<faxdomain> is sent as a fax. The mail server hands such emails to "bin/cenx fax:mail" (see README). The sender must be a user account that is a member of a fax box allowed to send; [Box name] in the subject selects a specific box.',
    'Mail-to-Fax einschalten' => 'Enable mail-to-fax',
    'Kennwort im Betreff (empfohlen)' => 'Password in the subject (recommended)',
    'Absenderadressen lassen sich fälschen. Mit Kennwort geht nur eine E-Mail hinaus, deren Betreff es enthält.'
        => 'Sender addresses can be forged. With a password, only emails whose subject contains it are sent.',
    '{label}: bitte eine Zahl von {min} bis {max} angeben.' => '{label}: please enter a number from {min} to {max}.',
    'Ungültige Übertragungsrate.' => 'Invalid transmission rate.',
    'Das Kennwort für Mail-to-Fax hat 6 bis 40 Zeichen (Buchstaben, Ziffern, - und _).'
        => 'The mail-to-fax password has 6 to 40 characters (letters, digits, - and _).',

    // Versand und Empfang
    'Aus dieser Faxbox dürfen Sie nicht senden.' => 'You may not send from this fax box.',
    'Die PDF-Datei ist größer als 20 MB.' => 'The PDF file is larger than 20 MB.',
    'Bitte eine PDF-Datei auswählen.' => 'Please choose a PDF file.',
    'Bitte eine externe Faxnummer mit Vorwahl angeben, z. B. 01 234 56 78 oder +49 30 1234567.'
        => 'Please enter an external fax number with area code, e.g. 01 234 56 78 or +49 30 1234567.',
    'Die Faxbox gibt es nicht mehr.' => 'The fax box no longer exists.',
    'Aus der Faxbox „{name}“ darf nicht gesendet werden.' => 'Sending from the fax box "{name}" is not allowed.',
    'Ein Fax hat höchstens {max} Seiten.' => 'A fax has at most {max} pages.',
    'Das Fax wird gerade gesendet oder ist schon fertig.' => 'The fax is being sent right now or is already finished.',
    'Nur fehlgeschlagene oder abgebrochene Sendungen lassen sich wiederholen.'
        => 'Only failed or cancelled transmissions can be repeated.',
    'Das Dokument zu diesem Fax ist nicht mehr vorhanden.' => 'The document of this fax no longer exists.',
    'Verbindung während der Übertragung getrennt.' => 'Connection dropped during the transmission.',
    'Keine Verbindung zustande gekommen.' => 'No connection could be established.',
    'Zeitüberschreitung bei der Übertragung.' => 'The transmission timed out.',
    'Asterisk konnte den Anruf nicht starten: {error}' => 'Asterisk could not start the call: {error}',
    'Das Verzeichnis {dir} fehlt oder ist nicht beschreibbar.' => 'The directory {dir} is missing or not writable.',
    'Anruf beendet, bevor ein Fax übertragen wurde.' => 'Call ended before a fax was transmitted.',
    'Übertragung fehlgeschlagen.' => 'Transmission failed.',
    'Gegenstelle ist kein Faxgerät oder nicht kompatibel ({error}).'
        => 'The remote side is not a fax machine or not compatible ({error}).',
    'Übertragung fehlgeschlagen ({error}).' => 'Transmission failed ({error}).',
    'Besetzt.' => 'Busy.',
    'Keine Annahme.' => 'No answer.',
    'Nummer nicht erreichbar oder Leitung überlastet.' => 'Number unreachable or line congested.',
    'Kein Trunk erreichbar.' => 'No trunk reachable.',
    'Wahl nicht möglich: Berechtigung, Sperre oder kein Trunk.'
        => 'Cannot dial: permission, block or no trunk.',
    'Verbindung fehlgeschlagen ({status}).' => 'Connection failed ({status}).',

    // E-Mails
    'Fax von {from} an {box} ({pages} Seiten)' => 'Fax from {from} to {box} ({pages} pages)',
    "Neues Fax für {box}.\n\nVon: {from}\nKennung: {station}\nSeiten: {pages}\nEmpfangen: {time}\n\n"
        . "Das Fax hängt als PDF an und liegt auch im Webclient unter „Fax“.\n\n-- \n{app}\n"
        => "New fax for {box}.\n\nFrom: {from}\nStation ID: {station}\nPages: {pages}\nReceived: {time}\n\n"
        . "The fax is attached as PDF and is also available in the web client under \"Fax\".\n\n-- \n{app}\n",
    'Fax an {number} gesendet ({pages} Seiten)' => 'Fax to {number} sent ({pages} pages)',
    'Fax an {number} nicht gesendet' => 'Fax to {number} not sent',
    "Faxbox: {box}\nEmpfänger: {number}\nDokument: {name}\nSeiten: {pages}\nVersuche: {attempts}\n"
        . "Ergebnis: {result}\n\n-- \n{app}\n"
        => "Fax box: {box}\nRecipient: {number}\nDocument: {name}\nPages: {pages}\nAttempts: {attempts}\n"
        . "Result: {result}\n\n-- \n{app}\n",

    // Mail-to-Fax
    'Mail-to-Fax ist ausgeschaltet (Fax > Einstellungen).' => 'Mail-to-fax is switched off (Fax > Settings).',
    'Die Empfängeradresse enthält keine Faxnummer.' => 'The recipient address contains no fax number.',
    'Das Kennwort für Mail-to-Fax fehlt im Betreff.' => 'The mail-to-fax password is missing in the subject.',
    'Der Absender {from} ist kein Benutzerkonto der Anlage.' => 'The sender {from} is not a user account of the PBX.',
    'Der Absender {from} darf aus keiner Faxbox senden.' => 'The sender {from} may not send from any fax box.',
    'Die E-Mail hat keinen PDF-Anhang.' => 'The email has no PDF attachment.',

    // Umwandlung
    'Keine PDF-Datei angegeben.' => 'No PDF file given.',
    'Die Datei ist kein PDF.' => 'The file is not a PDF.',
    'Ghostscript fehlt auf dem Server (Paket ghostscript).' => 'Ghostscript is missing on the server (package ghostscript).',
    'Das PDF ließ sich nicht in ein Fax umwandeln: {error}' => 'The PDF could not be converted into a fax: {error}',
    'Das PDF hat keine Seiten.' => 'The PDF has no pages.',
    'tiff2pdf fehlt auf dem Server (Paket libtiff-tools).' => 'tiff2pdf is missing on the server (package libtiff-tools).',
    'Das empfangene Fax ließ sich nicht in ein PDF umwandeln: {error}'
        => 'The received fax could not be converted into a PDF: {error}',
    'unbekannter Fehler' => 'unknown error',

    // Webclient
    'Empfangen' => 'Received',
    'Gesendet' => 'Sent',
    'Fax senden' => 'Send fax',
    'Kein Faxzugang' => 'No fax access',
    'Sie sind noch keiner Faxbox zugeordnet. Ein Administrator kann Ihre Nebenstelle unter Fax als Mitglied eintragen.'
        => 'You are not assigned to a fax box yet. An administrator can add your extension as a member under Fax.',
    'Faxboxen: {list}' => 'Fax boxes: {list}',
    'Keine Faxe.' => 'No faxes.',
    'an {box}' => 'to {box}',
    'aus {box}' => 'from {box}',
    '{count} Seiten' => '{count} pages',
    '1 Seite' => '1 page',
    'Versuch {n} von {max}' => 'attempt {n} of {max}',
    'Sendung abbrechen' => 'Cancel transmission',
    'Sendung an {number} abbrechen?' => 'Cancel the transmission to {number}?',
    'Faxnummer' => 'Fax number',
    'PDF-Datei (höchstens {mb} MB)' => 'PDF file (at most {mb} MB)',
    'Das PDF wird auf A4 umgerechnet und gesendet. Bei besetzt oder ohne Annahme versucht es die Anlage erneut.'
        => 'The PDF is scaled to A4 and sent. If busy or unanswered, the PBX tries again.',
    'Fax an {number} wird gesendet.' => 'Fax to {number} is being sent.',
];
