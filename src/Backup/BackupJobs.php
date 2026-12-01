<?php

declare(strict_types=1);

namespace Cenx\Backup;

use PDO;

/**
 * Warteschlange und Verlauf der Aufträge an den Backup-Dienst.
 */
final class BackupJobs
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function enqueue(
        string $type,
        string $trigger,
        string $requestedBy,
        bool $upload = true,
        ?string $archive = null,
        ?string $sealedPassphrase = null,
    ): int {
        $this->pdo->prepare(
            'INSERT INTO backup_jobs (type, status, trigger_source, upload, archive, passphrase, requested_by,'
            . " created_at) VALUES (?, 'queued', ?, ?, ?, ?, ?, ?)",
        )->execute([$type, $trigger, (int) $upload, $archive, $sealedPassphrase, $requestedBy, gmdate('Y-m-d H:i:s')]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function nextQueued(): ?array
    {
        $row = $this->pdo->query(
            "SELECT * FROM backup_jobs WHERE status = 'queued' ORDER BY id LIMIT 1",
        )->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM backup_jobs WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function start(int $id): void
    {
        $this->pdo->prepare("UPDATE backup_jobs SET status = 'running', started_at = ? WHERE id = ?")
            ->execute([gmdate('Y-m-d H:i:s'), $id]);
    }

    public function finish(int $id, bool $ok, string $message, ?string $archive = null, ?int $size = null): void
    {
        $this->pdo->prepare(
            'UPDATE backup_jobs SET status = ?, message = ?, archive = COALESCE(?, archive),'
            . ' size_bytes = COALESCE(?, size_bytes), passphrase = NULL, finished_at = ? WHERE id = ?',
        )->execute([$ok ? 'done' : 'failed', $message, $archive, $size, gmdate('Y-m-d H:i:s'), $id]);
    }

    /**
     * Aufträge, die als laufend markiert sind, obwohl kein Dienst mehr läuft
     * (Server neu gestartet, Prozess abgebrochen).
     */
    public function failStale(): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE backup_jobs SET status = 'failed', passphrase = NULL, finished_at = ?,"
            . " message = 'Abgebrochen (Backup-Dienst wurde während des Laufs beendet).' WHERE status = 'running'",
        );
        $stmt->execute([gmdate('Y-m-d H:i:s')]);

        return $stmt->rowCount();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function latest(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, type, status, trigger_source, upload, archive, size_bytes, requested_by, message,'
            . ' created_at, started_at, finished_at FROM backup_jobs ORDER BY id DESC'
            . ' LIMIT ' . max(1, min($limit, 200)),
        );
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function hasPending(): bool
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM backup_jobs WHERE status IN ('queued', 'running')",
        )->fetchColumn() > 0;
    }

    /**
     * Letzter abgeschlossener Sicherungsauftrag (erfolgreich oder nicht), für das Dashboard.
     *
     * @return array<string, mixed>|null
     */
    public function lastBackup(): ?array
    {
        $row = $this->pdo->query(
            "SELECT * FROM backup_jobs WHERE type = 'backup' AND status IN ('done', 'failed')"
            . ' ORDER BY finished_at DESC, id DESC LIMIT 1',
        )->fetch();

        return $row === false ? null : $row;
    }
}
