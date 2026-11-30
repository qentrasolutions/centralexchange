<?php

declare(strict_types=1);

namespace CentralExchange\Asterisk;

use CentralExchange\Event\EventLog;
use CentralExchange\Event\Severity;
use CentralExchange\Pbx\PbxEngine;
use CentralExchange\Settings\SettingsRepository;
use PDO;
use RuntimeException;

/**
 * Liest Nebenstellen, Trunks und Durchwahlen, erzeugt die Asterisk-Dateien,
 * schreibt sie atomar und lässt Asterisk neu laden.
 */
final class AsteriskConfigurator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ConfigGenerator $generator,
        private readonly PbxEngine $engine,
        private readonly SettingsRepository $settings,
        private readonly EventLog $events,
        private readonly string $directory,
    ) {
    }

    /**
     * @return array<string, string> Dateiname => Inhalt
     */
    public function render(): array
    {
        $extensions = $this->pdo->query('SELECT * FROM extensions WHERE enabled = 1 ORDER BY number')->fetchAll();
        $trunks = $this->pdo->query('SELECT * FROM trunks WHERE enabled = 1 ORDER BY priority, id')->fetchAll();
        $dids = $this->pdo->query('SELECT * FROM dids ORDER BY number')->fetchAll();

        return $this->generator->generate($extensions, $trunks, $dids, $this->settings->all());
    }

    /**
     * @return bool true, wenn sich etwas geändert hat und Asterisk neu geladen wurde
     */
    public function apply(bool $force = false): bool
    {
        $files = $this->render();
        $hash = hash('sha256', serialize($files));
        if (!$force && $hash === $this->settings->get('asterisk_config_hash')) {
            return false;
        }

        if (!is_dir($this->directory) || !is_writable($this->directory)) {
            throw new RuntimeException(
                "Konfigurationsverzeichnis {$this->directory} fehlt oder ist nicht beschreibbar.",
            );
        }

        foreach ($files as $name => $content) {
            $this->writeAtomic($this->directory . '/' . $name, $content);
        }

        try {
            $this->engine->reload();
        } catch (RuntimeException $e) {
            $message = 'Neu laden fehlgeschlagen: ' . $e->getMessage();
            $this->events->record(Severity::Error, 'Asterisk', 'CX-4002', $message);
            throw $e;
        }

        $this->settings->set('asterisk_config_hash', $hash);
        $this->settings->set('asterisk_applied_at', gmdate('Y-m-d H:i:s'));
        $this->events->record(Severity::Info, 'Asterisk', 'CX-4001', 'Konfiguration übernommen und neu geladen.');

        return true;
    }

    private function writeAtomic(string $path, string $content): void
    {
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content) === false) {
            throw new RuntimeException("Konnte {$path} nicht schreiben.");
        }
        // Asterisk läuft als eigener Benutzer und liest über die Gruppe.
        chmod($tmp, 0640);
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Konnte {$path} nicht ersetzen.");
        }
    }
}
