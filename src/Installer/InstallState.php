<?php

declare(strict_types=1);

namespace CentralExchange\Installer;

/**
 * Zustand der Ersteinrichtung.
 *
 * install.sh legt var/install-token an. Solange dieses Token existiert und
 * var/installed.lock fehlt, ist nur der Web-Installer erreichbar. Wer den
 * Installer öffnen will, braucht das Token aus der Ausgabe von install.sh,
 * damit niemand Fremdes eine frisch aufgesetzte Anlage übernimmt.
 */
final class InstallState
{
    private const TOKEN_FILE = 'install-token';
    private const LOCK_FILE = 'installed.lock';

    public function __construct(private readonly string $varDir)
    {
    }

    public function isPending(): bool
    {
        return is_file($this->path(self::TOKEN_FILE)) && !is_file($this->path(self::LOCK_FILE));
    }

    public function verifyToken(string $candidate): bool
    {
        if (!$this->isPending() || $candidate === '') {
            return false;
        }
        $token = trim((string) file_get_contents($this->path(self::TOKEN_FILE)));

        return $token !== '' && hash_equals($token, trim($candidate));
    }

    public function complete(): void
    {
        file_put_contents($this->path(self::LOCK_FILE), gmdate('c') . "\n");
        @unlink($this->path(self::TOKEN_FILE));
    }

    /** Nur für install.sh und Tests. */
    public function createToken(): string
    {
        if (!is_dir($this->varDir)) {
            mkdir($this->varDir, 0770, true);
        }
        $token = bin2hex(random_bytes(16));
        file_put_contents($this->path(self::TOKEN_FILE), $token . "\n");
        @unlink($this->path(self::LOCK_FILE));

        return $token;
    }

    private function path(string $file): string
    {
        return rtrim($this->varDir, '/') . '/' . $file;
    }
}
