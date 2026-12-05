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
            self::mailCommand($config),
            self::faxSpool($config),
        );
    }

    /** Faxarchiv: empfangene und gesendete Faxe als PDF */
    public const DEFAULT_FAX_ARCHIVE = '/var/lib/cenx/fax';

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
    public const DEFAULT_MAIL_SPOOL = '/var/spool/cenx-mail';

    /**
     * @param array<string, mixed> $config
     */
    public static function mailSpool(array $config): string
    {
        return (string) ($config['mail_spool_dir'] ?? self::DEFAULT_MAIL_SPOOL);
    }

    /**
     * Aufruf für mailcmd in voicemail.conf: Asterisk übergibt die fertige
     * Nachricht an bin/cenx-sendmail, das sie in die Warteschlange legt.
     *
     * @param array<string, mixed> $config
     */
    public static function mailCommand(array $config): string
    {
        $php = (string) ($config['php_binary'] ?? '/usr/bin/php');
        $script = dirname(__DIR__, 2) . '/bin/cenx-sendmail';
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
