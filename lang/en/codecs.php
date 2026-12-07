<?php

// Englisch: Einstellungen > Codecs, Codecs je Nebenstelle und Trunk.
return [
    'Gespeichert. Telefone und Smartphones übernehmen die Codecs bei der nächsten Provisionierung.'
        => 'Saved. Phones and smartphones pick up the codecs at their next provisioning.',
    'Bitte für „{type}“ mindestens einen Codec auswählen oder „wie Standard“ wählen.'
        => 'Please select at least one codec for “{type}” or choose “same as default”.',
    'Tischtelefone' => 'Desk phones',
    'Smartphone-App' => 'Smartphone app',
    'Webclient (WebRTC)' => 'Web client (WebRTC)',
    'Trunk {name}' => 'Trunk {name}',
    'Leer = Vorgabe aus Einstellungen > Codecs ({codecs}). Kürzel in Reihenfolge, z. B. g729,alaw. '
        . 'Möglich: opus, g722, alaw, ulaw, g729, gsm, ilbc.'
        => 'Empty = default from Settings > Codecs ({codecs}). Short names in order, e.g. g729,alaw. '
        . 'Possible: opus, g722, alaw, ulaw, g729, gsm, ilbc.',
    'In Reihenfolge, durch Komma getrennt. Welche Codecs Asterisk umkodieren kann '
        . 'und wo umkodiert wird, zeigt Einstellungen > Codecs.'
        => 'In order, separated by commas. Settings > Codecs shows which codecs Asterisk can transcode '
        . 'and where transcoding happens.',
    'Der Webclient (WebRTC) kann nur Opus, G.722 und G.711. Nicht möglich: {codecs}'
        => 'The web client (WebRTC) only supports Opus, G.722 and G.711. Not possible: {codecs}',
    'Unbekannter Codec: {codec}' => 'Unknown codec: {codec}',
    'Bitte mindestens einen Codec auswählen.' => 'Please select at least one codec.',
    'Gilt für alle Gerätetypen, die unten „wie Standard“ haben. Die Reihenfolge ist die Priorität.'
        => 'Applies to all device types set to “same as default” below. The order is the priority.',
    'Tischtelefone (Yealink, Snom, Grandstream) und andere SIP-Geräte am Tischtelefon-Konto.'
        => 'Desk phones (Yealink, Snom, Grandstream) and other SIP devices on the desk phone account.',
    'Per QR-Code verbundene Smartphones (Linphone). Für Mobilfunk mit wenig Bandbreite eignet sich G.729 (8 kbit/s) oder Opus.'
        => 'Smartphones connected by QR code (Linphone). For mobile networks with little bandwidth, '
        . 'G.729 (8 kbit/s) or Opus is a good choice.',
    'Browser können nur Opus, G.722 und G.711. G.711 bleibt immer als Rückfall erhalten.'
        => 'Browsers only support Opus, G.722 and G.711. G.711 always stays as a fallback.',
    'Umkodieren möglich' => 'Transcoding possible',
    'nur Durchleitung' => 'pass-through only',
    'Modul {module} fehlt' => 'Module {module} missing',
    'direkt ({codec})' => 'direct ({codec})',
    'Umkodierung {from} ↔ {to}' => 'Transcoding {from} ↔ {to}',
    'kein gemeinsamer Codec' => 'no common codec',
    '{from} ↔ {to}: {modules} fehlt' => '{from} ↔ {to}: {modules} missing',
    'Welche Audio-Codecs Telefone, Smartphones und Webclient anbieten, in welcher Reihenfolge. Haken setzen und mit der Nummer die Reihenfolge festlegen (1 = bevorzugt). Je Nebenstelle geht es zusätzlich unter Nebenstellen > Codecs. Trunks behalten ihre eigene Liste beim Trunk.'
        => 'Which audio codecs phones, smartphones and the web client offer, and in which order. '
        . 'Tick a codec and set the order with the number (1 = preferred). Per extension, use '
        . 'Extensions > Codecs as well. Trunks keep their own list on the trunk.',
    'wie Standard' => 'same as default',
    'eigene Auswahl' => 'own selection',
    'Wirksam: {codecs}' => 'Effective: {codecs}',
    'Verfügbarkeit in Asterisk' => 'Availability in Asterisk',
    'Asterisk ist nicht erreichbar. Welche Codec-Module geladen sind, lässt sich gerade nicht prüfen.'
        => 'Asterisk is not reachable. Which codec modules are loaded cannot be checked right now.',
    'Bitrate' => 'Bit rate',
    'Modul' => 'Module',
    '„Nur Durchleitung“: Sprechen beide Seiten diesen Codec, geht das Gespräch durch. Spricht die Gegenseite etwas anderes, muss Asterisk umkodieren, und dafür fehlt das Modul: Der Anruf bleibt stumm oder scheitert. Deshalb sollte G.711 (A-law) in jeder Liste als Rückfall stehen.'
        => '“Pass-through only”: if both sides speak this codec, the call goes through. If the other side '
        . 'speaks something else, Asterisk has to transcode and the module for that is missing: the call '
        . 'stays silent or fails. That is why G.711 (A-law) should be in every list as a fallback.',
    'G.729 ist nicht installiert. Die Patente sind abgelaufen, das Modul gehört aber nicht zu den Asterisk-Paketen. TX9 baut es aus dem freien bcg729 mit: auf dem Server „sudo {command}“ ausführen (oder install.sh mit --g729). Danach ist G.729 hier als verfügbar markiert.'
        => 'G.729 is not installed. The patents have expired, but the module is not part of the Asterisk '
        . 'packages. TX9 builds it from the free bcg729: run “sudo {command}” on the server (or install.sh '
        . 'with --g729). G.729 is then shown as available here.',
    'Wo umkodiert wird' => 'Where transcoding happens',
    'Voraussichtlich, wenn das Gerät links anruft: Jede Seite spricht ihren bevorzugten Codec, Asterisk bietet der Gegenseite zuerst die gemeinsamen an. Umkodieren kostet Rechenzeit (G.729 und Opus spürbar mehr als G.711) und etwas Sprachqualität.'
        => 'Expected when the device on the left calls: each side speaks its preferred codec, Asterisk '
        . 'offers the common ones to the other side first. Transcoding costs CPU time (G.729 and Opus '
        . 'noticeably more than G.711) and some voice quality.',
    'Eigene Listen je Nebenstelle' => 'Own lists per extension',
    'Keine. Alle Nebenstellen verwenden die Vorgaben oben.' => 'None. All extensions use the defaults above.',
    'Vorgabe' => 'Default',
];
