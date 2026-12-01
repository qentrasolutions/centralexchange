<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use InvalidArgumentException;

/**
 * Prüft interne Kurzwahlen (F-TEL-01) gegen die eingestellte Länge und
 * gegen Nummern, die nie eine Nebenstelle sein dürfen (Notrufe, F-TEL-07).
 */
final class ExtensionNumber
{
    /** Österreichische Notrufnummern und Euronotruf. */
    public const EMERGENCY_NUMBERS = ['112', '122', '128', '133', '140', '141', '144', '147'];

    public static function validate(string $number, int $length): string
    {
        if ($length < 2 || $length > 6) {
            throw new InvalidArgumentException(t('Die Länge der Kurzwahl muss zwischen 2 und 6 Ziffern liegen.'));
        }
        if (!preg_match('/^[1-9][0-9]*$/', $number)) {
            throw new InvalidArgumentException(t('Eine Nebenstelle besteht nur aus Ziffern und beginnt nicht mit 0.'));
        }
        if (strlen($number) !== $length) {
            throw new InvalidArgumentException(
                t('Eine Nebenstelle hat genau {length} Ziffern.', ['length' => $length]),
            );
        }
        if (in_array($number, self::EMERGENCY_NUMBERS, true)) {
            throw new InvalidArgumentException(
                t('{number} ist eine Notrufnummer und kann keine Nebenstelle sein.', ['number' => $number]),
            );
        }

        return $number;
    }
}
