<?php

declare(strict_types=1);

namespace Tx9\Reception;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Throwable;
use Tx9\Event\EventLog;
use Tx9\Event\Severity;
use Tx9\Pbx\PbxEngine;

/**
 * Weckrufe für den Empfang.
 *
 * Ablauf (bin/tx9 wakeup:run, minütlich):
 *   scheduled  fällig: Asterisk ruft die Nebenstelle über Local/<nr>@tx9-wakeup-ring
 *              an und spielt nach dem Abheben tx9-wakeup ab → calling
 *   calling    Ergebnis steht in der Asterisk-Datenbank tx9-wakeup/<id>:
 *              confirmed (Taste 1) → erledigt, bei Wiederholung nächster Termin;
 *              snooze (Taste 2) → in snooze_minutes noch einmal;
 *              nichts → nach Ablauf erneut versuchen, nach dem letzten Versuch verpasst.
 *
 * Alle Zeiten sind Ortszeit des Servers; $now gibt der Aufrufer vor (testbar).
 */
final class WakeupCalls
{
    public const DB_FAMILY = 'tx9-wakeup';
    public const REPEATS = ['once', 'daily', 'weekdays'];
    /** Wer so lange überfällig ist (Server aus), wird nicht mehr geweckt, sondern als verpasst gemeldet. */
    public const LATE_MINUTES = 30;
    /** So lange nach dem Klingeln darf die Ansage samt Tastendruck dauern. */
    private const ANSWER_GRACE_SECONDS = 75;

    public function __construct(
        private readonly PDO $pdo,
        private readonly PbxEngine $engine,
        private readonly ?EventLog $events = null,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function repeatLabels(): array
    {
        return [
            'once' => t('Einmalig'),
            'daily' => t('Täglich'),
            'weekdays' => t('Werktags (Mo–Fr)'),
        ];
    }

    /**
     * Neuer Weckruf. $date (Y-m-d) ist bei einmaligen Weckrufen optional: ohne
     * Datum gilt der nächste Zeitpunkt mit dieser Uhrzeit (heute oder morgen).
     */
    public function create(
        int $extensionId,
        string $time,
        string $date,
        string $repeat,
        string $note,
        ?int $userId,
        DateTimeImmutable $now,
    ): int {
        if (!in_array($repeat, self::REPEATS, true)) {
            throw new InvalidArgumentException(t('Unbekannte Wiederholung.'));
        }
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($time), $m) !== 1) {
            throw new InvalidArgumentException(t('Bitte eine Uhrzeit wie 06:30 angeben.'));
        }
        $wake = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        $stmt = $this->pdo->prepare('SELECT id FROM extensions WHERE id = ? AND enabled = 1');
        $stmt->execute([$extensionId]);
        if ($stmt->fetchColumn() === false) {
            throw new InvalidArgumentException(t('Diese Nebenstelle gibt es nicht.'));
        }
        $date = trim($date);
        if ($date !== '') {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $wake, $now->getTimezone());
            if ($day === false || $day->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException(t('Ungültiges Datum.'));
            }
            if ($repeat === 'weekdays' && (int) $day->format('N') >= 6) {
                $day = self::next($wake, 'weekdays', $day);
            }
            if ($day <= $now) {
                throw new InvalidArgumentException(t('Der Zeitpunkt liegt in der Vergangenheit.'));
            }
            $due = $day;
        } else {
            $due = self::next($wake, $repeat, $now);
        }
        $note = mb_substr(trim(str_replace(["\r", "\n"], ' ', $note)), 0, 255);
        $this->pdo->prepare(
            'INSERT INTO wakeup_calls (extension_id, wake_time, repeat_mode, due_at, note, created_by)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        )->execute([$extensionId, $wake . ':00', $repeat, self::sql($due), $note, $userId]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Nächster Termin mit Uhrzeit $time (H:i) echt nach $after.
     */
    public static function next(string $time, string $repeat, DateTimeImmutable $after): DateTimeImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));
        $candidate = $after->setTime($hour, $minute);
        if ($candidate <= $after) {
            $candidate = $candidate->modify('+1 day');
        }
        while ($repeat === 'weekdays' && (int) $candidate->format('N') >= 6) {
            $candidate = $candidate->modify('+1 day');
        }

        return $candidate;
    }

    /**
     * Stornieren: einmalige und wiederholte Weckrufe gleichermaßen.
     */
    public function cancel(int $id): bool
    {
        $row = $this->find($id);
        if ($row === null || !in_array($row['status'], ['scheduled', 'calling'], true)) {
            return false;
        }
        $this->pdo->prepare("UPDATE wakeup_calls SET status = 'cancelled' WHERE id = ?")->execute([$id]);
        $this->forgetResult($id);

        return true;
    }

    /**
     * Erledigte Einträge aus der Liste nehmen (verpasste bleiben sonst stehen, bis jemand sie sieht).
     */
    public function dismiss(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM wakeup_calls WHERE id = ? AND status IN ('done', 'cancelled')");
        $stmt->execute([$id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM wakeup_calls WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Für die Empfangsansicht: offene Weckrufe und Ergebnisse der letzten 24 Stunden.
     *
     * @return list<array<string, mixed>>
     */
    public function overview(DateTimeImmutable $now): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT w.*, x.number, x.display_name, u.display_name AS user_name, u.first_name, u.last_name'
            . ' FROM wakeup_calls w JOIN extensions x ON x.id = w.extension_id'
            . ' LEFT JOIN users u ON u.id = x.user_id'
            . " WHERE w.status IN ('scheduled', 'calling')"
            . "    OR (w.status = 'done' AND w.result_at >= ?)"
            . ' ORDER BY w.status = \'done\', w.due_at, x.number',
        );
        $stmt->execute([self::sql($now->modify('-24 hours'))]);
        $labels = self::repeatLabels();
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $name = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
            if ($name === '') {
                $name = (string) ($row['user_name'] ?: $row['display_name']);
            }
            $out[] = [
                'id' => (int) $row['id'],
                'extension_id' => (int) $row['extension_id'],
                'number' => (string) $row['number'],
                'name' => $name,
                'time' => substr((string) $row['wake_time'], 0, 5),
                'due_at' => (string) $row['due_at'],
                'repeat' => (string) $row['repeat_mode'],
                'repeat_label' => $labels[$row['repeat_mode']] ?? '',
                'status' => (string) $row['status'],
                'attempts' => (int) $row['attempts'],
                'snoozes' => (int) $row['snoozes'],
                'result' => $row['result'] === null ? null : (string) $row['result'],
                'result_at' => $row['result_at'] === null ? null : (string) $row['result_at'],
                'note' => (string) $row['note'],
            ];
        }

        return $out;
    }

    /**
     * Ein Durchlauf: Ergebnisse einsammeln, dann fällige Weckrufe anrufen.
     *
     * @return array{called: int, confirmed: int, snoozed: int, retried: int, missed: int}
     */
    public function run(DateTimeImmutable $now, WakeupSettings $settings): array
    {
        $stats = ['called' => 0, 'confirmed' => 0, 'snoozed' => 0, 'retried' => 0, 'missed' => 0];

        foreach ($this->rows("SELECT * FROM wakeup_calls WHERE status = 'calling'") as $row) {
            $id = (int) $row['id'];
            $result = $this->readResult($id);
            if ($result === 'confirmed') {
                $this->finish($row, 'confirmed', $now);
                $stats['confirmed']++;
                continue;
            }
            if ($result === 'snooze') {
                $this->pdo->prepare(
                    "UPDATE wakeup_calls SET status = 'scheduled', due_at = ?, attempts = 0,"
                    . ' snoozes = snoozes + 1 WHERE id = ?',
                )->execute([self::sql($now->modify('+' . $settings->snoozeMinutes . ' minutes')), $id]);
                $this->forgetResult($id);
                $stats['snoozed']++;
                continue;
            }
            $started = new DateTimeImmutable((string) $row['last_attempt_at'], $now->getTimezone());
            $deadline = $started->modify('+' . ($settings->ringSeconds + self::ANSWER_GRACE_SECONDS) . ' seconds');
            if ($now < $deadline) {
                continue; // klingelt noch oder die Ansage läuft
            }
            $this->forgetResult($id);
            if ((int) $row['attempts'] < $settings->attempts) {
                $this->pdo->prepare("UPDATE wakeup_calls SET status = 'scheduled', due_at = ? WHERE id = ?")
                    ->execute([self::sql($started->modify('+' . $settings->retryMinutes . ' minutes')), $id]);
                $stats['retried']++;
            } else {
                $this->finish($row, 'missed', $now);
                $stats['missed']++;
            }
        }

        $due = $this->rows(
            "SELECT w.*, x.number FROM wakeup_calls w JOIN extensions x ON x.id = w.extension_id"
            . " WHERE w.status = 'scheduled' AND w.due_at <= ? ORDER BY w.due_at",
            [self::sql($now)],
        );
        foreach ($due as $row) {
            $id = (int) $row['id'];
            $dueAt = new DateTimeImmutable((string) $row['due_at'], $now->getTimezone());
            if ($dueAt < $now->modify('-' . self::LATE_MINUTES . ' minutes')) {
                $this->finish($row, 'missed', $now, t('zu spät, nicht mehr angerufen'));
                $stats['missed']++;
                continue;
            }
            $this->forgetResult($id);
            try {
                $this->engine->originate(
                    'Local/' . preg_replace('/\D/', '', (string) $row['number']) . '@tx9-wakeup-ring/n',
                    'tx9-wakeup',
                    's',
                    sprintf('"%s" <%s>', t('Weckruf'), 'wakeup'),
                    $settings->ringSeconds,
                    ['TX9_WAKEUP' => (string) $id],
                );
            } catch (Throwable $e) {
                // Asterisk nicht erreichbar: zählt als Versuch, damit es nicht endlos klemmt
                $this->events?->record(Severity::Warning, 'wakeup', 'TX9-8002', sprintf(
                    'Weckruf für %s konnte nicht gestartet werden: %s',
                    (string) $row['number'],
                    $e->getMessage(),
                ));
            }
            $this->pdo->prepare(
                "UPDATE wakeup_calls SET status = 'calling', attempts = attempts + 1, last_attempt_at = ? WHERE id = ?",
            )->execute([self::sql($now), $id]);
            $stats['called']++;
        }

        return $stats;
    }

    /**
     * Termin abschließen; wiederholte Weckrufe bekommen gleich den nächsten.
     *
     * @param array<string, mixed> $row
     */
    private function finish(array $row, string $result, DateTimeImmutable $now, string $reason = ''): void
    {
        $id = (int) $row['id'];
        $this->forgetResult($id);
        if ($row['repeat_mode'] === 'once') {
            $this->pdo->prepare(
                "UPDATE wakeup_calls SET status = 'done', result = ?, result_at = ? WHERE id = ?",
            )->execute([$result, self::sql($now), $id]);
        } else {
            $next = self::next(substr((string) $row['wake_time'], 0, 5), (string) $row['repeat_mode'], $now);
            $this->pdo->prepare(
                "UPDATE wakeup_calls SET status = 'scheduled', due_at = ?, attempts = 0, snoozes = 0,"
                . ' result = ?, result_at = ? WHERE id = ?',
            )->execute([self::sql($next), $result, self::sql($now), $id]);
        }
        if ($result === 'missed') {
            $number = (string) ($row['number'] ?? '');
            if ($number === '') {
                $stmt = $this->pdo->prepare('SELECT number FROM extensions WHERE id = ?');
                $stmt->execute([(int) $row['extension_id']]);
                $number = (string) $stmt->fetchColumn();
            }
            $this->events?->record(Severity::Warning, 'wakeup', 'TX9-8001', sprintf(
                'Weckruf %s für Nebenstelle %s nicht bestätigt%s.',
                substr((string) $row['wake_time'], 0, 5),
                $number,
                $reason === '' ? '' : ' (' . $reason . ')',
            ));
        }
    }

    private function readResult(int $id): ?string
    {
        try {
            return $this->engine->databaseGet(self::DB_FAMILY, (string) $id);
        } catch (Throwable) {
            return null;
        }
    }

    private function forgetResult(int $id): void
    {
        try {
            $this->engine->databaseDelete(self::DB_FAMILY, (string) $id);
        } catch (Throwable) {
            // Asterisk nicht verbunden: dann gibt es auch keinen Eintrag
        }
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    private static function sql(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d H:i:s');
    }
}
