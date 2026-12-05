<?php

declare(strict_types=1);

namespace Cenx\Fax;

use PDO;

/**
 * Faxjournal (Tabelle fax_jobs) und Zugriff auf Faxboxen: Wer welche Box im
 * Webclient sieht, bestimmen die Mitglieder (Nebenstellen) der Box.
 */
final class FaxJobs
{
    public const IN = 'in';
    public const OUT = 'out';

    public const RECEIVED = 'received';
    public const QUEUED = 'queued';
    public const SENDING = 'sending';
    public const RETRY = 'retry';
    public const SENT = 'sent';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    /** Noch nicht abgeschlossene Sendungen */
    public const PENDING = [self::QUEUED, self::SENDING, self::RETRY];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::RECEIVED => t('empfangen'),
            self::QUEUED => t('wartet'),
            self::SENDING => t('wird gesendet'),
            self::RETRY => t('neuer Versuch geplant'),
            self::SENT => t('gesendet'),
            self::FAILED => t('fehlgeschlagen'),
            self::CANCELLED => t('abgebrochen'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT j.*, b.name AS box_name, u.display_name AS user_name, u.email AS user_email'
            . ' FROM fax_jobs j LEFT JOIN fax_boxes b ON b.id = j.box_id LEFT JOIN users u ON u.id = j.user_id'
            . ' WHERE j.id = ?',
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function box(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM fax_boxes WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Faxboxen, deren Mitglied eine Nebenstelle des Kontos ist.
     *
     * @return list<array<string, mixed>>
     */
    public function boxesFor(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT b.* FROM fax_boxes b'
            . ' JOIN fax_box_members m ON m.fax_box_id = b.id'
            . ' JOIN extensions e ON e.id = m.extension_id'
            . ' WHERE e.user_id = ? ORDER BY b.name',
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    public function canAccess(int $userId, array $job): bool
    {
        if ($job['user_id'] !== null && (int) $job['user_id'] === $userId) {
            return true;
        }
        if ($job['box_id'] === null) {
            return false;
        }
        foreach ($this->boxesFor($userId) as $box) {
            if ((int) $box['id'] === (int) $job['box_id']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Journal für den Webclient: Faxe der eigenen Boxen und selbst gesendete.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId, int $limit = 200): array
    {
        $boxes = array_map(static fn (array $b): int => (int) $b['id'], $this->boxesFor($userId));
        $where = 'j.user_id = ?';
        $params = [$userId];
        if ($boxes !== []) {
            $where .= ' OR j.box_id IN (' . implode(',', array_fill(0, count($boxes), '?')) . ')';
            array_push($params, ...$boxes);
        }

        return $this->select($where, $params, $limit);
    }

    /**
     * Journal für das Admin-Webinterface mit Filtern.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $direction = '', string $status = '', int $boxId = 0, int $limit = 500): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (in_array($direction, [self::IN, self::OUT], true)) {
            $where[] = 'j.direction = ?';
            $params[] = $direction;
        }
        if (isset(self::statusLabels()[$status])) {
            $where[] = 'j.status = ?';
            $params[] = $status;
        }
        if ($boxId > 0) {
            $where[] = 'j.box_id = ?';
            $params[] = $boxId;
        }

        return $this->select(implode(' AND ', $where), $params, $limit);
    }

    /**
     * @param list<int|string> $params
     * @return list<array<string, mixed>>
     */
    private function select(string $where, array $params, int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT j.*, b.name AS box_name, u.display_name AS user_name FROM fax_jobs j'
            . ' LEFT JOIN fax_boxes b ON b.id = j.box_id LEFT JOIN users u ON u.id = j.user_id'
            . " WHERE {$where} ORDER BY j.created_at DESC, j.id DESC LIMIT " . max(1, min(1000, $limit)),
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Ungelesene empfangene Faxe der eigenen Boxen (Zähler im Webclient).
     */
    public function unseenCount(int $userId): int
    {
        $boxes = array_map(static fn (array $b): int => (int) $b['id'], $this->boxesFor($userId));
        if ($boxes === []) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM fax_jobs WHERE direction = 'in' AND status = 'received' AND seen = 0"
            . ' AND box_id IN (' . implode(',', array_fill(0, count($boxes), '?')) . ')',
        );
        $stmt->execute($boxes);

        return (int) $stmt->fetchColumn();
    }

    public function markSeen(int $id): void
    {
        $this->pdo->prepare('UPDATE fax_jobs SET seen = 1 WHERE id = ?')->execute([$id]);
    }

    /**
     * Für Listen und JSON: lesbarer Status, ohne interne Spalten.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'direction' => (string) $row['direction'],
            'status' => (string) $row['status'],
            'status_label' => self::statusLabels()[(string) $row['status']] ?? (string) $row['status'],
            'box_id' => $row['box_id'] === null ? null : (int) $row['box_id'],
            'box' => (string) ($row['box_name'] ?? ''),
            'user' => (string) ($row['user_name'] ?? ''),
            'source' => (string) $row['source'],
            'number' => (string) $row['remote_number'],
            'station' => (string) $row['remote_station'],
            'pages' => (int) $row['pages'],
            'attempts' => (int) $row['attempts'],
            'max_attempts' => (int) $row['max_attempts'],
            'next_attempt' => $row['status'] === self::RETRY ? self::iso($row['next_attempt_at']) : null,
            'error' => (string) $row['error'],
            'name' => (string) $row['original_name'],
            'has_file' => ($row['file'] ?? null) !== null && $row['file'] !== '',
            'seen' => (int) $row['seen'] === 1,
            'time' => self::iso($row['created_at']),
            'completed' => self::iso($row['completed_at']),
            'can_cancel' => in_array($row['status'], [self::QUEUED, self::RETRY], true),
            'can_retry' => $row['direction'] === self::OUT
                && in_array($row['status'], [self::FAILED, self::CANCELLED], true)
                && ($row['file'] ?? null) !== null,
        ];
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : str_replace(' ', 'T', (string) $value) . 'Z';
    }
}
