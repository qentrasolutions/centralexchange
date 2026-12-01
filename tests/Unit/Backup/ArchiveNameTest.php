<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Backup;

use Cenx\Backup\ArchiveName;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ArchiveNameTest extends TestCase
{
    public function testNamesUseUtc(): void
    {
        $now = new DateTimeImmutable('2026-12-01 03:30:05', new DateTimeZone('Europe/Vienna'));

        self::assertSame('cenx-backup-20261201-023005.tar.gz', ArchiveName::forBackup($now, false));
        self::assertSame('cenx-backup-20261201-023005-2.tar.gz.enc', ArchiveName::forBackup($now, true, 2));
        self::assertSame('cenx-upload-20261201-023005.tar.gz', ArchiveName::forUpload($now, false));
    }

    public function testValidation(): void
    {
        self::assertTrue(ArchiveName::isBackup('cenx-backup-20261201-023005.tar.gz.enc'));
        self::assertTrue(ArchiveName::isValid('cenx-upload-20261201-023005.tar.gz'));
        self::assertFalse(ArchiveName::isBackup('cenx-upload-20261201-023005.tar.gz'));
        self::assertFalse(ArchiveName::isValid('../cenx-backup-20261201-023005.tar.gz'));
        self::assertFalse(ArchiveName::isValid('cenx-backup-20261201-023005.tar.gz/../../etc/passwd'));
        self::assertFalse(ArchiveName::isValid('fotos.zip'));
    }

    public function testExpiredKeepsNewestAndIgnoresForeignFiles(): void
    {
        $names = [
            'cenx-backup-20261128-023000.tar.gz.enc',
            'urlaub.jpg',
            'cenx-backup-20261201-023000.tar.gz.enc',
            'cenx-backup-20261130-023000.tar.gz',
            'cenx-backup-20261129-023000.tar.gz.enc',
            'cenx-upload-20261101-000000.tar.gz',
        ];

        self::assertSame(
            ['cenx-backup-20261129-023000.tar.gz.enc', 'cenx-backup-20261128-023000.tar.gz.enc'],
            ArchiveName::expired($names, 2),
        );
        self::assertSame([], ArchiveName::expired($names, 10));
    }
}
