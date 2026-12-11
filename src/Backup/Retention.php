<?php

declare(strict_types=1);

namespace Tx9\Backup;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Aufbewahrungsregeln (Großvater-Vater-Sohn): Behalten werden
 *   - die $last neuesten Sicherungen,
 *   - für die letzten $daily Tage mit einer Sicherung je Tag die jüngste,
 *   - für die letzten $weekly Wochen (ISO, Montag bis Sonntag) je Woche die jüngste,
 *   - für die letzten $monthly Monate je Monat die jüngste.
 * Eine Sicherung kann mehrere Regeln erfüllen; gelöscht wird nur, was keine
 * Regel behält. Gezählt werden nur Tage/Wochen/Monate, in denen es eine
 * Sicherung gibt: Fällt der Server eine Woche aus, gehen dadurch keine älteren
 * Stände verloren. Tage, Wochen und Monate gelten in der Zeitzone des Servers.
 *
 * Nur Dateinamen nach ArchiveName::BACKUP_PATTERN werden betrachtet; fremde
 * Dateien und hochgeladene Archive werden nie gelöscht.
 */
final class Retention
{
    public const MAX_LAST = 1000;
    public const MAX_DAILY = 365;
    public const MAX_WEEKLY = 520;
    public const MAX_MONTHLY = 240;

    public readonly int $last;
    public readonly int $daily;
    public readonly int $weekly;
    public readonly int $monthly;

    public function __construct(
        int $last,
        int $daily = 0,
        int $weekly = 0,
        int $monthly = 0,
        private readonly ?DateTimeZone $timezone = null,
    ) {
        // Die neueste Sicherung bleibt immer: sonst löschte die Aufbewahrung gerade erstellte Stände.
        $this->last = max(1, min($last, self::MAX_LAST));
        $this->daily = max(0, min($daily, self::MAX_DAILY));
        $this->weekly = max(0, min($weekly, self::MAX_WEEKLY));
        $this->monthly = max(0, min($monthly, self::MAX_MONTHLY));
    }

    /**
     * @param list<string> $names Dateinamen in einem Verzeichnis oder Ziel
     * @return list<string> zu löschende Sicherungen, neueste zuerst
     */
    public function expired(array $names): array
    {
        $keep = $this->kept($names);

        return array_values(array_filter(
            self::sorted($names),
            static fn (string $name): bool => !isset($keep[$name]),
        ));
    }

    /**
     * Welche Sicherung wegen welcher Regel bleibt.
     *
     * @param list<string> $names
     * @return array<string, list<string>> Name => Regeln ('last', 'daily', 'weekly', 'monthly')
     */
    public function kept(array $names): array
    {
        $sorted = self::sorted($names);
        $keep = [];
        foreach (array_slice($sorted, 0, $this->last) as $name) {
            $keep[$name][] = 'last';
        }
        $buckets = [
            'daily' => [$this->daily, 'Y-m-d'],
            'weekly' => [$this->weekly, 'o-W'],
            'monthly' => [$this->monthly, 'Y-m'],
        ];
        foreach ($buckets as $rule => [$count, $format]) {
            if ($count === 0) {
                continue;
            }
            $seen = [];
            foreach ($sorted as $name) {
                $bucket = $this->time($name)->format($format);
                if (isset($seen[$bucket])) {
                    continue;
                }
                if (count($seen) >= $count) {
                    break;
                }
                $seen[$bucket] = true;
                $keep[$name][] = $rule;
            }
        }

        return $keep;
    }

    /**
     * Kurzbeschreibung für die Oberfläche, z. B. "neueste 7, 14 Tage, 8 Wochen, 12 Monate".
     */
    public function describe(): string
    {
        $parts = [t('neueste {count}', ['count' => $this->last])];
        if ($this->daily > 0) {
            $parts[] = t('{count} Tage', ['count' => $this->daily]);
        }
        if ($this->weekly > 0) {
            $parts[] = t('{count} Wochen', ['count' => $this->weekly]);
        }
        if ($this->monthly > 0) {
            $parts[] = t('{count} Monate', ['count' => $this->monthly]);
        }

        return implode(', ', $parts);
    }

    /**
     * Ungefähr so viele Sicherungen liegen bei täglicher Sicherung höchstens vor.
     */
    public function maximum(): int
    {
        return $this->last + $this->daily + $this->weekly + $this->monthly;
    }

    /**
     * @param list<string> $names
     * @return list<string> nur Sicherungen, neueste zuerst
     */
    private static function sorted(array $names): array
    {
        $backups = array_values(array_unique(array_filter($names, ArchiveName::isBackup(...))));
        // Ohne Namensanfang (tx9-/cenx-) enthält der Rest Datum und Uhrzeit in fester
        // Breite: absteigend sortiert = neueste zuerst.
        usort($backups, static fn (string $a, string $b): int => strcmp(self::sortKey($b), self::sortKey($a)));

        return $backups;
    }

    private static function sortKey(string $name): string
    {
        return (string) preg_replace('/^(?:tx9|cenx)-backup-/', '', $name);
    }

    private function time(string $name): DateTimeImmutable
    {
        preg_match(ArchiveName::BACKUP_PATTERN, $name, $m);
        $utc = DateTimeImmutable::createFromFormat('Ymd His', $m[1] . ' ' . $m[2], new DateTimeZone('UTC'));

        return ($utc ?: new DateTimeImmutable('@0'))->setTimezone($this->timezone ?? Schedule::serverTimezone());
    }
}
