<?php

declare(strict_types=1);

namespace Cenx\Reports;

use DateTimeImmutable;
use PDO;

/**
 * Abfragen auf die Gesprächsdatensätze (cdr) für Anrufliste, Berichte und
 * Aufzeichnungen (F-REP-01 bis F-REP-03, F-CC-01).
 */
final class CallRecords
{
    /** Richtung aus den Kanälen: Trunk als Anrufer = eingehend, Trunk als Ziel = ausgehend. */
    public const DIRECTION_SQL = "CASE WHEN channel LIKE 'PJSIP/cenx-trunk-%' THEN 'in'"
        . " WHEN dstchannel LIKE 'PJSIP/cenx-trunk-%' THEN 'out' ELSE 'internal' END";

    public const DISPOSITIONS = ['ANSWERED', 'NO ANSWER', 'BUSY', 'FAILED', 'CONGESTION'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{from: string, to: string, q: string, direction: string, disposition: string} $filter
     * @return array{0: string, 1: list<string|int>}
     */
    public static function where(array $filter, bool $recordingsOnly = false): array
    {
        $where = ['calldate >= ?', 'calldate < ?'];
        $params = [
            $filter['from'] . ' 00:00:00',
            (new DateTimeImmutable($filter['to']))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
        ];
        if ($filter['q'] !== '') {
            $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
            $where[] = '(src LIKE ? OR dst LIKE ? OR clid LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (in_array($filter['direction'], ['in', 'out', 'internal'], true)) {
            $where[] = self::DIRECTION_SQL . ' = ?';
            $params[] = $filter['direction'];
        }
        if (in_array($filter['disposition'], self::DISPOSITIONS, true)) {
            $where[] = 'disposition = ?';
            $params[] = $filter['disposition'];
        }
        if ($recordingsOnly) {
            $where[] = "userfield LIKE 'rec:%'";
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * Filter aus der Anfrage, mit Vorgaben (letzte 7 Tage).
     *
     * @param callable(string): string $query
     * @return array{from: string, to: string, q: string, direction: string, disposition: string}
     */
    public static function filter(callable $query, int $defaultDays = 7): array
    {
        $date = static function (string $value, string $default): string {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $d === false ? $default : $d->format('Y-m-d');
        };
        $to = $date($query('to'), date('Y-m-d'));
        $from = $date($query('from'), date('Y-m-d', strtotime("-{$defaultDays} days") ?: time()));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from,
            'to' => $to,
            'q' => mb_substr(trim($query('q')), 0, 64),
            'direction' => $query('direction'),
            'disposition' => $query('disposition'),
        ];
    }

    /**
     * @param array{from: string, to: string, q: string, direction: string, disposition: string} $filter
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function search(array $filter, int $page = 1, int $perPage = 50, bool $recordingsOnly = false): array
    {
        [$where, $params] = self::where($filter, $recordingsOnly);
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM cdr WHERE {$where}");
        $count->execute($params);
        $offset = max(0, ($page - 1) * $perPage);
        $stmt = $this->pdo->prepare(
            'SELECT id, calldate, clid, src, dst, dcontext, channel, dstchannel, duration, billsec, disposition, '
                . 'userfield, '
            . self::DIRECTION_SQL . " AS direction FROM cdr WHERE {$where} ORDER BY calldate DESC, id DESC"
            . ' LIMIT ' . (int) $perPage . ' OFFSET ' . $offset,
        );
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * @param array{from: string, to: string, q: string, direction: string, disposition: string} $filter
     * @return \Generator<array<string, mixed>>
     */
    public function export(array $filter): \Generator
    {
        [$where, $params] = self::where($filter);
        $stmt = $this->pdo->prepare(
            'SELECT calldate, clid, src, dst, duration, billsec, disposition, ' . self::DIRECTION_SQL . " AS direction"
            . " FROM cdr WHERE {$where} ORDER BY calldate DESC, id DESC LIMIT 100000",
        );
        $stmt->execute($params);
        while (($row = $stmt->fetch()) !== false) {
            yield $row;
        }
    }

    /**
     * Kennzahlen für Berichte (F-REP-03).
     *
     * @param array{from: string, to: string, q: string, direction: string, disposition: string} $filter
     * @return array<string, mixed>
     */
    public function report(array $filter): array
    {
        $filter['q'] = '';
        $filter['direction'] = '';
        $filter['disposition'] = '';
        [$where, $params] = self::where($filter);
        $dir = self::DIRECTION_SQL;

        $totals = $this->pdo->prepare(
            "SELECT {$dir} AS direction, COUNT(*) AS calls, SUM(disposition = 'ANSWERED') AS answered,"
            . " SUM(billsec) AS talk FROM cdr WHERE {$where} GROUP BY direction",
        );
        $totals->execute($params);
        $byDirection = ['in' => null, 'out' => null, 'internal' => null];
        foreach ($totals->fetchAll() as $row) {
            $byDirection[$row['direction']] = [
                'calls' => (int) $row['calls'],
                'answered' => (int) $row['answered'],
                'talk' => (int) $row['talk'],
            ];
        }

        $daily = $this->pdo->prepare(
            "SELECT DATE(calldate) AS day, COUNT(*) AS calls, SUM({$dir} = 'in' AND disposition <> 'ANSWERED') AS "
                . "missed"
            . " FROM cdr WHERE {$where} GROUP BY day ORDER BY day",
        );
        $daily->execute($params);

        $hourly = $this->pdo->prepare(
            "SELECT HOUR(calldate) AS hour, COUNT(*) AS calls FROM cdr WHERE {$where} GROUP BY hour ORDER BY hour",
        );
        $hourly->execute($params);
        $hours = array_fill(0, 24, 0);
        foreach ($hourly->fetchAll() as $row) {
            $hours[(int) $row['hour']] = (int) $row['calls'];
        }

        $extensions = $this->pdo->prepare(
            'SELECT e.number, e.display_name,'
            . ' SUM(c.src = e.number) AS outgoing,'
            . ' SUM(c.dst = e.number) AS incoming,'
            . " SUM(c.dst = e.number AND c.disposition <> 'ANSWERED') AS missed,"
            . ' SUM(c.billsec) AS talk'
            . " FROM extensions e JOIN cdr c ON (c.src = e.number OR c.dst = e.number) AND {$where}"
            . ' GROUP BY e.id, e.number, e.display_name ORDER BY e.number',
        );
        $extensions->execute($params);

        $queues = $this->pdo->prepare(
            "SELECT q.name, q.number, COUNT(c.id) AS calls, SUM(c.disposition = 'ANSWERED' AND c.lastapp = 'Queue' "
                . "AND c.dstchannel <> '') AS answered,"
            . ' AVG(c.duration - c.billsec) AS avg_wait'
            . " FROM queues q JOIN cdr c ON c.dcontext = CONCAT('cenx-queue-', q.id) AND {$where}"
            . ' GROUP BY q.id, q.name, q.number ORDER BY q.name',
        );
        $queues->execute($params);

        $missed = $this->pdo->prepare(
            "SELECT calldate, src, clid, dst FROM cdr WHERE {$where} AND {$dir} = 'in' AND disposition <> 'ANSWERED'"
            . ' ORDER BY calldate DESC LIMIT 20',
        );
        $missed->execute($params);

        return [
            'directions' => $byDirection,
            'daily' => $daily->fetchAll(),
            'hours' => $hours,
            'extensions' => $extensions->fetchAll(),
            'queues' => $queues->fetchAll(),
            'missed' => $missed->fetchAll(),
        ];
    }

    /**
     * Datensatz einer Aufzeichnung.
     *
     * @return array<string, mixed>|null
     */
    public function recording(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM cdr WHERE id = ? AND userfield LIKE 'rec:%'");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $file = substr((string) $row['userfield'], 4);
        if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9.]{1,40}\.wav$/', $file)) {
            return null;
        }
        $row['file'] = $file;

        return $row;
    }

    public function forgetRecording(string $file): void
    {
        $this->pdo->prepare("UPDATE cdr SET userfield = '' WHERE userfield = ?")->execute(['rec:' . $file]);
    }

    /**
     * Rufnummer kürzen (NF-DS: letzte drei Ziffern ausblenden).
     */
    public static function mask(string $number, bool $mask): string
    {
        if (!$mask || strlen($number) <= 5 || !preg_match('/^\+?[0-9]+$/', $number)) {
            return $number;
        }

        return substr($number, 0, -3) . 'xxx';
    }
}
