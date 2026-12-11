<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Database\ConnectionFactory;
use Tx9\Database\Migrator;
use Tx9\I18n\Translator;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Basis für Tests gegen eine echte MariaDB/MySQL. Läuft nur, wenn
 * TX9_TEST_DSN gesetzt ist; die Datenbank wird dabei komplett geleert.
 *
 *   TX9_TEST_DSN="mysql:host=127.0.0.1;dbname=tx9_test" TX9_TEST_USER=tx9 TX9_TEST_PASSWORD=… vendor/bin/phpunit
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static ?PDO $pdo = null;

    public static function setUpBeforeClass(): void
    {
        $dsn = getenv('TX9_TEST_DSN');
        if ($dsn === false || $dsn === '') {
            return;
        }

        self::$pdo = ConnectionFactory::create([
            'dsn' => $dsn,
            'user' => getenv('TX9_TEST_USER') ?: 'root',
            'password' => getenv('TX9_TEST_PASSWORD') ?: '',
        ]);
        self::resetSchema(self::$pdo);
        (new Migrator(self::$pdo, dirname(__DIR__, 2) . '/database/migrations'))->migrate();
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('TX9_TEST_DSN ist nicht gesetzt.');
        }
        $tables = [
            'fax_jobs', 'fax_boxes', 'chat_channels', 'chat_conversations', 'paging_groups', 'conference_rooms', 'parking_lots', 'call_restrictions', 'login_attempts', 'audit_log', 'event_log', 'meetings', 'ivr_options', 'ring_group_members', 'queue_members',
            'extension_group_members', 'phones', 'dids', 'outbound_rules', 'ivrs', 'ring_groups', 'queues',
            'extension_groups', 'schedules', 'blocked_numbers', 'site_links', 'contacts', 'prompts', 'branding_assets',
            'extensions', 'trunks', 'cdr', 'blocked_ips', 'users',
        ];
        // Abhängige Tabellen zuerst; Fremdschlüssel bleiben aktiv, damit Kaskaden greifen
        foreach ($tables as $table) {
            self::$pdo->exec("DELETE FROM {$table}");
        }
        self::$pdo->exec("UPDATE settings SET value = 'required_admins' WHERE name = 'two_factor_mode'");
        self::$pdo->exec("DELETE FROM settings WHERE name = 'default_language'");
        self::$pdo->exec("DELETE FROM settings WHERE name LIKE 'branding\\_%' OR name = 'ui_color_scheme'");
        Translator::setCurrent(null); // Sprache eines früheren Tests nicht mitnehmen
    }

    public const APP_KEY = 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    protected function pdo(): PDO
    {
        assert(self::$pdo !== null);

        return self::$pdo;
    }

    private static function resetSchema(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DROP TABLE `' . str_replace('`', '``', (string) $table) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
