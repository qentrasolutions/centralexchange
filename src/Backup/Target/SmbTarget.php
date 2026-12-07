<?php

declare(strict_types=1);

namespace Tx9\Backup\Target;

use Tx9\Backup\ArchiveName;
use Tx9\Backup\Process;
use RuntimeException;

/**
 * Windows-Freigabe oder NAS über SMB 2/3 mit smbclient (Paket smbclient).
 * Das Verzeichnis in der Freigabe muss bereits existieren.
 */
final class SmbTarget implements BackupTarget
{
    private readonly string $directory;

    public function __construct(
        private readonly string $server,
        private readonly string $share,
        string $directory,
        private readonly string $username,
        private readonly string $password,
        private readonly string $domain,
        private readonly string $tempDir,
    ) {
        if (preg_match('/^[a-zA-Z0-9.-]+$/', $server) !== 1) {
            throw new RuntimeException(t('Ungültiger Servername.'));
        }
        if (preg_match('/^[A-Za-z0-9._ $-]+$/', $share) !== 1) {
            throw new RuntimeException(t('Ungültiger Freigabename.'));
        }
        if (preg_match('#^[A-Za-z0-9._ /\\\\-]*$#', $directory) !== 1 || str_contains($directory, '..')) {
            throw new RuntimeException(
                t('Verzeichnis darf nur Buchstaben, Ziffern, Leerzeichen und . _ - / enthalten.'),
            );
        }
        foreach ([$username, $password, $domain] as $value) {
            if (str_contains($value, "\n") || str_contains($value, "\r")) {
                throw new RuntimeException(t('Zugangsdaten dürfen keine Zeilenumbrüche enthalten.'));
            }
        }
        $this->directory = trim(str_replace('\\', '/', $directory), '/');
    }

    public function test(): void
    {
        $this->run('ls');
    }

    public function upload(string $localFile, string $name): void
    {
        if (str_contains($localFile, '"') || !ArchiveName::isValid($name)) {
            throw new RuntimeException(t('Ungültiger Dateiname.'));
        }
        $this->run(sprintf('put "%s" "%s"', $localFile, $name));
    }

    public function list(): array
    {
        $names = [];
        // Auch Sicherungen aus der Zeit vor der Umbenennung (cenx-backup-…)
        foreach (ArchiveName::PREFIXES as $prefix) {
            $output = $this->run('ls ' . $prefix . '-backup-*');
            foreach (explode("\n", $output) as $line) {
                if (
                    preg_match('/^\s+(' . $prefix . '-backup-\S+)\s+[A-Z]*\s+\d+/', $line, $m) === 1
                    && ArchiveName::isBackup($m[1])
                ) {
                    $names[] = $m[1];
                }
            }
        }

        return $names;
    }

    public function delete(string $name): void
    {
        if (!ArchiveName::isBackup($name)) {
            throw new RuntimeException(t('Nur Sicherungen von TX9 werden gelöscht.'));
        }
        $this->run(sprintf('del "%s"', $name));
    }

    private function run(string $command): string
    {
        if (!Process::exists('smbclient')) {
            throw new RuntimeException(t('smbclient ist nicht installiert (sudo apt install smbclient).'));
        }
        $auth = tempnam($this->tempDir, 'smbauth');
        if ($auth === false) {
            throw new RuntimeException('Temporäre Datei für Zugangsdaten nicht möglich.');
        }
        chmod($auth, 0600);
        file_put_contents($auth, "username = {$this->username}\npassword = {$this->password}\n"
            . ($this->domain !== '' ? "domain = {$this->domain}\n" : ''));
        try {
            $script = ($this->directory !== '' ? sprintf('cd "%s"; ', $this->directory) : '') . $command;
            $result = Process::run([
                'smbclient',
                '//' . $this->server . '/' . $this->share,
                '--authentication-file=' . $auth,
                '--max-protocol=SMB3',
                '--command=' . $script,
            ]);
        } finally {
            @unlink($auth);
        }

        $output = $result['stdout'] . $result['stderr'];
        if (preg_match('/NT_STATUS_NO_SUCH_FILE/', $output) === 1 && str_starts_with($command, 'ls ')) {
            return '';
        }
        $hasStatus = preg_match('/NT_STATUS_[A-Z_]+/', $output, $m) === 1;
        if ($result['code'] !== 0 || $hasStatus) {
            $status = $m[0] ?? ('Exit-Code ' . $result['code']);
            $hint = match ($status) {
                'NT_STATUS_LOGON_FAILURE' => t(': Benutzername oder Passwort falsch'),
                'NT_STATUS_BAD_NETWORK_NAME' => t(': Freigabe nicht gefunden'),
                'NT_STATUS_OBJECT_NAME_NOT_FOUND', 'NT_STATUS_OBJECT_PATH_NOT_FOUND'
                    => t(': Verzeichnis nicht gefunden'),
                'NT_STATUS_ACCESS_DENIED' => t(': keine Berechtigung'),
                'NT_STATUS_HOST_UNREACHABLE', 'NT_STATUS_IO_TIMEOUT', 'NT_STATUS_CONNECTION_REFUSED'
                    => t(': Server nicht erreichbar'),
                default => '',
            };
            throw new RuntimeException("SMB fehlgeschlagen ({$status}){$hint}.");
        }

        return $result['stdout'];
    }
}
