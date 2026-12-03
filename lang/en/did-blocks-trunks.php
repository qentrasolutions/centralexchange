<?php

// Englisch: Durchwahlblöcke bei eingehenden Regeln, Vorlagen und Rufnummernformat für SIP-Trunks.
return [
    'Jede Rufnummer des Anschlusses führt auf ein Ziel. Ein Durchwahlblock deckt alle Nummern einer '
        . 'Stammnummer ab: die Durchwahl wählt die Nebenstelle mit derselben Nummer. Mit einem Zeitplan gehen '
        . 'Anrufe außerhalb der Bürozeiten an ein anderes Ziel. Unbekannte Nummern werden abgewiesen.'
        => 'Each number of the line leads to a destination. A DID block covers every number of a base number: '
        . 'the direct-dial digits select the extension with the same number. With a schedule, calls outside '
        . 'business hours go to another destination. Unknown numbers are rejected.',
    'Durchwahlen im Block' => 'Direct dial in the block',
    'Bei einem Durchwahlblock die Stammnummer ohne Durchwahl.'
        => 'For a DID block, the base number without the direct-dial digits.',
    'Durchwahlblock' => 'DID block',
    'Präfix für Nebenstellen' => 'Extension prefix',
    'z. B. 1' => 'e.g. 1',
    'Nur für Blöcke: wird der Durchwahl vorangestellt, z. B. Durchwahl 20 → Nebenstelle 120.'
        => 'Blocks only: put in front of the direct-dial digits, e.g. direct dial 20 → extension 120.',
    'Durchwahl ohne Nebenstelle' => 'Direct dial without extension',
    'an das Ziel der Regel (z. B. Zentrale)' => 'to the rule\'s destination (e.g. reception)',
    'abweisen' => 'reject',
    'Durchwahl als Anrufer-ID nach außen' => 'Use direct dial as outbound caller ID',
    'Nebenstellen ohne eigene Anrufer-ID rufen mit Stammnummer und Durchwahl hinaus. '
        . 'Manche Anbieter erlauben das nur mit „CLIP no screening“.'
        => 'Extensions without their own caller ID call out with base number and direct dial. '
        . 'Some providers only allow this with “CLIP no screening”.',
    'Nein, einzelne Rufnummer' => 'No, single number',
    'Ja, {n}-stellige Durchwahl' => 'Yes, {n}-digit direct dial',
    'Ja, Durchwahl beliebig lang' => 'Yes, direct dial of any length',
    'Das Präfix für Nebenstellen darf nur Ziffern enthalten.' => 'The extension prefix may only contain digits.',
    'Stammnummer und Durchwahl sind zusammen länger als 16 Ziffern.'
        => 'Base number and direct dial together are longer than 16 digits.',

    'Vorlage' => 'Template',
    'Medien verschlüsseln (SRTP)' => 'Encrypt media (SRTP)',
    'Meist zusammen mit TLS; nur einschalten, wenn der Anbieter SRTP unterstützt.'
        => 'Usually together with TLS; only turn on if the provider supports SRTP.',
    'Rufnummernformat zum Anbieter' => 'Number format towards provider',
    'wie gewählt (0664 1234567)' => 'as dialled (0664 1234567)',
    'international mit + (+43 664 1234567)' => 'international with + (+43 664 1234567)',
    'international mit 00 (0043 664 1234567)' => 'international with 00 (0043 664 1234567)',
    'SRTP braucht den Transport TLS (oder TCP).' => 'SRTP needs the TLS (or TCP) transport.',
    'Benutzername ist die Kopfnummer im Format +43… ohne Durchwahl, das Passwort steht im '
        . 'Kundendatenblatt. Durchwahlen (1–7 Stellen) als Durchwahlblock unter „Eingehende '
        . 'Regeln“ anlegen. Durchwahl als Anrufer-ID nur mit „CLIP no screening“.'
        => 'The username is the head number as +43… without direct dial; the password is on the customer data '
        . 'sheet. Add direct dials (1–7 digits) as a DID block under “Inbound rules”. Direct dial as caller ID '
        . 'only with “CLIP no screening”.',
    'Benutzername ist die Rufnummer national mit 0. Den SIP-Server und die freigegebene IP-Adresse '
        . 'im Magenta-Kundenportal prüfen; die Anmeldung klappt nur von dieser Adresse.'
        => 'The username is the national number with 0. Check the SIP server and the allowed IP address in the '
        . 'Magenta customer portal; registration only works from that address.',
    'Benutzername und Passwort sind SIP-ID und SIP-Passwort aus dem sipgate-Konto.'
        => 'Username and password are the SIP ID and SIP password from the sipgate account.',
    'Benutzername und Passwort stehen im easybell-Kundenportal unter den SIP-Zugangsdaten.'
        => 'Username and password are in the easybell customer portal under the SIP credentials.',
    'Für TLS braucht CENX ein Zertifikat (Einstellungen > Zertifikat). Zugangsdaten stehen im '
        . 'easybell-Kundenportal.'
        => 'TLS needs a certificate in CENX (Settings > Certificate). Credentials are in the easybell '
        . 'customer portal.',
    'Zugangsnummer' => 'Access number',
    'Benutzername ist die Zugangsnummer, Passwort das Telefonie-Passwort aus dem Telekom-Brief. '
        . 'From-User ist die Stammnummer im Format +49….'
        => 'The username is the access number, the password is the telephony password from the Telekom letter. '
        . 'From user is the base number as +49….',
    'Zugangsdaten und Stammnummer laut Swisscom-Datenblatt. Für TLS braucht CENX ein Zertifikat '
        . '(Einstellungen > Zertifikat).'
        => 'Credentials and base number as on the Swisscom data sheet. TLS needs a certificate in CENX '
        . '(Settings > Certificate).',
    'Österreich' => 'Austria',
    'Deutschland' => 'Germany',
    'Schweiz' => 'Switzerland',
    'Vorlage für Anbieter' => 'Provider template',
    '– eigene Einstellungen –' => '– custom settings –',
    '– unverändert –' => '– unchanged –',
    'Füllt Server, Transport, Codecs und Rufnummernformat aus. Zugangsdaten bleiben leer.'
        => 'Fills in server, transport, codecs and number format. Credentials stay empty.',
];
