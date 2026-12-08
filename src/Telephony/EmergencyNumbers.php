<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * Notrufnummern (F-TEL-07): frei einrichtbar unter Ausgehende Regeln >
 * Notrufnummern. Hier stehen die Vorlagen je Land und die Abfrage, welche
 * Nummern gerade als Notruf gelten (dürfen keine interne Nummer sein).
 */
final class EmergencyNumbers
{
    /**
     * Vorlagen: Land => [Nummer => Name]. Die erste Vorlage ist die
     * Grundausstattung neuer Anlagen.
     */
    public static function templates(): array
    {
        return [
            'at' => [
                'label' => t('Österreich'),
                'numbers' => [
                    '112' => t('Euronotruf'),
                    '122' => t('Feuerwehr'),
                    '133' => t('Polizei'),
                    '144' => t('Rettung'),
                    '140' => t('Bergrettung'),
                    '141' => t('Ärztenotdienst'),
                    '128' => t('Gasnotruf'),
                    '147' => t('Rat auf Draht'),
                    '142' => t('Telefonseelsorge'),
                    '1450' => t('Gesundheitsberatung'),
                ],
            ],
            'de' => [
                'label' => t('Deutschland'),
                'numbers' => [
                    '112' => t('Euronotruf, Feuerwehr und Rettung'),
                    '110' => t('Polizei'),
                    '116117' => t('Ärztlicher Bereitschaftsdienst'),
                ],
            ],
            'ch' => [
                'label' => t('Schweiz'),
                'numbers' => [
                    '112' => t('Euronotruf'),
                    '117' => t('Polizei'),
                    '118' => t('Feuerwehr'),
                    '144' => t('Sanität'),
                    '1414' => t('Rega'),
                    '145' => t('Vergiftungsnotfall'),
                ],
            ],
        ];
    }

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
