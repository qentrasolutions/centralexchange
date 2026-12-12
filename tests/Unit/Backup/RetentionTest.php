<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit\Backup;

use Tx9\Backup\Retention;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class RetentionTest extends TestCase
{
    /**
     * Stündliche Sicherungen über drei Monate: je Tag 24, Zeitstempel in UTC.
     *
     * @return list<string>
     */
    private static function backups(): array
    {
        $names = [];
        $time = new \DateTimeImmutable('2026-09-01 00:00:00', new DateTimeZone('UTC'));
        while ($time < new \DateTimeImmutable('2026-12-01 00:00:00', new DateTimeZone('UTC'))) {
            $names[] = 'tx9-backup-' . $time->format('Ymd-His') . '.tar.gz.enc';
            $time = $time->modify('+6 hours');
        }

        return $names;
    }

    public function testOnlyLastKeepsTheNewest(): void
    {
        $names = ['tx9-backup-20261201-023000.tar.gz', 'tx9-backup-20261130-023000.tar.gz', 'tx9-backup-20261129-023000.tar.gz'];
        $retention = new Retention(2, timezone: new DateTimeZone('UTC'));

        self::assertSame(['tx9-backup-20261129-023000.tar.gz'], $retention->expired($names));
    }

    public function testGrandfatherFatherSon(): void
    {
        $retention = new Retention(3, 7, 4, 3, new DateTimeZone('UTC'));
        $kept = $retention->kept(self::backups());

        // neueste 3 (30.11. 18:00, 12:00, 06:00) + 7 Tage (je die letzte des Tages) + 4 Wochen + 3 Monate
        self::assertSame(['last', 'daily', 'weekly', 'monthly'], $kept['tx9-backup-20261130-180000.tar.gz.enc']);
        self::assertSame(['last'], $kept['tx9-backup-20261130-060000.tar.gz.enc']);
        self::assertSame(['daily'], $kept['tx9-backup-20261124-180000.tar.gz.enc']);
        self::assertArrayNotHasKey('tx9-backup-20261123-180000.tar.gz.enc', $kept);
        // Wochen laufen Montag bis Sonntag: 30.11. (Montag) ist eine eigene Woche, dann 29.11., 22.11., 15.11.
        self::assertSame(['daily', 'weekly'], $kept['tx9-backup-20261129-180000.tar.gz.enc']);
        self::assertSame(['weekly'], $kept['tx9-backup-20261122-180000.tar.gz.enc']);
        self::assertSame(['weekly'], $kept['tx9-backup-20261115-180000.tar.gz.enc']);
        // Monate: November (30.11.), Oktober, September
        self::assertSame(['monthly'], $kept['tx9-backup-20261031-180000.tar.gz.enc']);
        self::assertSame(['monthly'], $kept['tx9-backup-20260930-180000.tar.gz.enc']);
        self::assertCount(3 + 6 + 2 + 2, $kept);
        self::assertCount(count(self::backups()) - count($kept), $retention->expired(self::backups()));
    }

    public function testDaysCountInServerTimezone(): void
    {
        // 23:30 UTC ist in Wien schon der nächste Tag
        $names = ['tx9-backup-20261130-233000.tar.gz', 'tx9-backup-20261130-120000.tar.gz'];

        self::assertSame([], (new Retention(1, 2, timezone: new DateTimeZone('Europe/Vienna')))->expired($names));
        self::assertSame(
            ['tx9-backup-20261130-120000.tar.gz'],
            (new Retention(1, 2, timezone: new DateTimeZone('UTC')))->expired($names),
        );
    }

    public function testGapsDoNotEatOlderBackups(): void
    {
        // Server war zwei Wochen aus: 7 Tage zählen nur Tage mit Sicherung
        $names = [
            'tx9-backup-20261201-023000.tar.gz',
            'tx9-backup-20261115-023000.tar.gz',
            'tx9-backup-20261114-023000.tar.gz',
        ];

        self::assertSame([], (new Retention(1, 3, timezone: new DateTimeZone('UTC')))->expired($names));
    }

    public function testForeignFilesAndUploadsAreNeverExpired(): void
    {
        $names = ['fremd.txt', 'tx9-upload-20260101-000000.tar.gz', 'tx9-backup-20261201-023000.tar.gz',
            'tx9-backup-20261101-023000.tar.gz', 'cenx-backup-20250101-000000.tar.gz'];

        self::assertSame(
            ['tx9-backup-20261101-023000.tar.gz', 'cenx-backup-20250101-000000.tar.gz'],
            (new Retention(1, timezone: new DateTimeZone('UTC')))->expired($names),
        );
    }

    public function testLimitsAndDescription(): void
    {
        $retention = new Retention(0, 14, -3, 12);

        self::assertSame(1, $retention->last);
        self::assertSame(0, $retention->weekly);
        self::assertSame('neueste 1, 14 Tage, 12 Monate', $retention->describe());
        self::assertSame(27, $retention->maximum());
    }
}
