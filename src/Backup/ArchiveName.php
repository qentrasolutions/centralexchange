<?php

declare(strict_types=1);

namespace Cenx\Backup;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Dateinamen der Sicherungen. Nur Namen nach diesem Muster werden zum
 * Herunterladen ausgeliefert und von der Aufbewahrung gelöscht; alles andere
 * in einem Zielverzeichnis bleibt unangetastet.
 */
final class ArchiveName
{
    public const BACKUP_PATTERN = '/^cenx-backup-(\d{8})-(\d{6})(?:-\d+)?\.tar\.gz(?:\.enc)?$/';
    public const UPLOAD_PATTERN = '/^cenx-upload-(\d{8})-(\d{6})(?:-\d+)?\.tar\.gz(?:\.enc)?$/';

    public static function forBackup(DateTimeImmutable $now, bool $encrypted, int $suffix = 0): string
    {
        return self::build('cenx-backup', $now, $encrypted, $suffix);
    }

    public static function forUpload(DateTimeImmutable $now, bool $encrypted, int $suffix = 0): string
    {
        return self::build('cenx-upload', $now, $encrypted, $suffix);
    }

    public static function isBackup(string $name): bool
    {
        return preg_match(self::BACKUP_PATTERN, $name) === 1;
    }

    /** Sicherung oder hochgeladenes Archiv: beides darf heruntergeladen und eingespielt werden. */
    public static function isValid(string $name): bool
    {
        return self::isBackup($name) || preg_match(self::UPLOAD_PATTERN, $name) === 1;
    }

    public static function isEncrypted(string $name): bool
    {
        return str_ends_with($name, ArchiveCipher::EXTENSION);
    }

    /**
     * Welche Sicherungen über die Aufbewahrung hinausgehen: alle außer den
     * $keep neuesten. Fremde Dateien werden nie gewählt.
     *
     * @param list<string> $names
     * @return list<string>
     */
    public static function expired(array $names, int $keep): array
    {
        $backups = array_values(array_filter($names, self::isBackup(...)));
        // Name enthält Datum und Uhrzeit in fester Breite: absteigend sortiert = neueste zuerst.
        rsort($backups, SORT_STRING);

        return array_slice($backups, max(0, $keep));
    }

    private static function build(string $prefix, DateTimeImmutable $now, bool $encrypted, int $suffix): string
    {
        return $prefix . '-' . $now->setTimezone(new DateTimeZone('UTC'))->format('Ymd-His')
            . ($suffix > 0 ? '-' . $suffix : '')
            . '.tar.gz' . ($encrypted ? ArchiveCipher::EXTENSION : '');
    }
}
