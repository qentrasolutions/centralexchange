<?php

// Englisch: generische Telefone (andere Marken) und TLS für alle oder ausgewählte Telefone.
return [
    'Noch keine Telefone angelegt.' => 'No phones added yet.',
    'Tischtelefone von Yealink, Snom und Grandstream holen ihre Einstellungen beim Start per HTTPS von dieser '
        . 'Anlage, jedes mit eigenem Zugang. Neue Telefone kommen über den Dienst des Herstellers oder den '
        . 'Erstzugang (DHCP-Option 66) zu ihrer Konfiguration. Telefone anderer Marken als „Generisch“ '
        . 'anlegen und von Hand einrichten.'
        => 'Yealink, Snom and Grandstream desk phones fetch their settings from this system via HTTPS at startup, '
        . 'each with its own credentials. New phones get their configuration through the vendor service or the '
        . 'initial access (DHCP option 66). Add phones of other brands as “Generic” and set them up by hand.',
    'Generisch / andere Marke' => 'Generic / other brand',
    'Generisch: jedes andere SIP-Telefon. TX9 erzeugt dafür keine Konfiguration; Server, Port und '
        . 'Zugangsdaten stehen nach dem Speichern unter „Einrichtung“ zum Eintragen von Hand.'
        => 'Generic: any other SIP phone. TX9 does not generate a configuration for it; server, port and '
        . 'credentials are shown under “Setup” after saving, for entering by hand.',
    'Mit TLS sind auch die Gespräche verschlüsselt (SRTP, Pflicht). Dafür braucht TX9 ein gültiges '
        . 'Zertifikat. Danach das Telefon neu laden; generische Telefone von Hand umstellen.'
        => 'With TLS, calls are encrypted too (SRTP, mandatory). TX9 needs a valid certificate for this. '
        . 'Reload the phone afterwards; change generic phones by hand.',
    'von Hand' => 'by hand',
    'Auf TLS umstellen (verschlüsselt)' => 'Switch to TLS (encrypted)',
    'Auf TCP umstellen (unverschlüsselt)' => 'Switch to TCP (unencrypted)',
    'Auf UDP umstellen (unverschlüsselt)' => 'Switch to UDP (unencrypted)',
    'Die markierten Telefone auf TLS umstellen? Gespräche sind dann Pflicht-verschlüsselt (SRTP). '
        . 'TX9 braucht dafür ein gültiges Zertifikat, und die Telefone müssen ihm vertrauen. '
        . 'Angemeldete Telefone laden ihre Konfiguration gleich neu und melden sich kurz ab; '
        . 'generische Telefone bitte von Hand umstellen.'
        => 'Switch the selected phones to TLS? Calls are then always encrypted (SRTP). '
        . 'TX9 needs a valid certificate for this, and the phones must trust it. '
        . 'Registered phones reload their configuration right away and briefly unregister; '
        . 'please change generic phones by hand.',
    'Die markierten Telefone auf eine unverschlüsselte Verbindung umstellen? Gespräche sind dann '
        . 'nicht mehr verschlüsselt. Angemeldete Telefone laden ihre Konfiguration gleich neu; '
        . 'generische Telefone bitte von Hand umstellen.'
        => 'Switch the selected phones to an unencrypted connection? Calls are then no longer encrypted. '
        . 'Registered phones reload their configuration right away; please change generic phones by hand.',
    'Ohne Zertifikat bietet TX9 kein SIP über TLS an. Zuerst unter Einstellungen > Zertifikat '
        . 'ein Zertifikat einrichten.'
        => 'Without a certificate TX9 does not offer SIP over TLS. First set up a certificate under '
        . 'Settings > Certificate.',
    'Alle markierten Telefone sind schon auf {transport}.' => 'All selected phones already use {transport}.',
    '{count} Telefon(e) auf {transport} umgestellt.' => '{count} phone(s) switched to {transport}.',
    '{count} angemeldete(s) Telefon(e) laden ihre Konfiguration neu.'
        => '{count} registered phone(s) are reloading their configuration.',
    'Nicht angemeldete Telefone übernehmen die Verbindung beim nächsten Start.'
        => 'Phones that are not registered pick up the connection at their next start.',
    '{count} generische(s) Telefon(e) bitte von Hand umstellen (Einrichtung zeigt Port und Verbindung).'
        => 'Please change {count} generic phone(s) by hand (Setup shows port and connection).',
    'Wird als generisches Telefon angelegt. Server und Zugangsdaten stehen unter '
        . 'Telefone > Einrichtung.'
        => 'Will be added as a generic phone. Server and credentials are shown under Phones > Setup.',
    'SIP-Konto im Telefon eintragen' => 'Enter the SIP account in the phone',
    'Für dieses Telefon erzeugt TX9 keine Konfiguration. Die Daten in der Weboberfläche oder im Menü des Telefons als SIP-Konto eintragen. Enthält das SIP-Passwort, nicht weitergeben.'
        => 'TX9 does not generate a configuration for this phone. Enter these details as a SIP account in the phone’s web interface or menu. Contains the SIP password, do not share.',
    'Das Telefon ist keiner Nebenstelle zugeordnet. Zuerst unter „Bearbeiten“ eine Nebenstelle wählen.'
        => 'The phone is not assigned to an extension. First choose an extension under “Edit”.',
    'Die Nebenstelle ist deaktiviert. Das Telefon kann sich erst anmelden, wenn sie wieder aktiv ist.'
        => 'The extension is disabled. The phone can only register once it is active again.',
    'SIP-Server / Registrar' => 'SIP server / registrar',
    'Benutzername / Auth-ID' => 'User name / auth ID',
    'Gesprächsverschlüsselung (SRTP)' => 'Call encryption (SRTP)',
    'Pflicht (SDES), sonst kommen keine Gespräche zustande' => 'mandatory (SDES), otherwise calls fail',
    'Codecs in dieser Reihenfolge' => 'Codecs in this order',
    'TLS: Das Telefon muss dem Zertifikat von TX9 vertrauen (Let’s Encrypt oder eigene Zertifizierungsstelle) und als Servername genau {host} verwenden.'
        => 'TLS: The phone must trust the TX9 certificate (Let’s Encrypt or your own certificate authority) and use exactly {host} as the server name.',
    'SRTP am Telefon auf „Pflicht“ (mandatory) stellen, sobald alle Telefone dieser Nebenstelle über TLS laufen.'
        => 'Set SRTP on the phone to “mandatory” once all phones of this extension use TLS.',
    'Derzeit ist kein Zertifikat eingesetzt: TLS-Anmeldungen schlagen fehl.'
        => 'No certificate is installed at the moment: TLS registrations will fail.',
    'Unverschlüsselt: Für verschlüsselte Gespräche unter „Bearbeiten“ die Verbindung auf TLS stellen und das Telefon danach hier ablesen.'
        => 'Unencrypted: For encrypted calls set the connection to TLS under “Edit” and then read the settings for the phone here.',
    'Registrierung alle 60 bis 300 Sekunden erneuern; NAT-Keepalive einschalten, wenn das Telefon hinter einem Router steht.'
        => 'Renew the registration every 60 to 300 seconds; turn on NAT keep-alive if the phone is behind a router.',
    'Neu laden, Neustart und Funktionstasten per Knopfdruck gibt es nur für Yealink, Snom und Grandstream.'
        => 'Reload, restart and function keys at the push of a button are only available for Yealink, Snom and Grandstream.',
    'Verschlüsselung (TLS)' => 'Encryption (TLS)',
    'Zertifikat vorhanden' => 'certificate installed',
    'Über TLS sind Anmeldung und Gespräche verschlüsselt (SRTP, Pflicht). Die Telefone müssen dem Zertifikat von TX9 vertrauen; nach dem Umstellen holen angemeldete Telefone ihre Konfiguration neu und melden sich kurz ab. Für einzelne Telefone: in der Liste markieren und „Auf TLS umstellen“ wählen.'
        => 'Over TLS, registration and calls are encrypted (SRTP, mandatory). The phones must trust the TX9 certificate; after switching, registered phones fetch their configuration again and briefly unregister. For individual phones: select them in the list and choose “Switch to TLS”.',
    'Tischtelefone über TLS' => 'Desk phones over TLS',
    'von {total}' => 'of {total}',
    'davon generisch: {tls} von {total}, von Hand einzustellen' => 'generic: {tls} of {total}, to be set by hand',
    '{count} verbunden, alle über TLS (automatisch, solange ein Zertifikat da ist)'
        => '{count} connected, all over TLS (automatic while a certificate is installed)',
    '{count} verbunden, über TCP unverschlüsselt (kein Zertifikat)'
        => '{count} connected, over TCP unencrypted (no certificate)',
    'immer verschlüsselt (WSS und DTLS-SRTP)' => 'always encrypted (WSS and DTLS-SRTP)',
    'Ohne Zertifikat bietet TX9 kein SIP über TLS an.' => 'Without a certificate TX9 does not offer SIP over TLS.',
    'Zertifikat einrichten' => 'Set up certificate',
    'Alle {count} Telefone auf TLS umstellen? Gespräche sind dann Pflicht-verschlüsselt (SRTP). Die Telefone müssen dem Zertifikat von TX9 vertrauen; angemeldete Telefone laden ihre Konfiguration gleich neu und melden sich kurz ab. Generische Telefone bitte von Hand umstellen.'
        => 'Switch all {count} phones to TLS? Calls are then always encrypted (SRTP). The phones must trust the TX9 certificate; registered phones reload their configuration right away and briefly unregister. Please change generic phones by hand.',
    'Alle Telefone auf TLS umstellen' => 'Switch all phones to TLS',
    'Alle Telefone zurück auf UDP (unverschlüsselt) stellen? Gespräche sind dann nicht mehr verschlüsselt.'
        => 'Switch all phones back to UDP (unencrypted)? Calls are then no longer encrypted.',
    'Alle zurück auf UDP' => 'All back to UDP',
];
