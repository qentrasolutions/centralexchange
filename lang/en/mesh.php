<?php

// Englisch: Knotenverbund (verteilte Knoten mit Notbetrieb, Lastenheft M-KNO).

return [
    'Die Knotenkennung besteht aus 1 bis 32 Kleinbuchstaben, Ziffern und Bindestrichen.'
        => 'The node ID consists of 1 to 32 lowercase letters, digits and hyphens.',
    'Der Name ist zu lang (höchstens 64 Zeichen).' => 'The name is too long (at most 64 characters).',
    'Die Adresse dieses Knotens ist ungültig.' => 'The address of this node is invalid.',
    'Die Webadresse muss mit http:// oder https:// beginnen.' => 'The web address must start with http:// or https://.',
    'Der Verbundschlüssel ist ungültig. Bitte einen neuen erzeugen oder den eines anderen Knotens einfügen.'
        => 'The network key is invalid. Please generate a new one or paste the key of another node.',
    'Bitte einen anderen Knoten als Ausweich-Knoten wählen.' => 'Please choose another node as the fallback node.',
    'Der Herzschlag liegt zwischen 2 und 60 Sekunden.' => 'The heartbeat must be between 2 and 60 seconds.',
    'Ein Knoten gilt frühestens nach drei verpassten Herzschlägen als nicht erreichbar (höchstens 600 Sekunden).'
        => 'A node is considered unreachable after three missed heartbeats at the earliest (at most 600 seconds).',
    'Zum Einschalten braucht der Knoten Kennung, Adresse, Nummernbereich und Verbundschlüssel.'
        => 'To switch it on, the node needs an ID, address, number range and network key.',
    'Nummernbereiche sind Ziffernfolgen (1 bis 6 Stellen, nicht mit 0 am Anfang), z. B. 41.'
        => 'Number ranges are digit sequences (1 to 6 digits, not starting with 0), e.g. 41.',
    'Knotenverbund' => 'Node network',
    'Knoten entfernt. Meldet er sich wieder, wird er neu aufgenommen.'
        => 'Node removed. If it reports again, it will be added again.',
    'Neuer Verbundschlüssel erzeugt, aber noch nicht gespeichert. Denselben Schlüssel auf allen Knoten eintragen.'
        => 'New network key generated but not saved yet. Enter the same key on all nodes.',
    '{a} ({nodeA}) überschneidet sich mit {b} ({nodeB})' => '{a} ({nodeA}) overlaps with {b} ({nodeB})',
    'CENX-Knoten im Verbund (Nummern und Ausfall automatisch)'
        => 'CENX node in the network (numbers and failover automatic)',
    'Die Gegenstelle meldet ihre Nummernbereiche selbst; Vorwahl, Nummernbereich und Zugang '
        . 'unten werden dann nicht gebraucht. Einstellungen unter Knotenverbund.'
        => 'The remote site reports its number ranges itself; prefix, number range and access below are '
        . 'not needed then. Settings under Node network.',
    'Kosten der Verbindung' => 'Link cost',
    'Kleiner = bevorzugt, z. B. Glasfaser 10, Richtfunk 50, Satellit 200.'
        => 'Lower = preferred, e.g. fibre 10, radio link 50, satellite 200.',
    'Webadresse der Gegenstelle' => 'Web address of the remote site',
    'Leer = https:// und die Adresse oben.' => 'Empty = https:// and the address above.',
    'vor {n} s' => '{n} s ago',
    'vor {n} min' => '{n} min ago',
    'vor {n} h' => '{n} h ago',
    'Firmentelefonbuch' => 'Company phonebook',
    'Nummernbereiche überschneiden sich: {detail}' => 'Number ranges overlap: {detail}',
    'Knoten im Verbund' => 'Nodes in the network',
    'ausgeschaltet' => 'switched off',
    'Dienst läuft' => 'Service running',
    'Dienst läuft nicht' => 'Service not running',
    'Jeder Knoten ist eine vollständige Telefonanlage mit eigenem Nummernbereich. Die Knoten melden sich '
        . 'gegenseitig alle paar Sekunden, welche Nummern sie erreichen. Fällt die Verbindung weg, telefoniert '
        . 'jeder Knoten lokal weiter; Anrufe zu nicht erreichbaren Knoten hören eine Ansage. Kommen die Knoten '
        . 'wieder zusammen, finden sie sich ohne Eingriff.'
        => 'Every node is a complete PBX with its own number range. Every few seconds the nodes tell each other '
        . 'which numbers they can reach. If the connection is lost, every node keeps working locally; calls to '
        . 'unreachable nodes hear an announcement. When the nodes are back in reach, they find each other '
        . 'without any intervention.',
    'Der Dienst „bin/cenx mesh:run“ hat sich seit über einer Minute nicht gemeldet. Er wird minütlich per Cron '
        . 'gestartet (/etc/cron.d/cenx-telephony).'
        => 'The service "bin/cenx mesh:run" has not reported for more than a minute. It is started every minute '
        . 'by cron (/etc/cron.d/cenx-telephony).',
    'Knoten' => 'Node',
    'Zustand' => 'State',
    'Weg' => 'Path',
    'Verlust' => 'Loss',
    'Zuletzt gehört' => 'Last heard',
    'Abgleich' => 'Sync',
    'Gäste: {numbers}' => 'Guests: {numbers}',
    'dieser Knoten' => 'this node',
    'erreichbar' => 'reachable',
    'nicht erreichbar' => 'unreachable',
    'direkt' => 'direct',
    'über {path}' => 'via {path}',
    'Kosten {cost}, {hops} Sprung/Sprünge' => 'Cost {cost}, {hops} hop(s)',
    'Knoten aus der Liste entfernen? Seine Nummern gelten dann als unbekannt statt als nicht erreichbar.'
        => 'Remove the node from the list? Its numbers are then treated as unknown instead of unreachable.',
    'Noch keine anderen Knoten bekannt. Unter Standortverbindungen einen Nachbarn mit „CENX-Knoten im Verbund“ '
        . 'anlegen; es reicht eine Richtung.'
        => 'No other nodes known yet. Add a neighbour under Site links with "CENX node in the network"; '
        . 'one direction is enough.',
    'Ausweich-Knoten für {node}: {count} Gerätezugang/Gerätezugänge hinterlegt.'
        => 'Fallback node for {node}: {count} device account(s) stored.',
    'Nachbarn (Erstkontakt):' => 'Neighbours (first contact):',
    'Kosten' => 'Cost',
    'Dieser Knoten' => 'This node',
    'Knotenverbund einschalten' => 'Switch on node network',
    'Knotenkennung' => 'Node ID',
    'Eindeutig im ganzen Verbund, Kleinbuchstaben, Ziffern, Bindestrich.'
        => 'Unique in the whole network; lowercase letters, digits, hyphen.',
    'z. B. Gefechtsstand Nord' => 'e.g. Command post north',
    'Eigene Nummernbereiche' => 'Own number ranges',
    'Anfangsziffern der Nebenstellen dieses Knotens, mehrere durch Komma, z. B. 41 für 41000–41999.'
        => 'Leading digits of this node\'s extensions, several separated by commas, e.g. 41 for 41000–41999.',
    'Adresse dieses Knotens' => 'Address of this node',
    'IP-Adresse oder Name, unter dem die anderen Knoten diesen erreichen (SIP und Web).'
        => 'IP address or name under which the other nodes reach this one (SIP and web).',
    'Webadresse für die anderen Knoten' => 'Web address for the other nodes',
    'SIP zwischen den Knoten' => 'SIP between the nodes',
    'Verbundschlüssel' => 'Network key',
    'Auf allen Knoten derselbe. Verschlüsselt und signiert alle Meldungen zwischen den Knoten; daraus wird auch '
        . 'das SIP-Passwort zwischen den Knoten abgeleitet.'
        => 'The same on all nodes. Encrypts and signs all messages between the nodes; the SIP password between '
        . 'the nodes is derived from it as well.',
    'Neuen Schlüssel erzeugen' => 'Generate new key',
    'Notbetrieb' => 'Emergency operation',
    'Ausweich-Knoten für die Geräte dieses Knotens' => 'Fallback node for this node\'s devices',
    'keiner' => 'none',
    'Tischtelefone bekommen ihn als zweiten SIP-Server, Smartphones (Linphone) als zweites Konto. Fällt dieser '
        . 'Knoten aus, melden sich die Geräte dort an und behalten ihre Nummer.'
        => 'Desk phones get it as second SIP server, smartphones (Linphone) as second account. If this node fails, '
        . 'the devices register there and keep their number.',
    'Ansage bei nicht erreichbarem Knoten' => 'Announcement for an unreachable node',
    'Standard (Asterisk: „All circuits are busy now. Please try your call later.“)'
        => 'Default (Asterisk: "All circuits are busy now. Please try your call later.")',
    'Herzschlag alle (Sekunden)' => 'Heartbeat every (seconds)',
    'Nicht erreichbar nach (Sekunden)' => 'Unreachable after (seconds)',
    'Mindestens drei Herzschläge.' => 'At least three heartbeats.',
    'Gemeinsame Stammdaten abgleichen' => 'Synchronise shared master data',
    'Jeder Knoten behält seine eigene Datenbank. Änderungen werden mit Zeitstempel und Ursprungsknoten an die '
        . 'anderen weitergegeben; nach einer Trennung gilt je Eintrag die jüngste Änderung, Konflikte stehen im '
        . 'Ereignisprotokoll. Nebenstellen, Gruppen und Trunks bleiben je Knoten.'
        => 'Every node keeps its own database. Changes are passed on to the others with timestamp and node of '
        . 'origin; after a separation the latest change per entry wins, conflicts appear in the event log. '
        . 'Extensions, groups and trunks stay per node.',
];
