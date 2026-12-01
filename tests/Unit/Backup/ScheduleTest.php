<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Backup;

use Cenx\Backup\Schedule;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ScheduleTest extends TestCase
{
    private DateTimeZone $vienna;

    protected function setUp(): void
    {
        $this->vienna = new DateTimeZone('Europe/Vienna');
    }

    private function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function testDailyUsesServerTimezone(): void
    {
        $schedule = new Schedule(Schedule::DAILY, '02:30', 7, $this->vienna);

        // 02:30 in Wien = 01:30 UTC im Winter
        self::assertEquals($this->utc('2026-12-01 01:30'), $schedule->lastSlot($this->utc('2026-12-01 08:00')));
        self::assertEquals($this->utc('2026-11-30 01:30'), $schedule->lastSlot($this->utc('2026-12-01 01:00')));
        self::assertEquals($this->utc('2026-12-02 01:30'), $schedule->nextSlot($this->utc('2026-12-01 08:00')));
    }

    public function testDueOncePerSlotAndCatchesUpAfterDowntime(): void
    {
        $schedule = new Schedule(Schedule::DAILY, '02:30', 7, $this->vienna);

        self::assertFalse($schedule->isDue($this->utc('2026-12-01 01:29'), $this->utc('2026-11-30 01:30')));
        self::assertTrue($schedule->isDue($this->utc('2026-12-01 01:30'), $this->utc('2026-11-30 01:30')));
        self::assertFalse($schedule->isDue($this->utc('2026-12-01 01:31'), $this->utc('2026-12-01 01:30')));
        // Server war drei Tage aus: genau eine Sicherung nachholen
        self::assertTrue($schedule->isDue($this->utc('2026-12-04 09:00'), $this->utc('2026-12-01 01:30')));
        self::assertTrue($schedule->isDue($this->utc('2026-12-04 09:00'), null));
    }

    public function testWeekly(): void
    {
        // Dienstag, 1. Dezember 2026; Sicherung sonntags 03:00
        $schedule = new Schedule(Schedule::WEEKLY, '03:00', 7, $this->vienna);

        self::assertEquals($this->utc('2026-11-29 02:00'), $schedule->lastSlot($this->utc('2026-12-01 10:00')));
        self::assertEquals($this->utc('2026-12-06 02:00'), $schedule->nextSlot($this->utc('2026-12-01 10:00')));
        // Am Sonntag selbst vor 03:00 zählt die Vorwoche
        self::assertEquals($this->utc('2026-11-29 02:00'), $schedule->lastSlot($this->utc('2026-12-06 01:00')));
        self::assertEquals($this->utc('2026-12-06 02:00'), $schedule->lastSlot($this->utc('2026-12-06 02:00')));
    }

    public function testOffIsNeverDue(): void
    {
        $schedule = new Schedule(Schedule::OFF, '02:30', 7, $this->vienna);

        self::assertNull($schedule->lastSlot($this->utc('2026-12-01 08:00')));
        self::assertFalse($schedule->isDue($this->utc('2026-12-01 08:00'), null));
    }

    public function testRejectsInvalidInput(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Schedule(Schedule::DAILY, '24:00', 7, $this->vienna);
    }
}
