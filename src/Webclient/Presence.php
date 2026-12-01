<?php

declare(strict_types=1);

namespace Cenx\Webclient;

use Cenx\Pbx\PbxEngine;
use PDO;
use Throwable;

/**
 * Selbst gesetzter Status (F-WC-12) und Umleitung bei Abwesenheit (F-WC-13).
 *
 * Die Datenbank ist die Quelle der Wahrheit; der Wählplan liest Status und
 * Ziel aus der Datenbank von Asterisk (Familien cenx-status und cenx-away),
 * damit ein Wechsel sofort gilt, ohne die Konfiguration neu zu laden.
 */
final class Presence
{
    public function __construct(private readonly PDO $pdo, private readonly PbxEngine $engine)
    {
    }

    /**
     * @return array{status: PresenceStatus, message: string, until: ?string, away_target: string}
     */
    public function get(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT status, message, until_at, away_target FROM user_presence WHERE user_id = ?',
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return ['status' => PresenceStatus::Available, 'message' => '', 'until' => null, 'away_target' => ''];
        }

        return [
            'status' => PresenceStatus::tryFrom((string) $row['status']) ?? PresenceStatus::Available,
            'message' => (string) $row['message'],
            'until' => $row['until_at'] === null ? null : (string) $row['until_at'],
            'away_target' => (string) $row['away_target'],
        ];
    }

    /**
     * @param string|null $until UTC 'Y-m-d H:i:s'; danach gilt wieder „verfügbar“
     */
    public function set(int $userId, ?string $extension, PresenceStatus $status, string $message, ?string $until): void
    {
        $message = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $message)), 0, 128);
        if ($status === PresenceStatus::Available) {
            $until = null;
        }
        $this->pdo->prepare(
            'INSERT INTO user_presence (user_id, status, message, until_at) VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE status = VALUES(status), message = VALUES(message),'
            . ' until_at = VALUES(until_at)',
        )->execute([$userId, $status->value, $message, $until]);

        if ($extension !== null) {
            $this->syncEngine($extension, $status, $this->get($userId)['away_target']);
        }
    }

    public function setAwayTarget(int $userId, ?string $extension, string $target): void
    {
        $this->pdo->prepare(
            'INSERT INTO user_presence (user_id, away_target) VALUES (?, ?)'
            . ' ON DUPLICATE KEY UPDATE away_target = VALUES(away_target)',
        )->execute([$userId, $target]);
        if ($extension !== null) {
            $this->syncEngine($extension, $this->get($userId)['status'], $target);
        }
    }

    /**
     * Abgelaufene Status („vorübergehend setzen“) auf „verfügbar“ zurücksetzen.
     */
    public function expire(?string $now = null): void
    {
        $now ??= gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'SELECT p.user_id, x.number FROM user_presence p'
            . ' LEFT JOIN extensions x ON x.user_id = p.user_id AND x.enabled = 1'
            . ' WHERE p.until_at IS NOT NULL AND p.until_at <= ?',
        );
        $stmt->execute([$now]);
        foreach ($stmt->fetchAll() as $row) {
            $this->pdo->prepare(
                "UPDATE user_presence SET status = 'available', message = '', until_at = NULL"
                . ' WHERE user_id = ? AND until_at <= ?',
            )->execute([(int) $row['user_id'], $now]);
            if ($row['number'] !== null) {
                $this->syncEngine((string) $row['number'], PresenceStatus::Available, '');
            }
        }
    }

    public function markCallsSeen(int $userId, ?string $now = null): void
    {
        $this->pdo->prepare(
            'INSERT INTO user_presence (user_id, calls_seen_at) VALUES (?, ?)'
            . ' ON DUPLICATE KEY UPDATE calls_seen_at = VALUES(calls_seen_at)',
        )->execute([$userId, $now ?? date('Y-m-d H:i:s')]);
    }

    public function callsSeenAt(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT calls_seen_at FROM user_presence WHERE user_id = ?');
        $stmt->execute([$userId]);
        $value = $stmt->fetchColumn();

        return is_string($value) ? $value : null;
    }

    private function syncEngine(string $extension, PresenceStatus $status, string $awayTarget): void
    {
        try {
            if ($status === PresenceStatus::Available) {
                $this->engine->databaseDelete('cenx-status', $extension);
            } else {
                $this->engine->databasePut('cenx-status', $extension, $status->value);
            }
            if ($awayTarget === '') {
                $this->engine->databaseDelete('cenx-away', $extension);
            } else {
                $this->engine->databasePut('cenx-away', $extension, $awayTarget);
            }
        } catch (Throwable $e) {
            // Ohne Asterisk gilt der Status nur in der Anzeige; beim nächsten Wechsel erneut versucht.
            error_log('[CENX] Status nach Asterisk: ' . $e->getMessage());
        }
    }
}
