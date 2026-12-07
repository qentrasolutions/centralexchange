<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use InvalidArgumentException;
use PDO;

/**
 * Interne Nummern teilen sich einen Nummernraum: Nebenstellen, Klingelgruppen,
 * Warteschlangen, Sprachmenüs, Durchsagen, Parknummern, Konferenzräume und
 * Faxboxen und die Positionen der Parkplätze dürfen sich nicht überschneiden.
 */
final class InternalNumbers
{
    /** Tabelle => Spalte */
    private const SOURCES = [
        'extensions' => 'number',
        'ring_groups' => 'number',
        'queues' => 'number',
        'ivrs' => 'number',
        'paging_groups' => 'number',
        'parking_lots' => 'number',
        'conference_rooms' => 'number',
        'fax_boxes' => 'number',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Prüft Format und Eindeutigkeit. Gruppen, Schlangen und Menüs dürfen
     * eine andere Länge als Nebenstellen haben (z. B. 600 neben 10-stelligen Nummern).
     */
    public function assertFree(string $number, string $ownTable, ?int $ownId): string
    {
        $number = trim($number);
        if (!preg_match('/^[1-9][0-9]{1,5}$/', $number)) {
            throw new InvalidArgumentException(
                t('Eine interne Nummer hat 2 bis 6 Ziffern und beginnt nicht mit 0.'),
            );
        }
        if (in_array($number, EmergencyNumbers::numbers($this->pdo), true)) {
            throw new InvalidArgumentException(
                t('{number} ist eine Notrufnummer.', ['number' => $number]),
            );
        }
        foreach (self::SOURCES as $table => $column) {
            $sql = "SELECT COUNT(*) FROM {$table} WHERE {$column} = ?";
            $params = [$number];
            if ($table === $ownTable && $ownId !== null) {
                $sql .= ' AND id <> ?';
                $params[] = $ownId;
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new InvalidArgumentException(
                    t('Die Nummer {number} ist schon vergeben.', ['number' => $number]),
                );
            }
        }
        foreach ($this->parkingRanges($ownTable === 'parking_lots' ? $ownId : null) as $range) {
            if (ctype_digit($number) && (int) $number >= $range['start'] && (int) $number <= $range['end']) {
                throw new InvalidArgumentException(t(
                    'Die Nummer {number} ist eine Parkposition von „{name}“.',
                    ['number' => $number, 'name' => $range['name']],
                ));
            }
        }

        return $number;
    }

    /**
     * Parkpositionen start … start+count-1: dürfen keine andere interne Nummer
     * und keine Position eines anderen Parkplatzes überdecken.
     *
     * @return string erste Position, geprüft
     */
    public function assertSlotsFree(string $start, int $count, string $parkNumber, ?int $ownLotId): string
    {
        $start = trim($start);
        if (!preg_match('/^[1-9][0-9]{1,5}$/', $start)) {
            throw new InvalidArgumentException(
                t('Eine interne Nummer hat 2 bis 6 Ziffern und beginnt nicht mit 0.'),
            );
        }
        $first = (int) $start;
        $last = $first + $count - 1;
        if (strlen((string) $last) !== strlen($start)) {
            throw new InvalidArgumentException(t(
                'Die Parkpositionen {first} bis {last} müssen gleich viele Ziffern haben.',
                ['first' => $first, 'last' => $last],
            ));
        }
        if (ctype_digit($parkNumber) && (int) $parkNumber >= $first && (int) $parkNumber <= $last) {
            throw new InvalidArgumentException(
                t('Die Parknummer darf nicht zwischen den Parkpositionen liegen.'),
            );
        }
        foreach (EmergencyNumbers::numbers($this->pdo) as $emergency) {
            if (strlen($emergency) === strlen($start) && (int) $emergency >= $first && (int) $emergency <= $last) {
                throw new InvalidArgumentException(t('{number} ist eine Notrufnummer.', ['number' => $emergency]));
            }
        }
        foreach (self::SOURCES as $table => $column) {
            // Nur Nummern mit gleich vielen Ziffern können eine Position sein (701 ≠ 0701)
            $sql = "SELECT {$column} FROM {$table} WHERE CHAR_LENGTH({$column}) = ?"
                . " AND CAST({$column} AS UNSIGNED) BETWEEN ? AND ?";
            $params = [strlen($start), $first, $last];
            if ($table === 'parking_lots' && $ownLotId !== null) {
                $sql .= ' AND id <> ?';
                $params[] = $ownLotId;
            }
            $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
            $stmt->execute($params);
            $taken = $stmt->fetchColumn();
            if ($taken !== false) {
                throw new InvalidArgumentException(t(
                    'Die Parkpositionen {first} bis {last} überschneiden sich mit der Nummer {number}.',
                    ['first' => $first, 'last' => $last, 'number' => $taken],
                ));
            }
        }
        foreach ($this->parkingRanges($ownLotId) as $range) {
            if ($first <= $range['end'] && $last >= $range['start']) {
                throw new InvalidArgumentException(t(
                    'Die Parkpositionen {first} bis {last} überschneiden sich mit „{name}“.',
                    ['first' => $first, 'last' => $last, 'name' => $range['name']],
                ));
            }
        }

        return $start;
    }

    /**
     * Eine Notrufnummer darf keine interne Nummer überdecken (Nebenstelle,
     * Gruppe, Parkposition …), sonst wäre diese nicht mehr erreichbar.
     */
    public function assertNotInternal(string $number): void
    {
        foreach (self::SOURCES as $table => $column) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = ?");
            $stmt->execute([$number]);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new InvalidArgumentException(
                    t('Die Nummer {number} ist schon intern vergeben.', ['number' => $number]),
                );
            }
        }
        foreach ($this->parkingRanges(null) as $range) {
            if (
                strlen($number) === strlen((string) $range['start'])
                && (int) $number >= $range['start'] && (int) $number <= $range['end']
            ) {
                throw new InvalidArgumentException(t(
                    'Die Nummer {number} ist eine Parkposition von „{name}“.',
                    ['number' => $number, 'name' => $range['name']],
                ));
            }
        }
    }

    /**
     * @return list<array{start: int, end: int, name: string}>
     */
    private function parkingRanges(?int $exceptId): array
    {
        $ranges = [];
        foreach ($this->pdo->query('SELECT id, name, slot_start, slot_count FROM parking_lots')->fetchAll() as $row) {
            if ($exceptId !== null && (int) $row['id'] === $exceptId) {
                continue;
            }
            $start = (int) $row['slot_start'];
            $ranges[] = [
                'start' => $start,
                'end' => $start + (int) $row['slot_count'] - 1,
                'name' => (string) $row['name'],
            ];
        }

        return $ranges;
    }
}
