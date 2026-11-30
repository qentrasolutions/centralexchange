<?php

declare(strict_types=1);

namespace CentralExchange\Asterisk;

/**
 * Berechtigungsstufen für ausgehende Gespräche (F-TEL-08, NF-SEC-05).
 * Eine Stufe erlaubt sich selbst und alle niedrigeren.
 * Die Werte entsprechen extensions.outbound_permission.
 */
enum NumberClass: string
{
    case Internal = 'internal';
    case National = 'national';
    case Mobile = 'mobile';
    case International = 'international';
    case Premium = 'premium';

    public function level(): int
    {
        return match ($this) {
            self::Internal => 0,
            self::National => 1,
            self::Mobile => 2,
            self::International => 3,
            self::Premium => 4,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'nur intern',
            self::National => 'Inland (Festnetz)',
            self::Mobile => 'Inland inkl. Mobilnetz',
            self::International => 'Ausland',
            self::Premium => 'Mehrwertnummern',
        };
    }

    /**
     * Wählmuster (nach Abzug der Amtsholung) und ihre Klasse, für österreichische
     * Rufnummern. Asterisk wählt immer das spezifischste passende Muster.
     *
     * @return array<string, self>
     */
    public static function austrianPatterns(): array
    {
        return [
            '_00X.' => self::International,
            '_0900X.' => self::Premium,
            '_0901X.' => self::Premium,
            '_0930X.' => self::Premium,
            '_0931X.' => self::Premium,
            '_0939X.' => self::Premium,
            '_06X.' => self::Mobile,
            '_0[1-578]X.' => self::National,
            '_09X.' => self::National,
            '_[1-9]X.' => self::National,
        ];
    }

    /**
     * Gleiche Einteilung in PHP, für Tests und spätere Anzeige im Webinterface.
     */
    public static function classify(string $number): self
    {
        return match (true) {
            str_starts_with($number, '00') => self::International,
            (bool) preg_match('/^09(00|01|30|31|39)/', $number) => self::Premium,
            str_starts_with($number, '06') => self::Mobile,
            default => self::National,
        };
    }
}
