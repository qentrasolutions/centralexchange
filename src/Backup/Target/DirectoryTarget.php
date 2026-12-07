<?php

declare(strict_types=1);

namespace Tx9\Backup\Target;

use Tx9\Backup\ArchiveName;
use RuntimeException;

/**
 * Verzeichnis auf dem Server, typischerweise ein eingehängtes Netzlaufwerk
 * (NFS, SMB per /etc/fstab) oder eine zweite Festplatte. Der Backup-Dienst
 * schreibt als root; erlaubt sind deshalb nur Pfade unter ALLOWED_ROOTS.
 */
final class DirectoryTarget implements BackupTarget
{
    public const ALLOWED_ROOTS = ['/mnt/', '/media/', '/srv/', '/backup/', '/var/backups/'];

    private readonly string $directory;

    /**
     * @param list<string> $allowedRoots
     */
    public function __construct(string $directory, array $allowedRoots = self::ALLOWED_ROOTS)
    {
        self::assertAllowed($directory, $allowedRoots);
        $this->directory = rtrim($directory, '/');
    }

    /**
     * @param list<string> $allowedRoots
     */
    public static function assertAllowed(string $directory, array $allowedRoots = self::ALLOWED_ROOTS): void
    {
        if (preg_match('#^/[A-Za-z0-9._/ -]*$#', $directory) !== 1 || str_contains($directory, '..')) {
            throw new RuntimeException(t('Absoluten Pfad angeben, nur Buchstaben, Ziffern, Leerzeichen und . _ - /.'));
        }
        $normalized = rtrim($directory, '/') . '/';
        foreach ($allowedRoots as $root) {
            if (str_starts_with($normalized, $root) && $normalized !== $root) {
                return;
            }
        }
        throw new RuntimeException(
            t('Erlaubt sind Verzeichnisse unter {dirs}.', ['dirs' => implode(', ', $allowedRoots)]),
        );
    }

    public function test(): void
    {
        if (!is_dir($this->directory)) {
            throw new RuntimeException(
                t('Verzeichnis {dir} existiert nicht (Netzlaufwerk eingehängt?).', ['dir' => $this->directory]),
            );
        }
        if (function_exists('posix_geteuid') && posix_geteuid() === 0 && !is_writable($this->directory)) {
            throw new RuntimeException(t('Verzeichnis {dir} ist nicht beschreibbar.', ['dir' => $this->directory]));
        }
    }

    public function upload(string $localFile, string $name): void
    {
        $this->test();
        $target = $this->directory . '/' . $name;
        $partial = $target . '.part';
        if (!@copy($localFile, $partial) || !@rename($partial, $target)) {
            @unlink($partial);
            throw new RuntimeException(
                t('Kopieren nach {dir} fehlgeschlagen (Platz oder Rechte prüfen).', ['dir' => $this->directory]),
            );
        }
    }

    public function list(): array
    {
        $this->test();
        $names = [];
        foreach (ArchiveName::PREFIXES as $prefix) {
            array_push($names, ...array_map('basename', glob($this->directory . '/' . $prefix . '-backup-*') ?: []));
        }

        return array_values(array_filter($names, ArchiveName::isBackup(...)));
    }

    public function delete(string $name): void
    {
        if (!ArchiveName::isBackup($name)) {
            throw new RuntimeException(t('Nur Sicherungen von TX9 werden gelöscht.'));
        }
        $path = $this->directory . '/' . $name;
        if (is_file($path) && !@unlink($path)) {
            throw new RuntimeException("{$name} konnte nicht gelöscht werden.");
        }
    }
}
