<?php

declare(strict_types=1);

namespace Cenx\Backup;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Zeitplan der automatischen Sicherung: täglich oder wöchentlich zu einer
 * Uhrzeit in der Zeitzone des Servers. War der Server zur geplanten Zeit aus,
 * wird die verpasste Sicherung beim nächsten Lauf einmal nachgeholt.
 */
final class Schedule
{
    public const OFF = 'off';
    public const DAILY = 'daily';
    public const WEEKLY = 'weekly';

    public const LABELS = [
        self::OFF => 'Aus',
        self::DAILY => 'Täglich',
        self::WEEKLY => 'Wöchentlich',
    ];

    public const WEEKDAYS = [
        1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag',
        5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag',
    ];

    public function __construct(
        public readonly string $frequency,
        public readonly string $time,
        public readonly int $weekday,
        private readonly DateTimeZone $timezone,
    ) {
        if (!isset(self::LABELS[$frequency])) {
            throw new InvalidArgumentException(t('Unbekannter Zeitplan.'));
        }
        if (!self::isValidTime($time)) {
            throw new InvalidArgumentException(t('Uhrzeit im Format HH:MM angeben.'));
        }
        if (!isset(self::WEEKDAYS[$weekday])) {
            throw new InvalidArgumentException(t('Ungültiger Wochentag.'));
        }
    }

    public static function isValidTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    /**
     * Der letzte geplante Zeitpunkt, der nicht nach $now liegt (UTC), oder null, wenn aus.
     */
    public function lastSlot(DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($this->frequency === self::OFF) {
            return null;
        }
        [$hour, $minute] = array_map('intval', explode(':', $this->time));
        $local = $now->setTimezone($this->timezone);
        $slot = $local->setTime($hour, $minute);
        if ($this->frequency === self::WEEKLY) {
            $diff = ((int) $slot->format('N') - $this->weekday + 7) % 7;
            $slot = $slot->modify("-{$diff} days")->setTime($hour, $minute);
        }
        if ($slot > $local) {
            $slot = $slot->modify($this->frequency === self::WEEKLY ? '-7 days' : '-1 day')->setTime($hour, $minute);
        }

        return $slot->setTimezone(new DateTimeZone('UTC'));
    }

    public function nextSlot(DateTimeImmutable $now): ?DateTimeImmutable
    {
        $last = $this->lastSlot($now);
        if ($last === null) {
            return null;
        }
        [$hour, $minute] = array_map('intval', explode(':', $this->time));

        return $last->setTimezone($this->timezone)
            ->modify($this->frequency === self::WEEKLY ? '+7 days' : '+1 day')
            ->setTime($hour, $minute)
            ->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Fällig, wenn seit dem letzten geplanten Zeitpunkt noch keine geplante Sicherung lief.
     */
    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool
    {
        $slot = $this->lastSlot($now);

        return $slot !== null && ($lastRun === null || $lastRun < $slot);
    }

    /**
     * Zeitzone des Servers (/etc/timezone bzw. /etc/localtime), sonst die von PHP.
     */
    public static function serverTimezone(): DateTimeZone
    {
        $candidates = [];
        if (is_readable('/etc/timezone')) {
            $candidates[] = trim((string) file_get_contents('/etc/timezone'));
        }
        $link = @readlink('/etc/localtime');
        if (is_string($link) && preg_match('#zoneinfo/(.+)$#', $link, $m) === 1) {
            $candidates[] = $m[1];
        }
        $candidates[] = date_default_timezone_get();

        foreach ($candidates as $name) {
            if ($name === '') {
                continue;
            }
            try {
                return new DateTimeZone($name);
            } catch (\Exception) {
                continue;
            }
        }

        return new DateTimeZone('UTC');
    }
}
