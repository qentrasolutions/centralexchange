<?php

declare(strict_types=1);

namespace CentralExchange\Asterisk;

use CentralExchange\Event\EventLog;
use CentralExchange\Pbx\NullEngine;
use CentralExchange\Pbx\PbxEngine;
use CentralExchange\Settings\SettingsRepository;
use PDO;

/**
 * Baut Engine und Konfigurator aus config/config.php ('asterisk' => [...]).
 * Ohne Asterisk-Abschnitt läuft das Webinterface mit NullEngine weiter.
 */
final class AsteriskFactory
{
    public const DEFAULT_CONFIG_DIR = '/etc/asterisk/centralexchange';

    /**
     * @param array<string, mixed> $config
     */
    public static function engine(array $config): PbxEngine
    {
        $ami = $config['asterisk']['ami'] ?? null;
        if (!is_array($ami) || ($ami['secret'] ?? '') === '') {
            return new NullEngine();
        }

        return new AsteriskEngine(new AmiClient(
            (string) ($ami['host'] ?? '127.0.0.1'),
            (int) ($ami['port'] ?? 5038),
            (string) ($ami['username'] ?? 'centralexchange'),
            (string) $ami['secret'],
        ));
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function configurator(array $config, PDO $pdo, ?PbxEngine $engine = null): AsteriskConfigurator
    {
        return new AsteriskConfigurator(
            $pdo,
            new ConfigGenerator(),
            $engine ?? self::engine($config),
            new SettingsRepository($pdo),
            new EventLog($pdo),
            (string) ($config['asterisk']['config_dir'] ?? self::DEFAULT_CONFIG_DIR),
        );
    }
}
