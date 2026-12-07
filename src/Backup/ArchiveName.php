<?php

declare(strict_types=1);

namespace Tx9\Backup;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Dateinamen der Sicherungen. Nur Namen nach diesem Muster werden zum
 * Herunterladen ausgeliefert und von der Aufbewahrung gelöscht; alles andere
 * in einem Zielverzeichnis bleibt unangetastet.
 */
final class ArchiveName
{
    /** Neue Sicherungen heißen tx9-…, ältere aus der Zeit vor der Umbenennung cenx-…; beide gelten. */
    public const BACKUP_PATTERN = '/^(?:tx9|cenx)-backup-(\d{8})-(\d{6})(?:-\d+)?\.tar\.gz(?:\.enc)?$/';
    public const UPLOAD_PATTERN = '/^(?:tx9|cenx)-upload-(\d{8})-(\d{6})(?:-\d+)?\.tar\.gz(?:\.enc)?$/';
    /** Namensanfänge, unter denen Sicherungen in Zielen gesucht werden */
    public const PREFIXES = ['tx9', 'cenx'];

    public static function forBackup(DateTimeImmutable $now, bool $encrypted, int $suffix = 0): string
    {
        return self::build('tx9-backup', $now, $encrypted, $suffix);
    }

    public static function forUpload(DateTimeImmutable $now, bool $encrypted, int $suffix = 0): string
    {
        return self::build('tx9-upload', $now, $encrypted, $suffix);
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
        // Ohne Namensanfang (tx9-/cenx-) enthält der Rest Datum und Uhrzeit in fester
        // Breite: absteigend sortiert = neueste zuerst.
        usort($backups, static fn (string $a, string $b): int => strcmp(self::sortKey($b), self::sortKey($a)));

        return array_slice($backups, max(0, $keep));
    }

    private static function sortKey(string $name): string
    {
        return (string) preg_replace('/^(?:tx9|cenx)-backup-/', '', $name);
    }

    private static function build(string $prefix, DateTimeImmutable $now, bool $encrypted, int $suffix): string
    {
        return $prefix . '-' . $now->setTimezone(new DateTimeZone('UTC'))->format('Ymd-His')
            . ($suffix > 0 ? '-' . $suffix : '')
            . '.tar.gz' . ($encrypted ? ArchiveCipher::EXTENSION : '');
    }
}
