<?php

declare(strict_types=1);

namespace Tx9\Backup;

use Tx9\Asterisk\AsteriskFactory;

/**
 * Verzeichnisse für die Sicherung, aus config/config.php ('backup' => [...]);
 * die Vorgaben passen zu einer Installation mit install.sh auf Ubuntu.
 */
final class BackupPaths
{
    /**
     * @param list<string> $extraDirs
     */
    public function __construct(
        public readonly string $archiveDir,
        public readonly string $asteriskEtc = '/etc/asterisk',
        public readonly string $spool = '/var/spool/asterisk',
        public readonly string $sessionDir = '/var/lib/php/sessions',
        public readonly string $webGroup = 'www-data',
        public readonly string $asteriskUser = 'asterisk',
        public readonly string $varDir = '',
        /** Weitere Verzeichnisse, die nur zur Ansicht gesichert werden (Zertifikate, Systemhelfer). */
        public readonly array $extraDirs = ['/etc/tx9'],
        /** Archiv der empfangenen und gesendeten Faxe (PDF); leer = keine Faxe sichern. */
        public readonly string $faxArchive = '',
    ) {
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config, string $root): self
    {
        $varDir = (string) ($config['var_dir'] ?? $root . '/var');
        $backup = is_array($config['backup'] ?? null) ? $config['backup'] : [];

        return new self(
            (string) ($backup['dir'] ?? rtrim($varDir, '/') . '/backups'),
            (string) ($backup['asterisk_etc'] ?? '/etc/asterisk'),
            (string) ($backup['spool'] ?? '/var/spool/asterisk'),
            (string) ($backup['session_dir'] ?? '/var/lib/php/sessions'),
            (string) ($backup['web_group'] ?? 'www-data'),
            (string) ($backup['asterisk_user'] ?? 'asterisk'),
            $varDir,
            array_values(array_map('strval', (array) ($backup['extra_dirs'] ?? ['/etc/tx9']))),
            AsteriskFactory::faxArchive($config),
        );
    }

    public function tempDir(): string
    {
        return rtrim($this->archiveDir, '/') . '/tmp';
    }

    public function archive(string $name): string
    {
        return rtrim($this->archiveDir, '/') . '/' . $name;
    }
}
