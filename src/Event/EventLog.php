<?php

declare(strict_types=1);

namespace CentralExchange\Event;

use PDO;

/**
 * Ereignisprotokoll der Anlage (F-UI-07): Trunk-Ausfälle, Sperren, Backups …
 */
final class EventLog
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function record(Severity $severity, string $source, string $code, string $message): void
    {
        $this->pdo->prepare(
            'INSERT INTO event_log (severity, source, event_code, message, created_at) VALUES (?, ?, ?, ?, ?)',
        )->execute([$severity->value, $source, $code, mb_substr($message, 0, 1024), gmdate('Y-m-d H:i:s')]);
    }

    /**
     * @return list<array<string, int|string>> Spalten: id, severity, source, event_code, message, created_at
     */
    public function latest(int $limit = 50, ?Severity $severity = null): array
    {
        $sql = 'SELECT id, severity, source, event_code, message, created_at FROM event_log';
        $params = [];
        if ($severity !== null) {
            $sql .= ' WHERE severity = ?';
            $params[] = $severity->value;
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ' . max(1, min($limit, 500));

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];

            return $row;
        }, $stmt->fetchAll());
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM event_log')->fetchColumn();
    }

    public function clear(): int
    {
        return (int) $this->pdo->exec('DELETE FROM event_log');
    }
}
