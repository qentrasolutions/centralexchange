<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Integration;

use CentralExchange\Database\Migrator;
use PDO;
use PDOException;

final class MigrationTest extends DatabaseTestCase
{
    public function testSchemaIsCompleteAndMigrationIsIdempotent(): void
    {
        $tables = $this->pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach (['users', 'extensions', 'trunks', 'dids', 'cdr', 'audit_log', 'event_log', 'settings'] as $expected) {
            self::assertContains($expected, $tables);
        }

        $again = (new Migrator($this->pdo(), dirname(__DIR__, 2) . '/database/migrations'))->migrate();
        self::assertSame([], $again);
    }

    public function testExtensionNumbersAreUnique(): void
    {
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES (?, ?, ?, ?)',
        );
        $insert->execute(['100', 'Empfang', 'ext100', 'x']);

        $this->expectException(PDOException::class);
        $insert->execute(['100', 'Doppelt', 'ext100b', 'y']);
    }

    public function testTrunkWithDidsCannotBeDeleted(): void
    {
        $this->pdo()->exec("INSERT INTO trunks (name, host) VALUES ('Provider A', 'sip.example.at')");
        $trunkId = (int) $this->pdo()->lastInsertId();
        $this->pdo()->prepare('INSERT INTO dids (number, trunk_id) VALUES (?, ?)')->execute(['+4312345678', $trunkId]);

        $this->expectException(PDOException::class);
        $this->pdo()->exec("DELETE FROM trunks WHERE id = {$trunkId}");
    }

    public function testNewExtensionsCannotDialInternationalByDefault(): void
    {
        $this->pdo()->exec(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret)'
            . " VALUES ('101', 'A', 'ext101', 'x')",
        );
        $permission = $this->pdo()
            ->query("SELECT outbound_permission FROM extensions WHERE number = '101'")
            ->fetchColumn();

        self::assertSame('mobile', $permission);
    }
}
