<?php

declare(strict_types=1);

namespace Cenx\Backup\Target;

use Cenx\Backup\ArchiveName;
use Cenx\Backup\Process;
use RuntimeException;

/**
 * SFTP-Server im internen Netz oder extern (NAS, Linux-Server, Hetzner Storage Box).
 * Verwendet die SFTP-Unterstützung von libcurl (Ubuntu: über libssh).
 */
final class SftpTarget implements BackupTarget
{
    private readonly string $baseUrl;
    private readonly string $path;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
        string $path,
        private readonly string $knownHosts = '',
        private readonly string $tempDir = '',
    ) {
        if (preg_match('/^[a-zA-Z0-9.-]+$|^\[[0-9a-fA-F:]+\]$/', $host) !== 1) {
            throw new RuntimeException(t('Ungültiger Hostname.'));
        }
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException(t('Ungültiger Port.'));
        }
        if ($username === '') {
            throw new RuntimeException(t('Benutzername fehlt.'));
        }
        self::assertPath($path);
        $this->path = '/' . trim($path, '/') . (trim($path, '/') === '' ? '' : '/');
        $this->baseUrl = 'sftp://' . $host . ':' . $port
            . implode('/', array_map('rawurlencode', explode('/', $this->path)));
    }

    public static function assertPath(string $path): void
    {
        if (preg_match('#^[A-Za-z0-9._/ ~-]*$#', $path) !== 1 || str_contains($path, '..')) {
            throw new RuntimeException(t('Pfad darf nur Buchstaben, Ziffern, Leerzeichen und . _ - / ~ enthalten.'));
        }
    }

    /**
     * Holt die Host-Schlüssel des Servers (ssh-keyscan). Mit Fingerabdruck bleibt nur der
     * passende Schlüssel, sonst gilt der beim Einrichten gesehene Schlüssel (wie beim ersten
     * ssh-Login). Ändert sich der Schlüssel später, schlägt jede Verbindung fehl.
     *
     * @return string Zeilen im known_hosts-Format
     */
    public static function scanHostKeys(string $host, int $port, string $fingerprint, string $tempDir): string
    {
        if (!Process::exists('ssh-keyscan')) {
            throw new RuntimeException('ssh-keyscan fehlt (Paket openssh-client).');
        }
        $scan = Process::run(['ssh-keyscan', '-T', '10', '-p', (string) $port, $host]);
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $scan['stdout'])),
            static fn (string $line): bool => $line !== '' && $line[0] !== '#',
        ));
        if ($lines === []) {
            throw new RuntimeException(
                t('Server {host}:{port} nicht erreichbar oder kein SSH-Dienst.', ['host' => $host, 'port' => $port]),
            );
        }
        $fingerprint = trim($fingerprint);
        if ($fingerprint === '') {
            return implode("\n", $lines);
        }
        if (!str_starts_with($fingerprint, 'SHA256:')) {
            $fingerprint = 'SHA256:' . $fingerprint;
        }
        $file = tempnam($tempDir, 'hostkey');
        if ($file === false) {
            throw new RuntimeException('Temporäre Datei für Host-Schlüssel nicht möglich.');
        }
        try {
            foreach ($lines as $line) {
                file_put_contents($file, $line . "\n");
                $print = Process::run(['ssh-keygen', '-l', '-E', 'sha256', '-f', $file])['stdout'];
                if (str_contains($print, ' ' . rtrim($fingerprint, '=') . ' ')) {
                    return $line;
                }
            }
        } finally {
            @unlink($file);
        }
        throw new RuntimeException(t('Kein Host-Schlüssel des Servers passt zum angegebenen Fingerabdruck.'));
    }

    public static function isSupported(): bool
    {
        $info = curl_version();

        return is_array($info) && in_array('sftp', $info['protocols'] ?? [], true);
    }

    public function test(): void
    {
        $this->list();
    }

    public function upload(string $localFile, string $name): void
    {
        $file = fopen($localFile, 'rb');
        if ($file === false) {
            throw new RuntimeException("Datei {$localFile} kann nicht gelesen werden.");
        }
        try {
            $this->exec($this->baseUrl . rawurlencode($name), [
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $file,
                CURLOPT_INFILESIZE => (int) filesize($localFile),
                CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR,
            ], 'Hochladen');
        } finally {
            fclose($file);
        }
    }

    public function list(): array
    {
        $output = $this->exec($this->baseUrl, [CURLOPT_DIRLISTONLY => true], 'Auflisten');
        $names = array_map('trim', explode("\n", $output));

        return array_values(array_filter($names, ArchiveName::isBackup(...)));
    }

    public function delete(string $name): void
    {
        if (!ArchiveName::isBackup($name)) {
            throw new RuntimeException(t('Nur Sicherungen von CENX werden gelöscht.'));
        }
        $this->exec($this->baseUrl, [
            CURLOPT_NOBODY => true,
            CURLOPT_QUOTE => ['rm "' . $this->path . $name . '"'],
        ], 'Löschen');
    }

    /**
     * @param array<int, mixed> $options
     */
    private function exec(string $url, array $options, string $action): string
    {
        if (!self::isSupported()) {
            throw new RuntimeException('libcurl auf diesem Server unterstützt kein SFTP.');
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_SFTP,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_LOW_SPEED_LIMIT => 1024,
            CURLOPT_LOW_SPEED_TIME => 60,
            CURLOPT_USERPWD => $this->username . ':' . $this->password,
            CURLOPT_SSH_AUTH_TYPES => CURLSSH_AUTH_PASSWORD | CURLSSH_AUTH_KEYBOARD,
        ] + $options);
        // Host-Schlüssel immer prüfen: gespeicherte Zeilen im known_hosts-Format (siehe scanHostKeys()).
        if (trim($this->knownHosts) === '') {
            throw new RuntimeException(t('Host-Schlüssel des Servers unbekannt. Ziel bitte erneut speichern.'));
        }
        $knownHostsFile = tempnam($this->tempDir !== '' ? $this->tempDir : sys_get_temp_dir(), 'knownhosts');
        if ($knownHostsFile === false) {
            throw new RuntimeException('Temporäre Datei für Host-Schlüssel nicht möglich.');
        }
        file_put_contents($knownHostsFile, trim($this->knownHosts) . "\n");
        curl_setopt($curl, CURLOPT_SSH_KNOWNHOSTS, $knownHostsFile);
        $result = curl_exec($curl);
        @unlink($knownHostsFile);
        if ($result === false) {
            $hint = match (curl_errno($curl)) {
                // libcurl-Fehlercodes; nicht alle sind in PHP als Konstanten definiert
                67 => t(' (Benutzername oder Passwort falsch)'),
                78 => t(' (Verzeichnis nicht gefunden)'),
                60 => t(' (Host-Schlüssel des Servers hat sich geändert oder passt nicht zum Fingerabdruck)'),
                default => '',
            };
            throw new RuntimeException(trim("{$action} fehlgeschlagen: " . curl_error($curl)) . $hint);
        }

        return (string) $result;
    }
}
