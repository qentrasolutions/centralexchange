<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use InvalidArgumentException;
use PDO;

/**
 * Interne Nummern teilen sich einen Nummernraum: Nebenstellen, Klingelgruppen,
 * Warteschlangen, Sprachmenüs und Durchsagen dürfen sich nicht überschneiden.
 */
final class InternalNumbers
{
    /** Tabelle => Spalte */
    private const SOURCES = [
        'extensions' => 'number',
        'ring_groups' => 'number',
        'queues' => 'number',
        'ivrs' => 'number',
        'extension_groups' => 'paging_number',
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
        if (in_array($number, ExtensionNumber::EMERGENCY_NUMBERS, true)) {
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

        return $number;
    }
}
