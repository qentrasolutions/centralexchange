<?php

declare(strict_types=1);

namespace Cenx\Import\ThreeCx;

use RuntimeException;

/**
 * Eine hochgeladene, noch nicht übernommene 3CX-Sicherung. Es gibt immer
 * höchstens eine; sie liegt als Schnappschuss (JSON) mit den benötigten
 * Ansagen in <var>/import-3cx. Das ZIP selbst wird nach dem Lesen gelöscht.
 *
 * Der Schnappschuss enthält Zugangsdaten der Trunks und Mailbox-PINs, daher
 * nur für den Webserver lesbar und nach Übernahme oder Verwerfen gelöscht.
 * Liegengebliebene Importe werden nach einem Tag entfernt.
 */
final class PendingImport
{
    public const MAX_AGE_SECONDS = 86400;

    public function __construct(private readonly string $dir)
    {
    }

    public function audioDir(): string
    {
        return $this->dir . '/audio';
    }

    /**
     * Liest das ZIP und ersetzt einen früheren, nicht übernommenen Import.
     *
     * @return array<string, mixed> Schnappschuss
     */
    public function store(string $zipFile, string $originalName, string $username): array
    {
        $this->clear();
        $this->ensureDir($this->dir);
        $this->ensureDir($this->audioDir());
        try {
            $snapshot = (new BackupReader($this->audioDir()))->read($zipFile);
        } catch (\Throwable $e) {
            $this->clear();
            throw $e;
        }
        $snapshot['meta'] = [
            'file' => mb_substr(basename($originalName), 0, 128),
            'uploaded_by' => $username,
            'uploaded_at' => gmdate('Y-m-d H:i:s'),
        ];
        $this->write('snapshot.json', $snapshot);

        return $snapshot;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function snapshot(): ?array
    {
        $this->expire();

        return $this->read('snapshot.json');
    }

    /**
     * Ergebnis der letzten Übernahme (ohne Zugangsdaten), bis zum nächsten Upload sichtbar.
     *
     * @param array<string, mixed> $result
     */
    public function finish(array $result): void
    {
        $this->clear();
        $this->ensureDir($this->dir);
        $this->write('result.json', $result);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function result(): ?array
    {
        return $this->read('result.json');
    }

    public function clear(): void
    {
        foreach (glob($this->audioDir() . '/*.wav') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->audioDir());
        foreach (['snapshot.json', 'result.json'] as $name) {
            @unlink($this->dir . '/' . $name);
        }
    }

    private function expire(): void
    {
        $file = $this->dir . '/snapshot.json';
        if (is_file($file) && (int) filemtime($file) < time() - self::MAX_AGE_SECONDS) {
            $this->clear();
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function write(string $name, array $data): void
    {
        $path = $this->dir . '/' . $name;
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (file_put_contents($path, $json, LOCK_EX) === false) {
            throw new RuntimeException(t('Import konnte nicht zwischengespeichert werden '
                . '({dir}).', ['dir' => $this->dir]));
        }
        @chmod($path, 0600);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(string $name): ?array
    {
        $path = $this->dir . '/' . $name;
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException(t('Import konnte nicht zwischengespeichert werden ({dir}).', ['dir' => $dir]));
        }
    }
}
