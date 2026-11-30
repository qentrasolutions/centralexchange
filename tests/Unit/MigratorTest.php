<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Database\Migrator;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    public function testSplitsOnSemicolonsOutsideStringsAndDropsComments(): void
    {
        $sql = <<<'SQL'
            -- Kommentar; mit Semikolon
            CREATE TABLE a (x INT COMMENT 'a;b');
            INSERT INTO a VALUES (1); -- Rest
            INSERT INTO s VALUES ('it\'s; fine');
            SQL;

        self::assertSame([
            "CREATE TABLE a (x INT COMMENT 'a;b')",
            'INSERT INTO a VALUES (1)',
            "INSERT INTO s VALUES ('it\\'s; fine')",
        ], Migrator::splitStatements($sql));
    }

    public function testInitialMigrationSplitsIntoExpectedStatements(): void
    {
        $statements = Migrator::splitStatements(
            (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/0001_initial_schema.sql'),
        );
        $creates = array_filter($statements, static fn (string $s): bool => str_starts_with($s, 'CREATE TABLE'));

        self::assertCount(10, $creates);
    }
}
