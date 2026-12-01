<?php

declare(strict_types=1);

namespace Cenx\Installer;

use Cenx\Pbx\PbxEngine;
use PDO;
use Throwable;

/**
 * Prüfungen vor der Einrichtung. Jede liefert ok/fehler und einen Klartext.
 */
final class SystemCheck
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly ?PDO $pdo,
        private readonly PbxEngine $engine,
    ) {
    }

    /**
     * @return list<array{label: string, ok: bool, detail: string, required: bool}>
     */
    public function run(): array
    {
        $checks = [];
        $checks[] = $this->check(
            t('PHP 8.2 oder neuer'),
            version_compare(PHP_VERSION, '8.2.0', '>='),
            t('Version {version}', ['version' => PHP_VERSION]),
        );
        foreach (['pdo_mysql', 'mbstring', 'sodium'] as $extension) {
            $checks[] = $this->check(
                t('PHP-Erweiterung {name}', ['name' => $extension]),
                extension_loaded($extension),
                '',
            );
        }
        $checks[] = $this->check(
            t('Anwendungsschlüssel (app_key)'),
            strlen((string) base64_decode((string) ($this->config['app_key'] ?? ''), true)) === 32,
            t('wird von install.sh erzeugt'),
        );

        $dbOk = false;
        $dbDetail = t('keine Verbindung');
        if ($this->pdo !== null) {
            try {
                $dbDetail = 'MariaDB/MySQL ' . $this->pdo->query('SELECT VERSION()')->fetchColumn();
                $dbOk = true;
            } catch (Throwable $e) {
                $dbDetail = $e->getMessage();
            }
        }
        $checks[] = $this->check(t('Datenbank erreichbar'), $dbOk, $dbDetail);

        $status = $this->engine->status();
        $checks[] = $this->check(
            t('Asterisk erreichbar (AMI)'),
            $status->connected,
            $status->connected ? $status->version : t('Asterisk läuft nicht oder AMI-Zugang falsch'),
        );

        $dir = (string) ($this->config['asterisk']['config_dir'] ?? '');
        $checks[] = $this->check(
            t('Asterisk-Konfigurationsverzeichnis beschreibbar'),
            $dir !== '' && is_dir($dir) && is_writable($dir),
            $dir,
        );

        return $checks;
    }

    /**
     * @param list<array{label: string, ok: bool, detail: string, required: bool}> $checks
     */
    public static function allRequiredOk(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check['required'] && !$check['ok']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{label: string, ok: bool, detail: string, required: bool}
     */
    private function check(string $label, bool $ok, string $detail, bool $required = true): array
    {
        return ['label' => $label, 'ok' => $ok, 'detail' => $detail, 'required' => $required];
    }
}
