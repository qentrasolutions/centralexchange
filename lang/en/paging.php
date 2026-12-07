<?php

// Englisch: Durchsagen (Paging) und Gegensprechen (Intercom), Admin und Webclient.

return [
    'Durchsagen' => 'Paging',
    'Durchsage-Gruppe' => 'Paging group',
    'Nummer der Gruppe wählen und sprechen: Die Telefone der Mitglieder nehmen automatisch mit '
        . 'Lautsprecher ab. Gegensprechen mit einer einzelnen Nebenstelle über {code} + Nebenstelle.'
        => 'Dial the group number and speak: the members\' phones answer automatically on speaker. '
        . 'Intercom with a single extension via {code} + extension.',
    'Multicast' => 'Multicast',
    'z. B. Alle Telefone' => 'e.g. All phones',
    'Nummer der Gruppe' => 'Group number',
    'Diese Nummer wählen, um die Durchsage zu starten.' => 'Dial this number to start the announcement.',
    'Strategie' => 'Strategy',
    'Multicast nur, wenn Anlage und Telefone im selben Netz sind.'
        => 'Multicast only if the PBX and the phones are in the same network.',
    'Gegensprechen: Mitglieder dürfen antworten' => 'Intercom: members may talk back',
    'Nur bei Unicast. Sonst hören die Mitglieder nur zu.' => 'Unicast only. Otherwise members only listen.',
    'Hinweiston vor der Durchsage' => 'Alert tone before the announcement',
    'Geräte im Gespräch auslassen' => 'Skip devices that are in a call',
    'Höchstdauer in Sekunden' => 'Maximum duration in seconds',
    '1 = höchste. Bestimmt die Reihenfolge der Multicast-Kanäle am Telefon.'
        => '1 = highest. Sets the order of the multicast channels on the phone.',
    'Mitglieder (hören die Durchsage)' => 'Members (hear the announcement)',
    'Wer darf durchsagen' => 'Who may page',
    'Keine Auswahl = alle Nebenstellen.' => 'Nothing selected = all extensions.',
    'Multicast-Adresse' => 'Multicast address',
    'Bereich 224.0.1.0 bis 239.255.255.255, empfohlen 239.x.x.x. Telefone übernehmen sie beim nächsten Abruf '
        . 'ihrer Konfiguration.'
        => 'Range 224.0.1.0 to 239.255.255.255, 239.x.x.x recommended. Phones pick it up the next time they '
        . 'fetch their configuration.',
    'Multicast-Port' => 'Multicast port',
    'Gerade Zahl, je Gruppe eine eigene Adresse oder ein eigener Port.'
        => 'Even number; each group needs its own address or port.',
    'Codec' => 'Codec',
    'Webclient und Smartphones zusätzlich anrufen' => 'Also call the web client and smartphones',
    'Browser und Apps empfangen kein Multicast und bekommen die Durchsage als Anruf.'
        => 'Browsers and apps cannot receive multicast and get the announcement as a call.',
    'Für Multicast bitte Adresse und Port angeben.' => 'Please enter an address and port for multicast.',
    'Der Multicast-Port muss eine gerade Zahl sein (RTP).' => 'The multicast port must be an even number (RTP).',
    'Adresse und Port verwendet schon „{name}“.' => 'Address and port are already used by “{name}”.',
    'Paging (Unicast): jedes Telefon einzeln' => 'Paging (unicast): each phone separately',
    'Paging Multicast: einmal ins Netz, Telefone hören mit' => 'Paging multicast: sent once to the network, phones listen in',
    'G.722 (HD)' => 'G.722 (HD)',
    'G.711 A-law' => 'G.711 A-law',
    'G.711 µ-law' => 'G.711 µ-law',
    '„{address}“ ist keine IPv4-Adresse.' => '“{address}” is not an IPv4 address.',
    '„{address}“ ist keine nutzbare Multicast-Adresse (224.0.1.0 bis 239.255.255.255).'
        => '“{address}” is not a usable multicast address (224.0.1.0 to 239.255.255.255).',
    'Gegensprechen' => 'Intercom',
    '{code} + Nebenstelle (z. B. {code}201): Das Telefon dort nimmt sofort mit Lautsprecher ab, beide können '
        . 'sprechen. {code} + Nummer einer Durchsage-Gruppe startet die Durchsage.'
        => '{code} + extension (e.g. {code}201): the phone there answers on speaker immediately and both can '
        . 'talk. {code} + the number of a paging group starts that announcement.',
    'Durchsagen und Gegensprechen automatisch annehmen' => 'Answer paging and intercom automatically',
    'Durchsage von {name}' => 'Announcement from {name}',
    'Gegensprechen mit {name}' => 'Intercom with {name}',
    // Nebenstellen-Auswahl (Mitglieder-Listen)
    '{count} von {total} ausgewählt' => '{count} of {total} selected',
    'Nummer oder Name suchen' => 'Search number or name',
    'Nebenstellen durchsuchen' => 'Search extensions',
    'Nach Abteilung oder Gruppe filtern' => 'Filter by department or group',
    'Alle Abteilungen und Gruppen' => 'All departments and groups',
    'Nur ausgewählte' => 'Selected only',
    'Alle angezeigten Nebenstellen auswählen' => 'Select all extensions shown',
    'Auswahl der angezeigten Nebenstellen aufheben' => 'Clear the selection of the extensions shown',
    'Keine Nebenstelle passt zur Suche.' => 'No extension matches the search.',
];
