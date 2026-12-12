<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use Tx9\Asterisk\QueueCallbackGenerator;
use Tx9\Pbx\PbxEngine;
use PDO;
use Throwable;

/**
 * Rückrufe aus Warteschlangen (Rückruf statt Warten). Der Wählplan legt Anforderungen
 * und Ergebnisse als Dateien ab (siehe QueueCallbackGenerator); bin/tx9 queue:callbacks
 * ruft run() alle paar Sekunden auf: übernehmen, Platzhalter einreihen, Ergebnisse
 * auswerten, Wiederholungen planen.
 */
final class QueueCallbacks
{
    public const OPEN = ['waiting', 'queued', 'calling', 'retry'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly PbxEngine $engine,
        private readonly string $spool = QueueCallbackGenerator::DEFAULT_SPOOL_DIR,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            'waiting' => t('angefordert'),
            'queued' => t('wartet in der Schlange'),
            'calling' => t('wird zurückgerufen'),
            'retry' => t('neuer Versuch geplant'),
            'done' => t('verbunden'),
            'failed' => t('nicht erreicht'),
            'cancelled' => t('abgebrochen'),
        ];
    }

    /**
     * @return array{imported: int, started: int, done: int, retry: int, failed: int}
     */
    public function run(?int $now = null): array
    {
        $now ??= time();
        $result = ['imported' => $this->importRequests($now), 'started' => 0, 'done' => 0, 'retry' => 0, 'failed' => 0];
        foreach ($this->collectResults($now) as $status) {
            $result[$status]++;
        }
        $result['started'] = $this->startDue($now);

        return $result;
    }

    /**
     * Eine Zeile „name=wert|…|end=1“ aus dem Wählplan; null, solange sie unvollständig ist.
     *
     * @return array<string, string>|null
     */
    public static function parseLine(string $content): ?array
    {
        $values = [];
        foreach (explode('|', trim($content)) as $pair) {
            $parts = explode('=', $pair, 2);
            if (count($parts) === 2) {
                $values[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $values === [] ? null : $values;
    }

    /**
     * Rufnummer, wie sie der Wählplan wählen kann: national mit 0, Ausland mit 00,
     * interne Nummern unverändert. null, wenn nichts Wählbares übrig bleibt.
     */
    public static function dialable(string $number): ?string
    {
        $number = (string) preg_replace('/[^0-9+]/', '', $number);
        if (str_starts_with($number, '+43')) {
            $number = '0' . substr($number, 3);
        } elseif (str_starts_with($number, '0043')) {
            $number = '0' . substr($number, 4);
        } elseif (str_starts_with($number, '+')) {
            $number = '00' . substr($number, 1);
        } elseif (str_starts_with($number, '43') && strlen($number) >= 11) {
            // Manche Provider schicken die Landesvorwahl ohne + oder 00
            $number = '0' . substr($number, 2);
        }
        $number = str_replace('+', '', $number);

        return preg_match('/^[0-9]{2,24}$/', $number) === 1 ? $number : null;
    }

    private function path(string $name): string
    {
        return rtrim($this->spool, '/') . '/' . $name;
    }

    /**
     * @return array<string, string>|null
     */
    private function readFile(string $name): ?array
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            return null;
        }
        $content = @file_get_contents($path);

        return $content === false ? null : self::parseLine($content);
    }

    private function removeFiles(int $id): void
    {
        @unlink($this->path("dial-{$id}.txt"));
        @unlink($this->path("wait-{$id}.txt"));
        @unlink($this->path("agent-{$id}.txt"));
    }

    /**
     * Anforderungen aus dem Wählplan übernehmen.
     */
    public function importRequests(int $now): int
    {
        $files = glob($this->path('req-*.txt')) ?: [];
        $imported = 0;
        foreach ($files as $file) {
            $data = self::parseLine((string) @file_get_contents($file));
            if ($data === null || ($data['end'] ?? '') !== '1') {
                // Noch nicht fertig geschrieben; nach einer Minute aufgeben
                if (filemtime($file) < $now - 60) {
                    @unlink($file);
                }
                continue;
            }
            @unlink($file);
            $queueId = (int) ($data['queue'] ?? 0);
            $number = self::dialable((string) ($data['number'] ?? ''));
            $uniqueid = (string) preg_replace('/[^0-9.]/', '', (string) ($data['uniqueid'] ?? ''));
            if ($queueId <= 0 || $number === null || $uniqueid === '') {
                continue;
            }
            $stmt = $this->pdo->prepare('SELECT id FROM queues WHERE id = ?');
            $stmt->execute([$queueId]);
            if ($stmt->fetchColumn() === false) {
                continue;
            }
            // Wer zweimal drückt oder nochmals anruft, bekommt trotzdem nur einen Rückruf
            $placeholders = implode(',', array_fill(0, count(self::OPEN), '?'));
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) FROM queue_callbacks'
                . " WHERE (queue_id = ? AND number = ? AND status IN ({$placeholders}))"
                . ' OR uniqueid = ?',
            );
            $stmt->execute([$queueId, $number, ...self::OPEN, $uniqueid]);
            if ((int) $stmt->fetchColumn() > 0) {
                continue;
            }
            $this->pdo->prepare(
                'INSERT INTO queue_callbacks (queue_id, number, caller_number, position, waited_seconds, status,'
                . ' next_attempt_at, uniqueid, created_at) VALUES (?, ?, ?, ?, ?, \'waiting\', ?, ?, ?)',
            )->execute([
                $queueId,
                $number,
                substr((string) preg_replace('/[^0-9+]/', '', (string) ($data['caller'] ?? '')), 0, 32),
                min(65535, max(0, (int) ($data['position'] ?? 0))),
                max(0, (int) ($data['waited'] ?? 0)),
                gmdate('Y-m-d H:i:s', $now),
                $uniqueid,
                gmdate('Y-m-d H:i:s', $now),
            ]);
            $imported++;
        }

        return $imported;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function queue(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM queues WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Durchwahl des Platzhalters: <rückruf>-<platz>-<nummer>. Nur der erste Versuch geht an den
     * alten Platz, Wiederholungen stellen sich hinten an.
     *
     * @param array<string, mixed> $row
     */
    public static function placeholderExten(array $row): string
    {
        $position = (int) $row['attempts'] <= 1 ? (int) $row['position'] : 0;

        return (int) $row['id'] . '-' . $position . '-' . $row['number'];
    }

    /**
     * Platzhalter für fällige Rückrufe einreihen.
     */
    public function startDue(int $now): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM queue_callbacks WHERE status IN ('waiting', 'retry') AND next_attempt_at <= ?"
            . ' ORDER BY next_attempt_at, id',
        );
        $stmt->execute([gmdate('Y-m-d H:i:s', $now)]);
        $due = $stmt->fetchAll();
        if ($due === [] || !$this->engine->status()->connected) {
            return 0;
        }
        $started = 0;
        foreach ($due as $row) {
            $id = (int) $row['id'];
            $queue = $this->queue((int) $row['queue_id']);
            if ($queue === null) {
                continue;
            }
            $this->removeFiles($id);
            $row['attempts'] = (int) $row['attempts'] + 1;
            $this->pdo->prepare(
                "UPDATE queue_callbacks SET status = 'queued', attempts = ?, started_at = ?, next_attempt_at = NULL,"
                . ' error = NULL WHERE id = ?',
            )->execute([$row['attempts'], gmdate('Y-m-d H:i:s', $now), $id]);
            $queueId = (int) $queue['id'];
            $label = str_replace(['"', '\\'], '', t('Rückruf'));
            try {
                $this->engine->originate(
                    'Local/' . self::placeholderExten($row) . "@tx9-qcb-wait-{$queueId}/n",
                    "tx9-qcb-dial-{$queueId}",
                    $id . '-' . $row['number'],
                    '"' . $label . '" <' . $row['number'] . '>',
                    self::expireSeconds($queue) + 60,
                );
            } catch (Throwable $e) {
                $this->attemptFailed($row, $queue, t('Asterisk konnte den Rückruf nicht einreihen: {error}', [
                    'error' => $e->getMessage(),
                ]), $now);
                continue;
            }
            $started++;
        }

        return $started;
    }

    /**
     * @param array<string, mixed> $queue
     */
    private static function expireSeconds(array $queue): int
    {
        return max(5, min(1440, (int) ($queue['callback_expire_minutes'] ?? 120))) * 60;
    }

    /**
     * Ergebnisse der eingereihten Rückrufe auswerten.
     *
     * @return list<string> je beendetem Versuch: done, retry oder failed
     */
    public function collectResults(int $now): array
    {
        $rows = $this->pdo->query(
            "SELECT * FROM queue_callbacks WHERE status IN ('queued', 'calling') ORDER BY id",
        )->fetchAll();
        $outcomes = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $queue = $this->queue((int) $row['queue_id']);
            if ($queue === null) {
                continue;
            }
            $dial = $this->readFile("dial-{$id}.txt");
            $wait = $this->readFile("wait-{$id}.txt");
            if ($dial !== null && ($dial['end'] ?? '') === '1') {
                $agent = substr((string) preg_replace('/[^0-9]/', '', $dial['agent'] ?? ''), 0, 32);
                $this->removeFiles($id);
                $status = strtoupper($dial['dialstatus'] ?? '');
                if ($status === 'ANSWER') {
                    $this->pdo->prepare(
                        "UPDATE queue_callbacks SET status = 'done', agent = ?, completed_at = ?, error = NULL"
                        . ' WHERE id = ?',
                    )->execute([$agent === '' ? null : $agent, gmdate('Y-m-d H:i:s', $now), $id]);
                    $outcomes[] = 'done';
                    continue;
                }
                if ($agent !== '') {
                    $this->pdo->prepare('UPDATE queue_callbacks SET agent = ? WHERE id = ?')->execute([$agent, $id]);
                }
                $outcomes[] = $this->attemptFailed($row, $queue, self::dialError($status), $now);
                continue;
            }
            if ($dial !== null) {
                // Ein Agent hat angenommen, die Anlage wählt gerade
                $agent = substr((string) preg_replace('/[^0-9]/', '', $dial['agent'] ?? ''), 0, 32);
                if ($row['status'] !== 'calling') {
                    $this->pdo->prepare("UPDATE queue_callbacks SET status = 'calling', agent = ? WHERE id = ?")
                        ->execute([$agent === '' ? null : $agent, $id]);
                }
                continue;
            }
            if ($wait !== null && ($wait['end'] ?? '') === '1') {
                $this->removeFiles($id);
                if (strtoupper($wait['queuestatus'] ?? '') === 'TIMEOUT') {
                    $this->finish($id, 'failed', t('Verfallen: In {minutes} Minuten war kein Agent frei.', [
                        'minutes' => (string) intdiv(self::expireSeconds($queue), 60),
                    ]), $now);
                    $outcomes[] = 'failed';
                    continue;
                }
                $error = t('Der Platzhalter in der Schlange wurde beendet.');
                $outcomes[] = $this->attemptFailed($row, $queue, $error, $now);
                continue;
            }
            // Ohne Lebenszeichen (z. B. Asterisk neu gestartet): nach Ablauf aufgeben
            $started = strtotime((string) $row['started_at'] . ' UTC') ?: $now;
            if ($now - $started > self::expireSeconds($queue) + 300) {
                $this->finish($id, 'failed', t('Keine Rückmeldung von Asterisk.'), $now);
                $outcomes[] = 'failed';
            }
        }

        return $outcomes;
    }

    private static function dialError(string $status): string
    {
        return match ($status) {
            'BUSY' => t('Besetzt.'),
            'NOANSWER' => t('Nicht angenommen.'),
            'CANCEL' => t('Der Agent hat aufgelegt, bevor der Anrufer abgehoben hat.'),
            'CONGESTION', 'CHANUNAVAIL' => t('Nummer nicht erreichbar oder nicht erlaubt.'),
            default => t('Nicht verbunden ({status}).', ['status' => $status === '' ? '?' : $status]),
        };
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $queue
     * @return 'retry'|'failed'
     */
    private function attemptFailed(array $row, array $queue, string $error, int $now): string
    {
        $id = (int) $row['id'];
        $max = max(1, min(10, (int) ($queue['callback_attempts'] ?? 3)));
        if ((int) $row['attempts'] >= $max) {
            $this->finish($id, 'failed', $error, $now);

            return 'failed';
        }
        $retry = max(30, min(3600, (int) ($queue['callback_retry_seconds'] ?? 120)));
        $this->pdo->prepare(
            "UPDATE queue_callbacks SET status = 'retry', error = ?, next_attempt_at = ? WHERE id = ?",
        )->execute([mb_substr($error, 0, 255), gmdate('Y-m-d H:i:s', $now + $retry), $id]);

        return 'retry';
    }

    private function finish(int $id, string $status, string $error, int $now): void
    {
        $this->pdo->prepare(
            'UPDATE queue_callbacks SET status = ?, error = ?, completed_at = ?, next_attempt_at = NULL WHERE id = ?',
        )->execute([$status, mb_substr($error, 0, 255), gmdate('Y-m-d H:i:s', $now), $id]);
    }

    /**
     * Rückruf abbrechen, solange noch kein Agent dran ist.
     */
    public function cancel(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT * FROM queue_callbacks WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row === false || !in_array($row['status'], ['waiting', 'queued', 'retry'], true)) {
            return false;
        }
        $this->pdo->prepare(
            "UPDATE queue_callbacks SET status = 'cancelled', completed_at = UTC_TIMESTAMP(), next_attempt_at = NULL"
            . ' WHERE id = ?',
        )->execute([$id]);
        if ($row['status'] === 'queued') {
            $this->engine->hangupChannels(
                'Local/' . self::placeholderExten($row) . '@tx9-qcb-wait-' . (int) $row['queue_id'] . '-',
            );
        }
        $this->removeFiles($id);

        return true;
    }

    /**
     * Sofort erneut versuchen (nicht erreicht oder geplanter Versuch).
     */
    public function retryNow(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE queue_callbacks SET status = 'retry', next_attempt_at = UTC_TIMESTAMP(), completed_at = NULL,"
            . " attempts = IF(status = 'failed', 0, attempts) WHERE id = ? AND status IN ('retry', 'failed')",
        );
        $stmt->execute([$id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Offene Rückrufe und die von heute, für die Live-Ansicht.
     *
     * @return list<array<string, mixed>>
     */
    public function overview(int $now, ?int $queueId = null): array
    {
        $sql = 'SELECT c.*, q.name AS queue_name, q.callback_attempts AS max_attempts FROM queue_callbacks c'
            . ' JOIN queues q ON q.id = c.queue_id'
            . " WHERE (c.status IN ('waiting', 'queued', 'calling', 'retry') OR c.created_at >= ?)";
        $params = [gmdate('Y-m-d H:i:s', $now - 86400)];
        if ($queueId !== null) {
            $sql .= ' AND c.queue_id = ?';
            $params[] = $queueId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY c.id DESC LIMIT 200');
        $stmt->execute($params);
        $labels = self::statusLabels();
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $created = strtotime((string) $row['created_at'] . ' UTC') ?: $now;
            $next = $row['next_attempt_at'] === null ? null : (strtotime($row['next_attempt_at'] . ' UTC') ?: null);
            $rows[] = [
                'id' => (int) $row['id'],
                'queue_id' => (int) $row['queue_id'],
                'queue' => (string) $row['queue_name'],
                'number' => (string) $row['number'],
                'status' => (string) $row['status'],
                'status_label' => $labels[$row['status']] ?? (string) $row['status'],
                'open' => in_array($row['status'], self::OPEN, true),
                'attempts' => (int) $row['attempts'],
                'max_attempts' => (int) $row['max_attempts'],
                'position' => (int) $row['position'],
                'waited' => (int) $row['waited_seconds'],
                'since' => max(0, $now - $created),
                'created' => $created,
                'next_in' => $next === null ? null : max(0, $next - $now),
                'agent' => (string) ($row['agent'] ?? ''),
                'error' => (string) ($row['error'] ?? ''),
            ];
        }

        return $rows;
    }
}
