<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Bürozeiten, Feiertage und Sonderzeiten eines Zeitplans (F-ACD-03).
 */
final class BusinessHours
{
    /** ISO-Wochentag => Kürzel in GotoIfTime */
    public const DAYS = [1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun'];

    /**
     * @return array<int, string>
     */
    public static function dayLabels(): array
    {
        return [
            1 => t('Montag'),
            2 => t('Dienstag'),
            3 => t('Mittwoch'),
            4 => t('Donnerstag'),
            5 => t('Freitag'),
            6 => t('Samstag'),
            7 => t('Sonntag'),
        ];
    }

    /**
     * "08:00-12:00, 13:00-17:00" → [["08:00", "12:00"], ["13:00", "17:00"]]
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function parseRanges(string $text): array
    {
        $ranges = [];
        foreach (preg_split('/[,;\s]+/', trim($text)) ?: [] as $part) {
            if ($part === '') {
                continue;
            }
            if (!preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)-([01]?\d|2[0-4])[:.]([0-5]\d)$/', $part, $m)) {
                throw new InvalidArgumentException(
                    t('Ungültige Zeitspanne: {range} (Beispiel: 08:00-12:00)', ['range' => $part]),
                );
            }
            $from = sprintf('%02d:%02d', $m[1], $m[2]);
            $to = sprintf('%02d:%02d', $m[3], $m[4]);
            if ($to === '24:00') {
                $to = '23:59';
            }
            if (strcmp($from, $to) >= 0) {
                throw new InvalidArgumentException(
                    t('Ungültige Zeitspanne: {range} (Beispiel: 08:00-12:00)', ['range' => $part]),
                );
            }
            $ranges[] = [$from, $to];
        }

        return $ranges;
    }

    /**
     * @param array<int|string, mixed> $hours Wochentag => Liste von [von, bis]
     */
    public static function encode(array $hours): string
    {
        return json_encode($hours, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<int, list<array{0: string, 1: string}>>
     */
    public static function decode(string $json): array
    {
        $data = json_decode($json, true);
        $hours = [];
        foreach (self::DAYS as $day => $_) {
            $ranges = is_array($data) && is_array($data[(string) $day] ?? null) ? $data[(string) $day] : [];
            $hours[$day] = [];
            foreach ($ranges as $range) {
                if (is_array($range) && count($range) === 2) {
                    $hours[$day][] = [(string) $range[0], (string) $range[1]];
                }
            }
        }

        return $hours;
    }

    /**
     * @param list<array{0: string, 1: string}> $ranges
     */
    public static function formatRanges(array $ranges): string
    {
        return implode(', ', array_map(static fn (array $r): string => $r[0] . '-' . $r[1], $ranges));
    }

    /**
     * Gesetzliche Feiertage in Österreich.
     *
     * @return list<string> Daten als JJJJ-MM-TT
     */
    public static function austrianHolidays(int $year): array
    {
        $easter = self::easterSunday($year);
        $fixed = ['01-01', '01-06', '05-01', '08-15', '10-26', '11-01', '12-08', '12-25', '12-26'];
        $dates = array_map(static fn (string $d): string => "{$year}-{$d}", $fixed);
        foreach ([1, 39, 50, 60] as $offset) {
            // Ostermontag, Christi Himmelfahrt, Pfingstmontag, Fronleichnam
            $dates[] = $easter->modify("+{$offset} days")->format('Y-m-d');
        }
        sort($dates);

        return $dates;
    }

    /** Ostersonntag nach dem gregorianischen Kalender (Algorithmus von Meeus/Jones/Butcher). */
    public static function easterSunday(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    /**
     * Sonderzeiten: "24.12." (jedes Jahr), "31.12.2026" oder "2026-12-31", eine pro Zeile.
     *
     * @return list<string> normalisierte Einträge: MM-DD (jährlich) oder JJJJ-MM-TT
     */
    public static function parseDates(string $text): array
    {
        $dates = [];
        foreach (preg_split('/[\r\n,;]+/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(\d{1,2})\.(\d{1,2})\.$/', $line, $m) && checkdate((int) $m[2], (int) $m[1], 2024)) {
                $dates[] = sprintf('%02d-%02d', $m[2], $m[1]);
            } elseif (
                preg_match(
                    '/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/',
                    $line,
                    $m,
                ) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])
            ) {
                $dates[] = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            } elseif (
                preg_match(
                    '/^(\d{4})-(\d{2})-(\d{2})$/',
                    $line,
                    $m,
                ) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ) {
                $dates[] = $line;
            } else {
                throw new InvalidArgumentException(
                    t('Ungültiges Datum: {date} (Beispiele: 24.12. oder 31.12.2026)', ['date' => $line]),
                );
            }
        }

        return array_values(array_unique($dates));
    }

    /**
     * Alle geschlossenen Tage im Zeitraum: Feiertage und Sonderzeiten für dieses
     * und die nächsten zwei Jahre. Asterisk vergleicht mit dem heutigen Datum.
     *
     * @return list<string> JJJJ-MM-TT
     */
    public static function closedDays(bool $holidays, string $closedDates, int $fromYear): array
    {
        $days = [];
        $entries = [];
        try {
            $entries = self::parseDates($closedDates);
        } catch (InvalidArgumentException) {
            // ungültige Einträge wurden beim Speichern abgewiesen
        }
        for ($year = $fromYear; $year <= $fromYear + 2; $year++) {
            if ($holidays) {
                array_push($days, ...self::austrianHolidays($year));
            }
            foreach ($entries as $entry) {
                if (strlen($entry) === 5) {
                    $days[] = "{$year}-{$entry}";
                } elseif (str_starts_with($entry, (string) $year)) {
                    $days[] = $entry;
                }
            }
        }
        $days = array_values(array_unique($days));
        sort($days);

        return $days;
    }
}
