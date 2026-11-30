<?php

declare(strict_types=1);

namespace CentralExchange\Database;

use PDO;
use RuntimeException;

/**
 * Spielt SQL-Dateien aus database/migrations in Dateinamen-Reihenfolge ein
 * und merkt sich in schema_migrations, welche schon gelaufen sind.
 */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
    ) {
    }

    /**
     * @return list<string> Namen der neu eingespielten Migrationen
     */
    public function migrate(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations ('
            . ' version VARCHAR(128) NOT NULL PRIMARY KEY,'
            . ' applied_at DATETIME NOT NULL'
            . ')',
        );

        $applied = $this->pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob(rtrim($this->directory, '/') . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $ran = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (in_array($version, $applied, true)) {
                continue;
            }

            foreach (self::splitStatements((string) file_get_contents($file)) as $statement) {
                try {
                    $this->pdo->exec($statement);
                } catch (\PDOException $e) {
                    throw new RuntimeException("Migration {$version} fehlgeschlagen: " . $e->getMessage(), 0, $e);
                }
            }

            $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)');
            $stmt->execute([$version, gmdate('Y-m-d H:i:s')]);
            $ran[] = $version;
        }

        return $ran;
    }

    /**
     * Zerlegt ein SQL-Skript an Semikolons außerhalb von Zeichenketten und
     * entfernt Zeilenkommentare. Für unsere eigenen Migrationen ausreichend;
     * Stored Procedures mit DELIMITER werden bewusst nicht unterstützt.
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $quote = null;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote === null && $char === '-' && ($sql[$i + 1] ?? '') === '-') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end;
                $current .= "\n";
                continue;
            }

            if ($quote !== null) {
                $current .= $char;
                if ($char === '\\') {
                    $current .= $sql[++$i] ?? '';
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $current .= $char;
                continue;
            }

            if ($char === ';') {
                $statements[] = trim($current);
                $current = '';
                continue;
            }

            $current .= $char;
        }

        $statements[] = trim($current);

        return array_values(array_filter($statements, static fn (string $s): bool => $s !== ''));
    }
}
