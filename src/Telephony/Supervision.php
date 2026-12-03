<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use PDO;

/**
 * Wer bei wem mithören, flüstern oder aufschalten darf.
 *
 * Die Stufe steht an der Nebenstelle der Teamleitung (spy_mode). Erlaubte
 * Ziele sind alle Nebenstellen (spy_all), einzelne Nebenstellen
 * (extension_spy_targets) oder alle Mitglieder einer Gruppe
 * (extension_spy_groups). Geschützte Nebenstellen (spy_protected) und die
 * eigene sind nie ein Ziel. Dieselbe Regel gilt im Wählplan und im Webclient.
 */
final class Supervision
{
    /**
     * @param array<string, mixed> $supervisor Zeile aus extensions
     * @param list<array<string, mixed>> $extensions alle in Frage kommenden Nebenstellen
     * @param list<int> $targetIds ausgewählte Nebenstellen
     * @param list<int> $groupIds ausgewählte Gruppen
     * @param array<int, list<int>> $groupMembers Gruppen-ID => Nebenstellen-IDs
     * @return list<int> IDs der Nebenstellen, die mitgehört werden dürfen
     */
    public static function allowedTargets(
        array $supervisor,
        array $extensions,
        array $targetIds,
        array $groupIds,
        array $groupMembers,
    ): array {
        if (SpyMode::fromRow($supervisor) === SpyMode::None) {
            return [];
        }
        $all = (int) ($supervisor['spy_all'] ?? 0) === 1;
        $wanted = array_fill_keys(array_map('intval', $targetIds), true);
        foreach ($groupIds as $groupId) {
            foreach ($groupMembers[(int) $groupId] ?? [] as $member) {
                $wanted[(int) $member] = true;
            }
        }
        $self = (int) ($supervisor['id'] ?? 0);
        $allowed = [];
        foreach ($extensions as $ext) {
            $id = (int) $ext['id'];
            if ($id === $self || (int) ($ext['spy_protected'] ?? 0) === 1) {
                continue;
            }
            if ($all || isset($wanted[$id])) {
                $allowed[] = $id;
            }
        }

        return $allowed;
    }

    /**
     * Erlaubte Ziele einer Nebenstelle direkt aus der Datenbank (für den Webclient).
     *
     * @param array<string, mixed> $supervisor
     * @return array<int, true> Nebenstellen-ID => true
     */
    public static function targetsOf(PDO $pdo, array $supervisor): array
    {
        if (SpyMode::fromRow($supervisor) === SpyMode::None) {
            return [];
        }
        $id = (int) $supervisor['id'];
        $extensions = $pdo->query('SELECT id, spy_protected FROM extensions WHERE enabled = 1')->fetchAll();
        $stmt = $pdo->prepare('SELECT extension_id FROM extension_spy_targets WHERE supervisor_id = ?');
        $stmt->execute([$id]);
        $targets = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $stmt = $pdo->prepare('SELECT group_id FROM extension_spy_groups WHERE supervisor_id = ?');
        $stmt->execute([$id]);
        $groups = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $members = [];
        if ($groups !== []) {
            $in = implode(',', array_fill(0, count($groups), '?'));
            $stmt = $pdo->prepare(
                "SELECT group_id, extension_id FROM extension_group_members WHERE group_id IN ({$in})",
            );
            $stmt->execute($groups);
            foreach ($stmt->fetchAll() as $row) {
                $members[(int) $row['group_id']][] = (int) $row['extension_id'];
            }
        }

        return array_fill_keys(self::allowedTargets($supervisor, $extensions, $targets, $groups, $members), true);
    }

    /**
     * Alle Zuordnungen für die Asterisk-Konfiguration.
     *
     * @return array{targets: array<int, list<int>>, groups: array<int, list<int>>}
     */
    public static function loadAll(PDO $pdo): array
    {
        $out = ['targets' => [], 'groups' => []];
        foreach ($pdo->query('SELECT supervisor_id, extension_id FROM extension_spy_targets')->fetchAll() as $row) {
            $out['targets'][(int) $row['supervisor_id']][] = (int) $row['extension_id'];
        }
        foreach ($pdo->query('SELECT supervisor_id, group_id FROM extension_spy_groups')->fetchAll() as $row) {
            $out['groups'][(int) $row['supervisor_id']][] = (int) $row['group_id'];
        }

        return $out;
    }
}
