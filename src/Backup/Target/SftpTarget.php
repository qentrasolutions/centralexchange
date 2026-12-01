<?php

declare(strict_types=1);

namespace Cenx\Backup\Target;

use Cenx\Backup\ArchiveName;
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
        private readonly string $hostKeySha256 = '',
    ) {
        if (preg_match('/^[a-zA-Z0-9.-]+$|^\[[0-9a-fA-F:]+\]$/', $host) !== 1) {
            throw new RuntimeException('Ungültiger Hostname.');
        }
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('Ungültiger Port.');
        }
        if ($username === '') {
            throw new RuntimeException('Benutzername fehlt.');
        }
        self::assertPath($path);
        $this->path = '/' . trim($path, '/') . (trim($path, '/') === '' ? '' : '/');
        $this->baseUrl = 'sftp://' . $host . ':' . $port
            . implode('/', array_map('rawurlencode', explode('/', $this->path)));
    }

    public static function assertPath(string $path): void
    {
        if (preg_match('#^[A-Za-z0-9._/ ~-]*$#', $path) !== 1 || str_contains($path, '..')) {
            throw new RuntimeException('Pfad darf nur Buchstaben, Ziffern, Leerzeichen und . _ - / ~ enthalten.');
        }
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
            throw new RuntimeException('Nur Sicherungen von CENX werden gelöscht.');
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
        if ($this->hostKeySha256 !== '') {
            if (!defined('CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256')) {
                throw new RuntimeException('Prüfung des Host-Schlüssels ist mit dieser PHP-Version nicht möglich.');
            }
            $fingerprint = preg_replace('/^SHA256:/', '', trim($this->hostKeySha256));
            curl_setopt($curl, constant('CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256'), rtrim((string) $fingerprint, '='));
        }
        $result = curl_exec($curl);
        if ($result === false) {
            $hint = match (curl_errno($curl)) {
                CURLE_LOGIN_DENIED => ' (Benutzername oder Passwort falsch)',
                CURLE_REMOTE_FILE_NOT_FOUND => ' (Verzeichnis nicht gefunden)',
                CURLE_PEER_FAILED_VERIFICATION => ' (Host-Schlüssel stimmt nicht mit dem Fingerabdruck überein)',
                default => '',
            };
            throw new RuntimeException("{$action} fehlgeschlagen: " . curl_error($curl) . $hint);
        }

        return (string) $result;
    }
}
