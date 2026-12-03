<?php

// Englisch: E-Mail-Versand (Einstellungen > E-Mail, Benachrichtigungen, SMTP).
return [
    // Einstellungen > E-Mail
    'Postausgangsserver (SMTP)' => 'Outgoing mail server (SMTP)',
    'Die Telefonanlage verschickt E-Mails über den Mailserver Ihrer Firma oder Ihres Providers, z. B. Microsoft 365, Google Workspace oder den Server Ihres Webhosters.'
        => 'The phone system sends email through your company\'s or provider\'s mail server, e.g. Microsoft 365, Google Workspace or your web host\'s server.',
    'E-Mail-Versand einschalten' => 'Enable sending email',
    'SMTP-Server' => 'SMTP server',
    'STARTTLS (meist Port 587)' => 'STARTTLS (usually port 587)',
    'SSL/TLS (meist Port 465)' => 'SSL/TLS (usually port 465)',
    'keine (nur im internen Netz)' => 'none (internal network only)',
    'Zertifikat des Servers prüfen (nur für interne Server mit eigenem Zertifikat abschalten)'
        => 'Verify the server certificate (only switch off for internal servers with their own certificate)',
    'Leer lassen, wenn der Server ohne Anmeldung annimmt.' => 'Leave empty if the server accepts mail without login.',
    'Gespeichertes Passwort löschen' => 'Delete stored password',
    'Absenderadresse' => 'Sender address',
    'Viele Server verlangen, dass sie zum Benutzernamen passt.' => 'Many servers require it to match the username.',
    'Absendername' => 'Sender name',
    'Was per E-Mail verschickt wird' => 'What is sent by email',
    'Neue Sprachnachrichten mit Aufnahme im Anhang an die E-Mail-Adresse der Nebenstelle'
        => 'New voicemails, with the recording attached, to the extension\'s email address',
    'Verpasste Anrufe an Nebenstellen, die das eingeschaltet haben (Nebenstellen > Bearbeiten)'
        => 'Missed calls to extensions that have switched this on (Extensions > Edit)',
    'Systembenachrichtigungen an' => 'System notifications to',
    'Eine Adresse je Zeile. Zum Beispiel fehlgeschlagene Sicherungen, ablaufendes Zertifikat, Ausfälle der Anlage.'
        => 'One address per line. For example failed backups, an expiring certificate, system outages.',
    'Melden ab' => 'Report from',
    'Warnungen und Fehler' => 'Warnings and errors',
    'nur Fehler' => 'Errors only',
    'Meldungen aus dem Ereignisprotokoll, höchstens eine E-Mail pro Minute.'
        => 'Entries from the event log, at most one email per minute.',
    'Testnachricht' => 'Test message',
    'Speichert die Einstellungen und schickt sofort eine Testnachricht. Bei einem Fehler erscheint die Antwort des Servers.'
        => 'Saves the settings and sends a test message right away. If it fails, the server\'s response is shown.',
    'Empfänger' => 'Recipient',
    'Speichern und Testnachricht senden' => 'Save and send test message',
    'Warteschlange: {queued} wartend, {failed} nicht zustellbar (14 Tage aufbewahrt).'
        => 'Queue: {queued} waiting, {failed} undeliverable (kept for 14 days).',
    'Letzter Fehler: {error}' => 'Last error: {error}',
    'Gespeichert, aber die Telefonanlage konnte nicht neu geladen werden: {error}'
        => 'Saved, but the phone system could not be reloaded: {error}',
    'Testnachricht von {app}' => 'Test message from {app}',
    'Diese Testnachricht bestätigt, dass die Telefonanlage E-Mails über {host} verschicken kann.'
        => 'This test message confirms that the phone system can send email through {host}.',
    'Gesendet von {user} am {time}.' => 'Sent by {user} on {time}.',
    'Gespeichert, aber die Testnachricht konnte nicht verschickt werden: {error}'
        => 'Saved, but the test message could not be sent: {error}',
    'Gespeichert. Testnachricht an {to} verschickt.' => 'Saved. Test message sent to {to}.',

    // Nebenstellen
    'Für Sprachnachrichten und verpasste Anrufe per E-Mail (Einstellungen > E-Mail)'
        => 'For voicemails and missed calls by email (Settings > Email)',
    'Verpasste Anrufe per E-Mail melden' => 'Report missed calls by email',

    // Prüfung der Einstellungen
    'Ungültige E-Mail-Adresse: {value}' => 'Invalid email address: {value}',
    'Ungültige Absenderadresse: {value}' => 'Invalid sender address: {value}',
    'Ungültiger SMTP-Server: {value}' => 'Invalid SMTP server: {value}',
    'Der Port muss zwischen 1 und 65535 liegen.' => 'The port must be between 1 and 65535.',
    'Benutzername oder Passwort enthalten ungültige Zeichen.' => 'Username or password contain invalid characters.',
    'Der Absendername darf höchstens 80 Zeichen haben, ohne ; " < > [ ] und Backslash.'
        => 'The sender name may have at most 80 characters, without ; " < > [ ] and backslash.',
    'Höchstens {max} Empfänger für Systembenachrichtigungen.' => 'At most {max} recipients for system notifications.',
    'Zum Einschalten braucht es den SMTP-Server und die Absenderadresse.'
        => 'To switch it on, enter the SMTP server and the sender address.',
    'Zuerst SMTP-Server und Absenderadresse eintragen.' => 'Enter the SMTP server and sender address first.',

    // Warteschlange und SMTP
    'Warteschlange {dir} fehlt.' => 'Queue {dir} is missing.',
    'Warteschlange {dir} ist nicht beschreibbar.' => 'Queue {dir} is not writable.',
    'Die Nachricht ist zu groß.' => 'The message is too large.',
    'Die Nachricht hat kein gültiges Format.' => 'The message is not in a valid format.',
    'Die E-Mail hat keinen Empfänger.' => 'The email has no recipient.',
    'Keine Verbindung zu {host}:{port}: {error}' => 'No connection to {host}:{port}: {error}',
    'Zeitüberschreitung oder TLS-Fehler' => 'timeout or TLS error',
    'Der Server bietet kein STARTTLS an. Verschlüsselung „SSL/TLS“ oder „keine“ wählen.'
        => 'The server does not offer STARTTLS. Choose “SSL/TLS” or “none” as encryption.',
    'TLS-Aushandlung fehlgeschlagen. Ist das Zertifikat des Servers gültig?'
        => 'TLS negotiation failed. Is the server\'s certificate valid?',
    'Der Server bietet keine Anmeldung an. Benutzername leer lassen oder Verschlüsselung prüfen.'
        => 'The server does not offer login. Leave the username empty or check the encryption.',
    'Der Server bietet weder AUTH PLAIN noch AUTH LOGIN an.' => 'The server offers neither AUTH PLAIN nor AUTH LOGIN.',
    'Anmeldung am SMTP-Server abgelehnt: {reply}' => 'The SMTP server rejected the login: {reply}',
    'Verbindung zum SMTP-Server unterbrochen.' => 'Connection to the SMTP server was interrupted.',
    'Zeitüberschreitung: Der SMTP-Server antwortet nicht.' => 'Timeout: the SMTP server does not respond.',
    'Der SMTP-Server meldet: {reply}' => 'The SMTP server reports: {reply}',

    // Benachrichtigungen
    '{app}: {level} – {message}' => '{app}: {level} – {message}',
    '{app}: {count} neue Meldungen' => '{app}: {count} new alerts',
    'Die Telefonanlage {app} meldet:' => 'The phone system {app} reports:',
    'Alle Meldungen stehen im Ereignisprotokoll auf dem Dashboard.' => 'All entries are in the event log on the dashboard.',
    'Diese Nachricht wurde automatisch erstellt. Empfänger und Schweregrad: Einstellungen > E-Mail.'
        => 'This message was created automatically. Recipients and severity: Settings > Email.',
    'Verpasster Anruf von {caller}' => 'Missed call from {caller}',
    '{count} verpasste Anrufe' => '{count} missed calls',
    'Hallo {name},' => 'Hello {name},',
    'auf Ihrer Nebenstelle {number} wurde ein Anruf nicht angenommen:'
        => 'a call to your extension {number} was not answered:',
    'auf Ihrer Nebenstelle {number} wurden {count} Anrufe nicht angenommen:'
        => '{count} calls to your extension {number} were not answered:',
    'Die Anrufliste steht im Webclient unter „Anrufe“.' => 'Your call history is in the web client under “Calls”.',
];
