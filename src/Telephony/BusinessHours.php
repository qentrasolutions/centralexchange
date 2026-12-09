<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Geschäftszeiten (F-ACD-03): Öffnungszeiten und Pausen je Wochentag,
 * gesetzliche Feiertage in Österreich und eigene Feiertage/Schließtage.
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
     * Gesetzliche Feiertage im Zeitraum: dieses und die nächsten zwei Jahre.
     * Asterisk vergleicht mit dem heutigen Datum.
     *
     * @return list<string> JJJJ-MM-TT
     */
    public static function closedDays(bool $holidays, int $fromYear): array
    {
        if (!$holidays) {
            return [];
        }
        $days = [];
        for ($year = $fromYear; $year <= $fromYear + 2; $year++) {
            array_push($days, ...self::austrianHolidays($year));
        }

        return $days;
    }

    /**
     * Eine Uhrzeit "8:00", "08.00" oder "24:00" → "08:00"; leer → null.
     */
    public static function parseTime(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        if (!preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', $text, $m) && $text !== '24:00') {
            throw new InvalidArgumentException(t('Ungültige Uhrzeit: {time} (Beispiel: 12:00)', ['time' => $text]));
        }

        return $text === '24:00' ? '24:00' : sprintf('%02d:%02d', $m[1], $m[2]);
    }

    /**
     * Datum "24.12.2026", "24.12.26" oder "2026-12-24" → "2026-12-24"; leer → null.
     */
    public static function parseDate(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $text;
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2}|\d{4})$/', $text, $m)) {
            $year = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
            if (checkdate((int) $m[2], (int) $m[1], $year)) {
                return sprintf('%04d-%02d-%02d', $year, $m[2], $m[1]);
            }
        }
        throw new InvalidArgumentException(t('Ungültiges Datum: {date} (Beispiel: 24.12.2026)', ['date' => $text]));
    }

    /**
     * Prüft einen Feiertag aus dem Formular und gibt ihn normalisiert zurück.
     *
     * @param array<string, mixed> $input name, date_from, date_to, time_from, time_to, yearly, prompt_id
     * @return array{name: string, date_from: string, date_to: string, time_from: ?string, time_to: ?string,
     *     yearly: int, prompt_id: ?int}
     */
    public static function holiday(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException(t('Bitte eine Bezeichnung für den Feiertag eintragen.'));
        }
        if (mb_strlen($name) > 64 || preg_match('/[\x00-\x1F\x7F]/u', $name)) {
            throw new InvalidArgumentException(t('Die Bezeichnung „{name}“ ist zu lang oder enthält Steuerzeichen.', [
                'name' => mb_substr($name, 0, 64),
            ]));
        }
        $from = self::parseDate((string) ($input['date_from'] ?? ''));
        if ($from === null) {
            throw new InvalidArgumentException(t('{name}: Bitte ein Datum eintragen.', ['name' => $name]));
        }
        $to = self::parseDate((string) ($input['date_to'] ?? '')) ?? $from;
        $timeFrom = self::parseTime((string) ($input['time_from'] ?? ''));
        $timeTo = self::parseTime((string) ($input['time_to'] ?? ''));
        if ($timeFrom === '24:00') {
            throw new InvalidArgumentException(t('Ungültige Uhrzeit: {time} (Beispiel: 12:00)', ['time' => '24:00']));
        }
        if ($timeFrom === '00:00') {
            $timeFrom = null;
        }
        if ($timeTo === '24:00') {
            $timeTo = null;
        }
        if (strcmp($to . ' ' . ($timeTo ?? '24:00'), $from . ' ' . ($timeFrom ?? '00:00')) <= 0) {
            throw new InvalidArgumentException(t('{name}: Das Ende liegt vor dem Beginn.', ['name' => $name]));
        }
        $yearly = ($input['yearly'] ?? '') === '1' || ($input['yearly'] ?? null) === 1 ? 1 : 0;
        $days = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;
        if ($yearly === 1 && $days > 180) {
            throw new InvalidArgumentException(
                t('{name}: Ein jährlicher Zeitraum darf höchstens ein halbes Jahr lang sein.', ['name' => $name]),
            );
        }
        $prompt = (string) ($input['prompt_id'] ?? '');

        return [
            'name' => $name,
            'date_from' => $from,
            'date_to' => $to,
            'time_from' => $timeFrom,
            'time_to' => $timeTo,
            'yearly' => $yearly,
            'prompt_id' => preg_match('/^[1-9]\d*$/', $prompt) ? (int) $prompt : null,
        ];
    }

    /**
     * Zeiträume, in denen ein Feiertag gilt, als "JJJJ-MM-TT HH:MM" (Ende
     * ausschließlich, 24:00 für Tagesende). Jährliche Einträge für das Vorjahr
     * (Zeitraum über den Jahreswechsel), dieses und die nächsten zwei Jahre.
     *
     * @param array<string, mixed> $holiday Zeile aus schedule_holidays
     * @return list<array{0: string, 1: string}>
     */
    public static function holidayWindows(array $holiday, int $fromYear): array
    {
        $from = (string) $holiday['date_from'];
        $to = (string) $holiday['date_to'];
        $start = ' ' . ($holiday['time_from'] ?? null ?: '00:00');
        $end = ' ' . ($holiday['time_to'] ?? null ?: '24:00');
        if ((int) ($holiday['yearly'] ?? 0) !== 1) {
            return [[$from . $start, $to . $end]];
        }
        $first = new DateTimeImmutable($from);
        $length = $first->diff(new DateTimeImmutable($to))->days;
        $windows = [];
        for ($year = $fromYear - 1; $year <= $fromYear + 2; $year++) {
            $month = (int) $first->format('n');
            $day = (int) $first->format('j');
            if (!checkdate($month, $day, $year)) {
                continue; // 29. Februar nur in Schaltjahren
            }
            $begin = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
            $windows[] = [
                $begin->format('Y-m-d') . $start,
                $begin->modify("+{$length} days")->format('Y-m-d') . $end,
            ];
        }

        return $windows;
    }

    /**
     * Datum und Uhrzeit eines Feiertags für die Liste, z. B. "24.12. – 26.12." und "ab 12:00".
     *
     * @param array<string, mixed> $holiday
     * @return array{date: string, time: string}
     */
    public static function describeHoliday(array $holiday): array
    {
        $format = (int) ($holiday['yearly'] ?? 0) === 1 ? 'd.m.' : 'd.m.Y';
        $from = (new DateTimeImmutable((string) $holiday['date_from']))->format($format);
        $to = (new DateTimeImmutable((string) $holiday['date_to']))->format($format);
        $timeFrom = (string) ($holiday['time_from'] ?? '');
        $timeTo = (string) ($holiday['time_to'] ?? '');
        $time = match (true) {
            $timeFrom === '' && $timeTo === '' => t('ganztägig'),
            $timeTo === '' => t('ab {time}', ['time' => $timeFrom]),
            $timeFrom === '' => t('bis {time}', ['time' => $timeTo]),
            default => $timeFrom . ' – ' . $timeTo,
        };

        return ['date' => $from === $to ? $from : $from . ' – ' . $to, 'time' => $time];
    }
}
