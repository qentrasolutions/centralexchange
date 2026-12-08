<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * Notrufnummern (F-TEL-07): frei einrichtbar unter Ausgehende Regeln >
 * Notrufnummern. Hier steht die Abfrage, welche
 * Nummern gerade als Notruf gelten (dürfen keine interne Nummer sein).
 */
final class EmergencyNumbers
{
    /**
     * Nummern, die als Notruf gelten. Ohne Datenbank (oder vor der Migration)
     * die bisher fest eingebauten Nummern.
     *
     * @return list<string>
     */
    public static function numbers(?PDO $pdo): array
    {
        if ($pdo === null) {
            return ExtensionNumber::EMERGENCY_NUMBERS;
        }
        try {
            $numbers = $pdo->query('SELECT number FROM emergency_numbers')->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException) {
            return ExtensionNumber::EMERGENCY_NUMBERS;
        }

        return array_values(array_map('strval', $numbers));
    }

    /**
     * Prüft das Format einer Notrufnummer: 2 bis 15 Ziffern, nicht mit 0
     * (die 0 ist die Amtsholung; mit Amtsholung gewählt geht sie trotzdem).
     */
    public static function normalize(string $number): string
    {
        $number = (string) preg_replace('/[\s\/()-]/', '', $number);
        if (!preg_match('/^[1-9][0-9]{1,14}$/', $number)) {
            throw new InvalidArgumentException(
                t('Eine Notrufnummer hat 2 bis 15 Ziffern und beginnt nicht mit 0.'),
            );
        }

        return $number;
    }
}
