<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use InvalidArgumentException;
use PDO;

/**
 * Follow Me: Kommt ein Anruf, klingeln nach den eigenen Geräten weitere
 * Nummern nacheinander (jede mit eigener Klingeldauer) oder alle gleichzeitig.
 * Ziele sind interne Nebenstellen oder externe Nummern mit Amtsholung.
 * Nimmt niemand ab, gilt wie sonst „Bei Nichtmelden“ bzw. die Mailbox.
 */
final class FollowMe
{
    public const SEQUENTIAL = 'sequential';
    public const SIMULTANEOUS = 'simultaneous';
    public const MAX_ENTRIES = 6;
    public const DEFAULT_SECONDS = 20;
    public const MIN_SECONDS = 5;
    public const MAX_SECONDS = 120;

    /**
     * @return array<string, string>
     */
    public static function strategies(): array
    {
        return [
            self::SEQUENTIAL => t('nacheinander'),
            self::SIMULTANEOUS => t('gleichzeitig'),
        ];
    }

    /**
     * Ziele aus einem Formular, leere Zeilen fallen weg.
     *
     * @param array<int|string, mixed> $numbers
     * @param array<int|string, mixed> $seconds gleiche Schlüssel wie $numbers
     * @return list<array{number: string, ring_seconds: int}>
     * @throws InvalidArgumentException mit übersetzter Meldung
     */
    public static function parse(array $numbers, array $seconds, string $own): array
    {
        $entries = [];
        foreach ($numbers as $key => $raw) {
            $number = (string) preg_replace('/[\s\/()-]/', '', (string) $raw);
            if ($number === '') {
                continue;
            }
            if (preg_match('/^\+?[0-9]{2,32}$/', $number) !== 1) {
                throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $number]));
            }
            if ($number === $own) {
                throw new InvalidArgumentException(
                    t('Die eigene Nebenstelle klingelt bei Follow Me immer zuerst und gehört nicht in die Liste.'),
                );
            }
            $value = trim((string) ($seconds[$key] ?? ''));
            $ring = $value === '' ? self::DEFAULT_SECONDS : (ctype_digit($value) ? (int) $value : 0);
            if ($ring < self::MIN_SECONDS || $ring > self::MAX_SECONDS) {
                throw new InvalidArgumentException(t(
                    'Die Klingeldauer bei {number} muss zwischen {min} und {max} Sekunden liegen.',
                    ['number' => $number, 'min' => self::MIN_SECONDS, 'max' => self::MAX_SECONDS],
                ));
            }
            $entries[] = ['number' => $number, 'ring_seconds' => $ring];
        }
        if (count($entries) > self::MAX_ENTRIES) {
            throw new InvalidArgumentException(
                t('Follow Me hat höchstens {max} Ziele.', ['max' => self::MAX_ENTRIES]),
            );
        }

        return $entries;
    }

    public static function strategy(string $value): string
    {
        if (!array_key_exists($value, self::strategies())) {
            throw new InvalidArgumentException(t('Unbekannte Reihenfolge für Follow Me.'));
        }

        return $value;
    }

    /**
     * @return list<array{number: string, ring_seconds: int}>
     */
    public static function load(PDO $pdo, int $extensionId): array
    {
        $stmt = $pdo->prepare(
            'SELECT number, ring_seconds FROM extension_followme WHERE extension_id = ? ORDER BY position, id',
        );
        $stmt->execute([$extensionId]);

        return array_map(
            static fn (array $r): array => [
                'number' => (string) $r['number'],
                'ring_seconds' => (int) $r['ring_seconds'],
            ],
            $stmt->fetchAll(),
        );
    }

    /**
     * @param list<array{number: string, ring_seconds: int}> $entries
     */
    public static function save(PDO $pdo, int $extensionId, array $entries): void
    {
        $pdo->prepare('DELETE FROM extension_followme WHERE extension_id = ?')->execute([$extensionId]);
        $insert = $pdo->prepare(
            'INSERT INTO extension_followme (extension_id, position, number, ring_seconds) VALUES (?, ?, ?, ?)',
        );
        foreach (array_values($entries) as $i => $entry) {
            $insert->execute([$extensionId, $i + 1, $entry['number'], $entry['ring_seconds']]);
        }
    }

    /**
     * @return array<int, list<array{number: string, ring_seconds: int}>> Nebenstellen-ID => Ziele
     */
    public static function loadAll(PDO $pdo): array
    {
        $all = [];
        $rows = $pdo->query(
            'SELECT extension_id, number, ring_seconds FROM extension_followme ORDER BY extension_id, position, id',
        )->fetchAll();
        foreach ($rows as $row) {
            $all[(int) $row['extension_id']][] = [
                'number' => (string) $row['number'],
                'ring_seconds' => (int) $row['ring_seconds'],
            ];
        }

        return $all;
    }
}
