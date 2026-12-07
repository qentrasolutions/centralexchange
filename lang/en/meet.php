<?php

// Englisch: Videokonferenzen (Jitsi Meet).
return [
    // Einstellungen > Videokonferenzen
    'Videokonferenzen' => 'Video meetings',
    'Videokonferenz' => 'Video meeting',
    'Videokonferenzen mit Jitsi Meet' => 'Video meetings with Jitsi Meet',
    'Im Webclient legen Benutzer unter „Meet“ Video-Meetings an, betreten sie direkt im Browser und laden Gäste per Link ein. Einwahl per Telefon und reine Telefonkonferenzen laufen weiter über die Telefonanlage.'
        => 'In the web client, users create video meetings under “Meet”, join them right in the browser and invite guests by link. Phone dial-in and audio-only conferences keep running on the phone system.',
    'Videokonferenzen im Webclient anbieten' => 'Offer video meetings in the web client',
    'Adresse des Jitsi-Servers' => 'Jitsi server address',
    'Eigener Name für Jitsi, der im DNS auf diesen Server zeigt. Jitsi Meet:'
        => 'A separate name for Jitsi with a DNS record pointing to this server. Jitsi Meet:',
    'auf diesem Server installiert' => 'installed on this server',
    'nicht auf diesem Server' => 'not on this server',
    'Teilnehmer je Meeting' => 'Participants per meeting',
    'Teilnehmer je Meeting: {min} bis {max}.' => 'Participants per meeting: {min} to {max}.',
    'Empfohlen: 12. Mehr Personen brauchen deutlich mehr Bandbreite und Rechenleistung.'
        => 'Recommended: 12. More people need considerably more bandwidth and processing power.',
    'Gäste ohne Konto per Einladungslink zulassen' => 'Allow guests without an account via invitation link',
    'Firmenlogo im Meeting' => 'Company logo in meetings',
    'Jitsi zeigt dasselbe Logo wie das Webinterface und der Webclient. Austauschen unter Einstellungen > Logo und Kopfleiste.'
        => 'Jitsi shows the same logo as the admin interface and the web client. Replace it under Settings > Logo and top bar.',
    'Firmenlogo in Meetings anzeigen' => 'Show the company logo in meetings',
    'Zugang und Netzwerk' => 'Access and network',
    'Jitsi lässt nur hinein, wer ein von TX9 signiertes Token für genau diesen Raum hat. Läuft Jitsi auf einem anderen Server, dort dieselbe App-ID und dasselbe Geheimnis eintragen (Paket jitsi-meet-tokens).'
        => 'Jitsi only admits people holding a token signed by TX9 for exactly that room. If Jitsi runs on another server, enter the same app ID and secret there (package jitsi-meet-tokens).',
    'App-ID' => 'App ID',
    'Token-Geheimnis' => 'Token secret',
    'gesetzt, leer lassen = unverändert' => 'set, leave empty to keep',
    'mindestens 32 Zeichen' => 'at least 32 characters',
    'Neues Geheimnis erzeugen (laufende Meetings bleiben bestehen)' => 'Generate a new secret (running meetings continue)',
    'Medien-Port der Videobridge (UDP)' => 'Videobridge media port (UDP)',
    'Medien-Port' => 'Media port',
    'Im Router auf diesen Server weiterleiten. Liegt außerhalb der RTP-Ports der Telefonanlage.'
        => 'Forward it to this server in your router. It lies outside the RTP ports of the phone system.',
    'Die App-ID darf nur Buchstaben, Ziffern, Punkt, Binde- und Unterstrich enthalten.'
        => 'The app ID may only contain letters, digits, dot, hyphen and underscore.',
    'Das Token-Geheimnis muss mindestens 32 Zeichen lang sein, ohne Leerzeichen und Anführungszeichen.'
        => 'The token secret must be at least 32 characters long, without spaces or quotes.',
    'Der Medien-Port der Videobridge muss zwischen 1024 und 65535 liegen und frei sein.'
        => 'The videobridge media port must be between 1024 and 65535 and not in use.',
    'Zum Einschalten braucht es die Adresse des Jitsi-Servers und das Token-Geheimnis.'
        => 'To switch this on, the Jitsi server address and the token secret are required.',
    'Der Anwendungsschlüssel (app_key) fehlt in config.php.' => 'The application key (app_key) is missing in config.php.',
    'Gespeichert, aber Jitsi auf diesem Server konnte nicht angepasst werden.'
        => 'Saved, but Jitsi on this server could not be updated.',
    'Der Medien-Port {port} liegt im RTP-Bereich der Telefonanlage ({start}–{end}).'
        => 'Media port {port} lies within the RTP range of the phone system ({start}–{end}).',

    // Meetings
    'Videokonferenzen sind nicht eingerichtet.' => 'Video meetings are not set up.',
    'Meeting von {name}' => 'Meeting of {name}',
    'Meeting nicht gefunden.' => 'Meeting not found.',
    'Bitte einen Titel für das Meeting eingeben.' => 'Please enter a title for the meeting.',
    'Der Titel darf höchstens 120 Zeichen lang sein.' => 'The title may be at most 120 characters long.',

    // Einladung für Gäste
    'Einladung zur Videokonferenz' => 'Invitation to a video meeting',
    'Ihr Name' => 'Your name',
    'Meeting beitreten' => 'Join meeting',
    'Im nächsten Schritt fragt der Browser nach Kamera und Mikrofon.' => 'In the next step, your browser asks for camera and microphone access.',
    'Die Sitzung ist abgelaufen. Bitte erneut versuchen.' => 'Your session has expired. Please try again.',
    'Bitte einen Namen mit höchstens 60 Zeichen eingeben.' => 'Please enter a name of at most 60 characters.',
    'Diese Einladung gilt nicht mehr. Bitte die einladende Person um einen neuen Link.'
        => 'This invitation is no longer valid. Please ask the person who invited you for a new link.',
    'Sie haben das Meeting verlassen.' => 'You have left the meeting.',
    'Erneut beitreten' => 'Join again',
    'Der Videokonferenz-Server ist nicht erreichbar.' => 'The video meeting server cannot be reached.',
    'Bitte später erneut versuchen oder die einladende Person verständigen.' => 'Please try again later or let the person who invited you know.',

    // Webclient
    'Zurück zum Meeting' => 'Back to the meeting',
    'Es läuft bereits ein Meeting.' => 'A meeting is already running.',
    'Einladungslink kopiert.' => 'Invitation link copied.',
    'Einladungslink' => 'Invitation link',
    'Meeting verlassen' => 'Leave meeting',
    'Videokonferenzen sind auf dieser Anlage noch nicht eingerichtet. Bitte an die Administration wenden.'
        => 'Video meetings are not set up on this system yet. Please contact your administrator.',
    'Titel, z. B. Projektbesprechung' => 'Title, e.g. project meeting',
    'Meeting anlegen' => 'Create meeting',
    'Sofort starten' => 'Start now',
    'Meeting {title} angelegt.' => 'Meeting {title} created.',
    'Bis zu {max} Personen mit Video. Gäste ohne Konto kommen über den Einladungslink hinein.'
        => 'Up to {max} people with video. Guests without an account join via the invitation link.',
    'Noch keine Meetings angelegt.' => 'No meetings yet.',
    'Einladungslink kopieren' => 'Copy invitation link',
    'Neuen Einladungslink erzeugen' => 'Create a new invitation link',
    'Neuen Link erzeugen? Der bisherige Link funktioniert danach nicht mehr.' => 'Create a new link? The previous link will stop working.',
    'Meeting {title} löschen?' => 'Delete meeting {title}?',
    'Zuletzt {time}' => 'Last used {time}',
    'Angelegt {time}' => 'Created {time}',
    'Beitreten' => 'Join',
    'Jitsi auf diesem Server nimmt die Anmeldung von TX9 nicht an. Im Meeting erscheint deshalb „Authentifizierung benötigt“ mit Benutzername und Passwort.' =>
        'Jitsi on this server does not accept the sign-in from TX9. That is why meetings show “Authentication required” with username and password.',
    'Das Paket jitsi-meet-tokens fehlt. Als root installieren: apt-get install jitsi-meet-tokens, danach hier speichern.' =>
        'The package jitsi-meet-tokens is missing. Install it as root: apt-get install jitsi-meet-tokens, then save here.',
    'Prosody verlangt kein Token von TX9 (authentication ist nicht „token“).' =>
        'Prosody does not require a token from TX9 (authentication is not “token”).',
    'Die App-ID in Prosody weicht von der hier eingetragenen ab.' => 'The app ID in Prosody differs from the one entered here.',
    'Das Token-Geheimnis in Prosody weicht vom hier eingetragenen ab.' => 'The token secret in Prosody differs from the one entered here.',
    'Im Konferenz-Modul von Prosody fehlt token_verification.' => 'token_verification is missing from the Prosody conference module.',
    '„Speichern und anwenden“ trägt die Werte neu ein und startet Prosody und Jicofo neu.' =>
        '“Save and apply” writes the values again and restarts Prosody and Jicofo.',
];
