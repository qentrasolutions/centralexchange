<?php

// Englisch: Backup > Aus 3CX übernehmen.
return [
    'Aus 3CX übernehmen' => 'Import from 3CX',
    'Von 3CX umsteigen' => 'Switch from 3CX',
    'Eine Sicherung von 3CX (Version 18) einlesen: Nebenstellen, Gruppen, Klingelgruppen, Sprachmenüs, Trunks, Regeln und Telefone mit Vorschau übernehmen.'
        => 'Read a 3CX backup (version 18) and import extensions, groups, ring groups, IVRs, trunks, rules and phones with a preview.',
    'Ansagen' => 'Announcements',

    // Hochladen
    'Bitte die 3CX-Sicherung (.zip) auswählen.' => 'Please choose the 3CX backup (.zip).',
    'Die Datei ist größer als erlaubt ({limit}). Auf dem Server mit bin/cenx import:3cx <datei> einlesen.'
        => 'The file is larger than allowed ({limit}). Read it on the server with bin/cenx import:3cx <file>.',
    '3CX-Sicherung hochladen' => 'Upload 3CX backup',
    'In 3CX (Version 18) unter Sicherung eine Sicherung erstellen und herunterladen. Die ZIP-Datei hier hochladen. Danach zeigt CENX, was übernommen werden kann; erst mit „Ausgewählte übernehmen“ wird etwas angelegt.'
        => 'In 3CX (version 18), create and download a backup under Backup. Upload the ZIP file here. CENX then shows what can be imported; nothing is created until you click “Import selected”.',
    'Übernommen werden Nebenstellen, Gruppen, Klingelgruppen, Warteschlangen, Sprachmenüs mit Ansagen, SIP-Trunks, eingehende und ausgehende Regeln, Telefone und Kontakte. Vorhandenes in CENX bleibt unverändert.'
        => 'Extensions, groups, ring groups, queues, IVRs with announcements, SIP trunks, inbound and outbound rules, phones and contacts are imported. Existing entries in CENX stay unchanged.',
    '3CX-Sicherung (.zip)' => '3CX backup (.zip)',
    'Höchstens {limit}. Größere Sicherungen auf dem Server mit {command} einlesen.'
        => 'At most {limit}. Read larger backups on the server with {command}.',
    'Hochladen und prüfen' => 'Upload and check',
    'unbegrenzt' => 'unlimited',

    // Lesen
    'Die Datei ist kein ZIP-Archiv.' => 'The file is not a ZIP archive.',
    'Im Archiv fehlt die Konfiguration (…Db.xml). Ist das eine 3CX-Sicherung?'
        => 'The archive has no configuration (…Db.xml). Is this a 3CX backup?',
    'Die Konfiguration im Archiv ist zu groß.' => 'The configuration in the archive is too large.',
    'Die Konfiguration im Archiv ist keine gültige 3CX-Datei.' => 'The configuration in the archive is not a valid 3CX file.',
    'Diese Sicherung stammt von 3CX {version}. Unterstützt werden Sicherungen von Version 18.'
        => 'This backup is from 3CX {version}. Backups from version 18 are supported.',
    'Die Sicherung enthält keine Anlage (Tenant).' => 'The backup contains no phone system (tenant).',
    'Import konnte nicht zwischengespeichert werden ({dir}).' => 'Could not store the import temporarily ({dir}).',

    // Vorschau
    'Vorschau' => 'Preview',
    'Bericht herunterladen' => 'Download report',
    'Hochgeladene 3CX-Sicherung verwerfen?' => 'Discard the uploaded 3CX backup?',
    'Verwerfen' => 'Discard',
    '3CX-Version' => '3CX version',
    'Landesvorwahl' => 'Country code',
    'Die Nebenstellen in 3CX haben {to} Ziffern. Mit der Übernahme wird die Länge der Kurzwahl in CENX von {from} auf {to} gestellt.'
        => 'The extensions in 3CX have {to} digits. Importing changes the extension length in CENX from {from} to {to}.',
    'alle {count} neuen auswählen' => 'select all {count} new',
    'Eintrag' => 'Entry',
    'Details' => 'Details',
    'Hinweise' => 'Notes',
    'neu' => 'new',
    'schon vorhanden' => 'already exists',
    'nicht übertragbar' => 'not transferable',
    'Nicht übertragbar' => 'Not transferable',
    'Diese Teile der 3CX-Sicherung übernimmt CENX nicht. Sie stehen auch im Bericht.'
        => 'CENX does not import these parts of the 3CX backup. They are also listed in the report.',
    'Ausgewählte übernehmen' => 'Import selected',
    'Legt nur neue Einträge an. Die Asterisk-Konfiguration wird danach neu erzeugt.'
        => 'Only creates new entries. The Asterisk configuration is regenerated afterwards.',
    'Bitte mindestens einen Eintrag auswählen.' => 'Please select at least one entry.',
    'Präfixe' => 'Prefixes',
    'MAC' => 'MAC',

    // Ergebnis
    'Ergebnis der Übernahme' => 'Import result',
    '{created} Einträge übernommen, {failed} nicht übernommen.' => '{created} entries imported, {failed} not imported.',
    'Übernommen' => 'Imported',
    'Nicht übernommen' => 'Not imported',
    'Bitte prüfen' => 'Please check',
    'Nächste Schritte' => 'Next steps',
    'Telefone auf CENX umstellen: unter Telefone die Provisionierungsadresse ablesen und am Telefon bzw. beim Hersteller-Dienst eintragen.'
        => 'Move the phones to CENX: read the provisioning address under Phones and enter it on the phone or in the vendor service.',
    'SIP-Trunk erst umstellen, wenn 3CX abgeschaltet ist; beide Anlagen gleichzeitig an einem Anschluss stören sich.'
        => 'Only switch the SIP trunk once 3CX is shut down; two systems on the same line interfere with each other.',
    'Zeitpläne, Durchwahlen und ausgehende Regeln mit einem Testanruf prüfen.'
        => 'Check schedules, direct numbers and outbound rules with a test call.',
    '3CX-Import: Vorschau' => '3CX import: preview',
    '3CX-Import: Ergebnis' => '3CX import: result',
    'aus 3CX übernommen' => 'imported from 3CX',

    // Hinweise je Eintrag
    'Neue SIP-Zugangsdaten; Telefone über die Provisionierung neu einrichten.'
        => 'New SIP credentials; set up the phones again via provisioning.',
    'Mailbox-PIN wird neu erzeugt.' => 'A new mailbox PIN is generated.',
    'Umleitung ({kind}) an {target} wird nicht übernommen.' => 'Forwarding ({kind}) to {target} is not imported.',
    'besetzt' => 'busy',
    'keine Annahme' => 'no answer',
    'nicht angemeldet' => 'not registered',
    'Statusprofile (Abwesend, Urlaub …) gibt es in CENX nicht; nur „Verfügbar“ wird übernommen.'
        => 'CENX has no status profiles (away, holiday …); only “Available” is imported.',
    'Handynummer: in CENX über Follow Me eintragen.' => 'Mobile number: enter it in CENX via Follow Me.',
    'Rollen und Rechte der 3CX-Gruppe (Manager, Präsenz sehen …) werden nicht übernommen.'
        => 'Roles and rights of the 3CX group (manager, see presence …) are not imported.',
    'Wird als Durchsage-Gruppe angelegt (3CX-Strategie „Paging“).' => 'Created as a paging group (3CX strategy “Paging”).',
    'Strategie „{strategy}“ wird zu „alle gleichzeitig“.' => 'Strategy “{strategy}” becomes “ring all”.',
    'Ziel ohne Annahme: {target}' => 'Destination if unanswered: {target}',
    'Ansagen, Rückruf und SLA-Einstellungen der 3CX-Warteschlange bitte in CENX prüfen.'
        => 'Please check announcements, callback and SLA settings of the 3CX queue in CENX.',
    'Internes 3CX-Menü (PIN-Schutz bzw. Rückruf aus der Warteschlange), in CENX nicht nötig.'
        => 'Internal 3CX menu (PIN protection or queue callback), not needed in CENX.',
    'Menü ohne Tasten und ohne Ansage.' => 'Menu without keys and without announcement.',
    'Menü ohne Tasten: wird zur Ansage „{name}“ (abspielen, dann auflegen).'
        => 'Menu without keys: becomes the announcement “{name}” (play, then hang up).',
    'Nummer „{number}“ passt nicht zu CENX; das Menü bekommt keine interne Nummer.'
        => 'Number “{number}” does not fit CENX; the menu gets no internal number.',
    'Ansage „{file}“ fehlt im Archiv.' => 'Announcement “{file}” is missing in the archive.',
    'Ansage „{name}“ fehlt im Archiv.' => 'Announcement “{name}” is missing in the archive.',
    'Mailbox-Begrüßung {number} (3CX)' => 'Mailbox greeting {number} (3CX)',
    'Kommt in die Ansagen-Bibliothek; die Mailbox selbst spielt weiter die Standardansage.'
        => 'Goes to the announcement library; the mailbox itself keeps playing the standard greeting.',
    'VoIP-Gateway (ISDN/analog) wird nicht übernommen; bitte als SIP-Trunk mit IP-Anmeldung anlegen.'
        => 'VoIP gateway (ISDN/analogue) is not imported; please create it as a SIP trunk with IP authentication.',
    'Zugangsdaten werden übernommen. Rufnummernformat und Transport (UDP) beim Anbieter prüfen.'
        => 'Credentials are imported. Check the number format and transport (UDP) with the provider.',
    'Rufnummern mit Platzhaltern (*) werden nicht übernommen; dafür Durchwahlblöcke nutzen.'
        => 'Numbers with wildcards (*) are not imported; use direct-dial blocks instead.',
    'Regel nach Anrufer-Nummer gibt es in CENX nicht.' => 'CENX has no rules by caller number.',
    'Bedingung „{type}“ wird nicht übernommen; die Regel gilt für alle Anrufe.'
        => 'Condition “{type}” is not imported; the rule applies to all calls.',
    'Außerhalb der Bürozeiten: {target}. Zeitplan „{schedule}“ (Mo–Fr 8–17 Uhr, Feiertage) bitte anpassen.'
        => 'Outside office hours: {target}. Please adjust the schedule “{schedule}” (Mon–Fri 8 am–5 pm, public holidays).',
    'Eigenes Feiertagsziel ({target}) gibt es in CENX nicht; an Feiertagen gilt das Ziel außerhalb der Bürozeiten.'
        => 'CENX has no separate holiday destination ({target}); on holidays the out-of-office destination applies.',
    'Notrufe wählt CENX immer selbst über den Notruf-Trunk.' => 'CENX always dials emergency numbers itself via the emergency trunk.',
    'Präfix „{prefix}“ ist keine Ziffernfolge; Nummern mit + wandelt CENX selbst um.'
        => 'Prefix “{prefix}” is not a digit string; CENX converts numbers with + itself.',
    'Regel ohne Trunk.' => 'Rule without trunk.',
    'In CENX wird mit Amtsholung {prefix} gewählt; die Regel prüft die Nummer danach.'
        => 'In CENX you dial the outside line prefix {prefix} first; the rule checks the number after it.',
    'Präfixe mit anderen Zeichen als Ziffern entfallen.' => 'Prefixes with characters other than digits are dropped.',
    'Ersatz-Trunks wählen mit derselben Umschreibung wie der erste Trunk.'
        => 'Fallback trunks dial with the same rewriting as the first trunk.',
    'Mehr als drei Trunks: nur die ersten drei werden übernommen.' => 'More than three trunks: only the first three are imported.',
    'Die Einschränkung auf bestimmte Nebenstellen oder Gruppen entfällt; die Regel gilt für alle.'
        => 'The restriction to certain extensions or groups is dropped; the rule applies to everyone.',
    'Ungültige MAC-Adresse.' => 'Invalid MAC address.',
    'CENX provisioniert Yealink, Snom und Grandstream; dieses Telefon bitte von Hand einrichten.'
        => 'CENX provisions Yealink, Snom and Grandstream; please set up this phone manually.',
    'Funktionstasten (BLF) und Einstellungen aus 3CX werden nicht übernommen.'
        => 'Function keys (BLF) and settings from 3CX are not imported.',
    'Telefon auf die Provisionierungsadresse von CENX umstellen (Werkseinstellungen oder Hersteller-Dienst).'
        => 'Point the phone to the CENX provisioning address (factory reset or vendor service).',
    'Nummer „{number}“ passt nicht zu CENX (2 bis 6 Ziffern).' => 'Number “{number}” does not fit CENX (2 to 6 digits).',
    '3CX-Standardgruppe' => '3CX default group',
    '3CX: {name}' => '3CX: {name}',

    // Nicht übertragbar
    '{count} Gespräche aus der 3CX-Anrufliste bleiben in 3CX (anderes Format, Personendaten).'
        => '{count} calls from the 3CX call log stay in 3CX (different format, personal data).',
    '{count} Chatnachrichten und Dateien werden nicht übernommen.' => '{count} chat messages and files are not imported.',
    '{count} Aufzeichnungen sind nicht in der Sicherung enthalten bzw. werden nicht übernommen.'
        => '{count} recordings are not contained in the backup or are not imported.',
    'Lizenz und Domain' => 'Licence and domain',
    '3CX-Lizenz, 3CX-FQDN und Zertifikate gelten nur für 3CX. Zertifikat in CENX unter Einstellungen > Zertifikat.'
        => '3CX licence, 3CX FQDN and certificates only apply to 3CX. Certificate in CENX under Settings > Certificate.',
    'Der SMTP-Server aus 3CX wird nicht übernommen; unter Einstellungen > E-Mail eintragen.'
        => 'The SMTP server from 3CX is not imported; enter it under Settings > Email.',
    '{count} gesperrte IP-Adressen der 3CX-Einbruchserkennung werden nicht übernommen; CENX sperrt selbst (fail2ban).'
        => '{count} IP addresses blocked by 3CX intrusion detection are not imported; CENX blocks on its own (fail2ban).',
    'Gemeinsame 3CX-Parkplätze (SP0 …): in CENX unter Parken einen Parkplatz anlegen.'
        => 'Shared 3CX parking slots (SP0 …): create a parking lot in CENX under Parking.',
    'Konferenz-Einwahl {number}: in CENX Konferenzräume mit PIN anlegen.'
        => 'Conference dial-in {number}: create conference rooms with PIN in CENX.',
    'Fax' => 'Fax',
    'Fax-Nebenstelle {number} (Fax an E-Mail) gibt es in CENX nicht.' => 'CENX has no fax extension {number} (fax to email).',
    'Die Sicherung enthält keine Bürozeiten. Regeln mit eigenem Ziel außerhalb der Bürozeiten bekommen den Zeitplan „{name}“.'
        => 'The backup contains no office hours. Rules with their own out-of-office destination get the schedule “{name}”.',
    'Feiertage' => 'Holidays',
    '{count} eigene Feiertage aus 3CX bitte im Zeitplan als Sonderzeiten eintragen (österreichische Feiertage kennt CENX).'
        => 'Please enter {count} custom holidays from 3CX as special dates in the schedule (CENX knows Austrian public holidays).',
    'Provisionierungsdateien, Funktionstasten und Firmware-Einstellungen aus 3CX werden nicht übernommen.'
        => 'Provisioning files, function keys and firmware settings from 3CX are not imported.',
    'Die Sicherung enthält kein Firmentelefonbuch. Kontakte aus 3CX als CSV exportieren und unter Kontakte importieren.'
        => 'The backup contains no company phone book. Export the contacts from 3CX as CSV and import them under Contacts.',
    '3CX-Benutzer werden Nebenstellen. Zugänge für Webclient und App unter Benutzerkonten anlegen.'
        => '3CX users become extensions. Create logins for the web client and app under User accounts.',
    '3CX-Codes ({codes}) bitte unter Einstellungen > Funktionscodes vergleichen.'
        => 'Please compare the 3CX codes ({codes}) under Settings > Feature codes.',

    // Übernahme
    'Durchsage-Gruppe {number}: festlegen, wer durchsagen darf.' => 'Paging group {number}: define who may page.',
    'Trunk „{name}“ ist der Notruf-Trunk.' => 'Trunk “{name}” is the emergency trunk.',
    'Trunk „{name}“ gibt es in CENX nicht; bitte mit übernehmen.' => 'Trunk “{name}” does not exist in CENX; please import it too.',
    'Keiner der Trunks dieser Regel ist in CENX vorhanden.' => 'None of the trunks of this rule exists in CENX.',
    'Telefon {model} ist keiner Nebenstelle zugeordnet.' => 'Phone {model} is not assigned to an extension.',
    '{context}: Ziel {target} gibt es in CENX nicht, dort wird aufgelegt. Bitte prüfen.'
        => '{context}: destination {target} does not exist in CENX, the call is hung up there. Please check.',
    '{context}: Mitglieder {numbers} fehlen in CENX.' => '{context}: members {numbers} are missing in CENX.',
];
