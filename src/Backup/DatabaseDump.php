<?php

declare(strict_types=1);

namespace Tx9\Backup;

use PDO;
use RuntimeException;

/**
 * Sichert und spielt die Anwendungsdatenbank als SQL-Datei zurück, ohne
 * mysqldump und ohne zusätzliche Zugangsdaten. Die Datei lässt sich auch mit
 * dem mysql-Kommandozeilenprogramm einspielen.
 *
 * Aufbau: Jede Anweisung endet mit ";" am Zeilenende; INSERT-Anweisungen
 * stehen auf genau einer Zeile (Zeilenumbrüche in Werten sind maskiert),
 * binäre Spalten werden hexadezimal geschrieben.
 */
final class DatabaseDump
{
    public const HEADER = '-- TX9 database dump';
    /** Kopfzeile von Sicherungen vor der Umbenennung (CENX) */
    public const LEGACY_HEADER = '-- CENX database dump';
    private const ROWS_PER_INSERT = 200;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param list<string> $skipTables Tabellen, die gar nicht gesichert werden
     * @param list<string> $structureOnly Tabellen ohne Inhalt (nur CREATE TABLE)
     * @return array<string, int> Tabelle => Anzahl Zeilen
     */
    public function dump(string $file, array $skipTables = [], array $structureOnly = []): array
    {
        $out = @fopen($file, 'wb');
        if ($out === false) {
            throw new RuntimeException("Datei {$file} kann nicht geschrieben werden.");
        }

        $counts = [];
        try {
            fwrite($out, self::HEADER . ' ' . gmdate('Y-m-d\TH:i:s\Z') . "\n");
            fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n\n");
            foreach ($this->tables() as $table) {
                if (in_array($table, $skipTables, true)) {
                    continue;
                }
                $quoted = self::quoteIdentifier($table);
                $create = $this->pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_NUM);
                fwrite($out, "DROP TABLE IF EXISTS {$quoted};\n" . $create[1] . ";\n");
                $counts[$table] = in_array($table, $structureOnly, true) ? 0 : $this->dumpRows($out, $table);
                fwrite($out, "\n");
            }
            fwrite($out, "SET UNIQUE_CHECKS = 1;\nSET FOREIGN_KEY_CHECKS = 1;\n-- Ende\n");
        } finally {
            fclose($out);
        }

        return $counts;
    }

    /**
     * Ersetzt alle Tabellen durch den Inhalt der Sicherung. Tabellen aus
     * $keepTables bleiben unangetastet (z. B. der Verlauf der Backup-Aufträge).
     *
     * @param list<string> $keepTables
     * @return int Anzahl ausgeführter Anweisungen
     */
    public function restore(string $file, array $keepTables = []): int
    {
        $in = @fopen($file, 'rb');
        if ($in === false) {
            throw new RuntimeException("Datei {$file} kann nicht gelesen werden.");
        }
        $first = (string) fgets($in);
        if (!str_starts_with($first, self::HEADER) && !str_starts_with($first, self::LEGACY_HEADER)) {
            fclose($in);
            throw new RuntimeException('database.sql ist keine TX9-Datenbanksicherung.');
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $count = 0;
        try {
            foreach ($this->tables() as $table) {
                if (!in_array($table, $keepTables, true)) {
                    $this->pdo->exec('DROP TABLE ' . self::quoteIdentifier($table));
                }
            }

            $statement = '';
            while (($line = fgets($in)) !== false) {
                if ($statement === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                    continue;
                }
                $statement .= $line;
                if (!str_ends_with(rtrim($line, "\r\n"), ';')) {
                    continue;
                }
                $sql = rtrim(trim($statement), ';');
                $statement = '';
                if ($this->isKeptTable($sql, $keepTables)) {
                    continue;
                }
                $this->pdo->exec($sql);
                $count++;
            }
            if (trim($statement) !== '') {
                throw new RuntimeException('database.sql endet mitten in einer Anweisung (unvollständig).');
            }
        } finally {
            fclose($in);
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $count;
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $rows = $this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);

        return array_map(static fn (array $row): string => (string) $row[0], $rows);
    }

    public static function quoteIdentifier(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * @param resource $out
     */
    private function dumpRows($out, string $table): int
    {
        $types = [];
        foreach ($this->pdo->query('SHOW COLUMNS FROM ' . self::quoteIdentifier($table))->fetchAll() as $column) {
            $types[(string) $column['Field']] = strtolower((string) $column['Type']);
        }
        $columns = implode(', ', array_map(self::quoteIdentifier(...), array_keys($types)));
        $prefix = 'INSERT INTO ' . self::quoteIdentifier($table) . " ({$columns}) VALUES ";

        // Zeilen ungepuffert lesen, damit auch eine große CDR-Tabelle nicht den Speicher füllt.
        $buffered = $this->pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $rows = 0;
        $batch = [];
        try {
            $stmt = $this->pdo->query('SELECT * FROM ' . self::quoteIdentifier($table));
            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $values = [];
                foreach ($row as $name => $value) {
                    $values[] = $this->literal($value, $types[$name] ?? 'text');
                }
                $batch[] = '(' . implode(',', $values) . ')';
                $rows++;
                if (count($batch) >= self::ROWS_PER_INSERT) {
                    fwrite($out, $prefix . implode(',', $batch) . ";\n");
                    $batch = [];
                }
            }
            $stmt->closeCursor();
        } finally {
            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
        }
        if ($batch !== []) {
            fwrite($out, $prefix . implode(',', $batch) . ";\n");
        }

        return $rows;
    }

    private function literal(mixed $value, string $type): string
    {
        if ($value === null) {
            return 'NULL';
        }
        $value = (string) $value;
        if (preg_match('/^(tiny|small|medium|big)?int|^decimal|^float|^double/', $type) === 1 && is_numeric($value)) {
            return $value;
        }
        if (preg_match('/binary|blob/', $type) === 1) {
            return $value === '' ? "''" : '0x' . bin2hex($value);
        }
        $quoted = $this->pdo->quote($value);
        // quote() maskiert \n und \r bereits; zur Sicherheit für die zeilenweise Rücksicherung prüfen.
        if (str_contains($quoted, "\n") || str_contains($quoted, "\r")) {
            $quoted = str_replace(["\r", "\n"], ['\\r', '\\n'], $quoted);
        }

        return $quoted;
    }

    /**
     * @param list<string> $keepTables
     */
    private function isKeptTable(string $sql, array $keepTables): bool
    {
        foreach ($keepTables as $table) {
            $quoted = self::quoteIdentifier($table);
            foreach (['DROP TABLE IF EXISTS ', 'CREATE TABLE ', 'INSERT INTO '] as $verb) {
                if (str_starts_with($sql, $verb . $quoted)) {
                    return true;
                }
            }
        }

        return false;
    }
}
