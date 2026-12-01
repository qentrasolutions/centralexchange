<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Event\EventLog;
use Cenx\Pbx\NullEngine;
use Cenx\Pbx\PbxEngine;
use Cenx\Settings\SettingsRepository;
use PDO;

/**
 * Baut Engine und Konfigurator aus config/config.php ('asterisk' => [...]).
 * Ohne Asterisk-Abschnitt läuft das Webinterface mit NullEngine weiter.
 */
final class AsteriskFactory
{
    public const DEFAULT_CONFIG_DIR = '/etc/asterisk/cenx';
    /** Zertifikat für Apache und Asterisk, gepflegt vom Helfer bin/cenx-system */
    public const DEFAULT_TLS_DIR = '/etc/cenx/tls';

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
            (string) ($ami['username'] ?? 'cenx'),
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
            (string) ($config['tls_dir'] ?? self::DEFAULT_TLS_DIR),
            (string) ($config['asterisk']['sounds_dir'] ?? FeatureGenerator::DEFAULT_SOUNDS_DIR),
            (string) ($config['asterisk']['recordings_dir'] ?? FeatureGenerator::DEFAULT_RECORDINGS_DIR),
            (string) ($config['asterisk']['prompt_inbox_dir'] ?? FeatureGenerator::DEFAULT_PROMPT_INBOX_DIR),
        );
    }
}
