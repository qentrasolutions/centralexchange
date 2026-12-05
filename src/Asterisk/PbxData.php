<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

/**
 * Alles aus der Datenbank, was über Nebenstellen, Trunks und Durchwahlen
 * hinaus in die Asterisk-Konfiguration einfließt. Zeilen wie aus PDO, mit
 * zusätzlich geladenen Mitgliedern (members: Liste von Nebenstellen-IDs)
 * bzw. Tasten (options).
 */
final class PbxData
{
    /**
     * @param list<array<string, mixed>> $groups
     * @param list<array<string, mixed>> $ringGroups
     * @param list<array<string, mixed>> $queues
     * @param list<array<string, mixed>> $ivrs
     * @param list<array<string, mixed>> $schedules
     * @param list<array<string, mixed>> $outboundRules nur aktive, sortiert
     * @param list<array<string, mixed>> $siteLinks nur aktive
     * @param list<array<string, mixed>> $contacts Firmentelefonbuch
     * @param list<string> $blockedNumbers Sperrliste eingehend
     * @param list<string> $blockedOutbound Sperrliste ausgehend
     * @param list<array<string, mixed>> $restrictions aktive Anrufbeschränkungen mit
     *        exempt_extensions und exempt_groups (IDs)
     * @param array<int, array{kind: string, rate: int}> $prompts
     * @param array<int, list<array{number: string, ring_seconds: int}>> $followMe Nebenstellen-ID => Ziele
     * @param array<int, list<int>> $spyTargets Nebenstellen-ID der Teamleitung => erlaubte Nebenstellen
     * @param array<int, list<int>> $spyGroups Nebenstellen-ID der Teamleitung => erlaubte Gruppen
     * @param list<array<string, mixed>> $parkingLots nach ID sortiert
     * @param list<array<string, mixed>> $conferenceRooms mit members (Moderatoren-Nebenstellen)
     * @param list<array<string, mixed>> $pagingGroups Durchsage-Gruppen mit members (hören) und
     *        senders (dürfen durchsagen, leer = alle), nach Priorität sortiert
     * @param list<array<string, mixed>> $meshNodes bekannte Knoten des Verbunds mit SIP-Adresse
     * @param list<array<string, mixed>> $meshGuests Ausweich-Konten anderer Knoten
     * @param list<array<string, mixed>> $faxBoxes Faxboxen, nach ID sortiert
     */
    public function __construct(
        public readonly array $groups = [],
        public readonly array $ringGroups = [],
        public readonly array $queues = [],
        public readonly array $ivrs = [],
        public readonly array $schedules = [],
        public readonly array $outboundRules = [],
        public readonly array $siteLinks = [],
        public readonly array $contacts = [],
        public readonly array $blockedNumbers = [],
        public readonly array $prompts = [],
        public readonly array $blockedOutbound = [],
        public readonly array $restrictions = [],
        public readonly int $year = 2026,
        public readonly array $followMe = [],
        public readonly array $spyTargets = [],
        public readonly array $spyGroups = [],
        public readonly array $parkingLots = [],
        public readonly array $conferenceRooms = [],
        public readonly array $pagingGroups = [],
        public readonly ?\Cenx\Mesh\MeshSettings $mesh = null,
        public readonly array $meshNodes = [],
        public readonly array $meshGuests = [],
        public readonly array $faxBoxes = [],
    ) {
    }
}
