<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

use Tx9\Event\EventLog;
use Tx9\Pbx\NullEngine;
use Tx9\Pbx\PbxEngine;
use Tx9\Settings\SettingsRepository;
use PDO;

/**
 * Baut Engine und Konfigurator aus config/config.php ('asterisk' => [...]).
 * Ohne Asterisk-Abschnitt läuft das Webinterface mit NullEngine weiter.
 */
final class AsteriskFactory
{
    public const DEFAULT_CONFIG_DIR = '/etc/asterisk/tx9';
    /** Zertifikat für Apache und Asterisk, gepflegt vom Helfer bin/tx9-system */
    public const DEFAULT_TLS_DIR = '/etc/tx9/tls';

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
            (string) ($ami['username'] ?? 'tx9'),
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
            self::mailCommand($config),
            self::faxSpool($config),
            self::mailSpool($config),
            self::callbackSpool($config),
        );
    }

    /**
     * Austausch mit Asterisk für Rückrufe aus Warteschlangen: Anforderungen und Ergebnisse.
     *
     * @param array<string, mixed> $config
     */
    public static function callbackSpool(array $config): string
    {
        return (string) ($config['queue_callbacks']['spool_dir'] ?? QueueCallbackGenerator::DEFAULT_SPOOL_DIR);
    }

    /** Faxarchiv: empfangene und gesendete Faxe als PDF */
    public const DEFAULT_FAX_ARCHIVE = '/var/lib/tx9/fax';

    /**
     * Austausch mit Asterisk: in/ (empfangene TIFF) und out/ (zu sendende TIFF, Ergebnisse).
     *
     * @param array<string, mixed> $config
     */
    public static function faxSpool(array $config): string
    {
        return (string) ($config['fax']['spool_dir'] ?? FaxGenerator::DEFAULT_SPOOL_DIR);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function faxArchive(array $config): string
    {
        return (string) ($config['fax']['archive_dir'] ?? self::DEFAULT_FAX_ARCHIVE);
    }

    /** Warteschlange für ausgehende E-Mails (Sprachnachrichten, Benachrichtigungen) */
    public const DEFAULT_MAIL_SPOOL = '/var/spool/tx9-mail';

    /**
     * @param array<string, mixed> $config
     */
    public static function mailSpool(array $config): string
    {
        return (string) ($config['mail_spool_dir'] ?? self::DEFAULT_MAIL_SPOOL);
    }

    /**
     * Aufruf für mailcmd in voicemail.conf: Asterisk übergibt die fertige
     * Nachricht an bin/tx9-sendmail, das sie in die Warteschlange legt.
     *
     * @param array<string, mixed> $config
     */
    public static function mailCommand(array $config): string
    {
        $php = (string) ($config['php_binary'] ?? '/usr/bin/php');
        $script = dirname(__DIR__, 2) . '/bin/tx9-sendmail';
        $spool = self::mailSpool($config);
        foreach ([$php, $script, $spool] as $part) {
            // Landet ungequotet in einer Shell-Zeile von Asterisk
            if (!preg_match('#^/[A-Za-z0-9._/-]+$#', $part)) {
                return '';
            }
        }

        return "{$php} {$script} -t --spool={$spool}";
    }
}
