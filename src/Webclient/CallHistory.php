<?php

declare(strict_types=1);

namespace Cenx\Webclient;

use PDO;

/**
 * Anrufliste einer Person im Webclient (F-WC-15).
 *
 * Grundlage ist die Tabelle cdr. Ein Anruf erzeugt dort oft mehrere Zeilen
 * (Telefon und Browser klingeln parallel, Warteschlangen, Weiterleitungen);
 * zusammengefasst wird nach linkedid. Zeiten sind Serverzeit wie in cdr.
 */
final class CallHistory
{
    public const FILTERS = ['all', 'missed', 'in', 'out'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param string $endpoint Endpunktname des Tischtelefons (der Browser hängt -web an)
     * @return list<array{id: string, time: string, direction: string, number: string, name: string,
     *     answered: bool, missed: bool, duration: int}>
     */
    public function forExtension(string $number, string $endpoint, string $filter = 'all', int $limit = 100): array
    {
        $like = 'PJSIP/' . addcslashes($endpoint, '%_\\') . '-%';
        $stmt = $this->pdo->prepare(
            'SELECT calldate, clid, src, dst, channel, dstchannel, billsec, disposition, uniqueid, linkedid'
            . ' FROM cdr WHERE (channel LIKE ? OR dstchannel LIKE ? OR (dst = ? AND channel NOT LIKE ?))'
            . ' ORDER BY calldate DESC, id DESC LIMIT ' . max(1, min(2000, $limit * 6)),
        );
        $stmt->execute([$like, $like, $number, $like]);

        $calls = [];
        foreach ($stmt->fetchAll() as $row) {
            $key = (string) ($row['linkedid'] !== '' ? $row['linkedid'] : $row['uniqueid']);
            $mineOut = self::matches((string) $row['channel'], $endpoint);
            $mineIn = self::matches((string) $row['dstchannel'], $endpoint) || (string) $row['dst'] === $number;
            $call = $calls[$key] ?? [
                'id' => $key,
                'time' => (string) $row['calldate'],
                'direction' => 'in',
                'number' => '',
                'name' => '',
                'answered' => false,
                'missed' => false,
                'duration' => 0,
            ];
            $call['time'] = min($call['time'], (string) $row['calldate']);
            if ($mineOut) {
                $call['direction'] = 'out';
                $call['number'] = (string) $row['dst'];
                $call['name'] = '';
            } elseif ($call['direction'] === 'in' && $call['number'] === '') {
                $call['number'] = (string) $row['src'];
                $call['name'] = self::nameFromClid((string) $row['clid'], (string) $row['src']);
            }
            $answeredHere = $mineOut || self::matches((string) $row['dstchannel'], $endpoint);
            if ($row['disposition'] === 'ANSWERED' && $answeredHere) {
                $call['answered'] = true;
                $call['duration'] = max($call['duration'], (int) $row['billsec']);
            }
            if (!$mineOut && !$mineIn) {
                continue;
            }
            $calls[$key] = $call;
        }

        $result = [];
        foreach ($calls as $call) {
            $call['missed'] = $call['direction'] === 'in' && !$call['answered'];
            $keep = match ($filter) {
                'missed' => $call['missed'],
                'in' => $call['direction'] === 'in',
                'out' => $call['direction'] === 'out',
                default => true,
            };
            if ($keep) {
                $result[] = $call;
            }
            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    /**
     * Verpasste Anrufe seit dem letzten Öffnen der Anrufliste (Zähler in der Navigation).
     */
    public function missedSince(string $number, string $endpoint, ?string $since): int
    {
        $count = 0;
        foreach ($this->forExtension($number, $endpoint, 'missed', 99) as $call) {
            if ($since !== null && $call['time'] <= $since) {
                break;
            }
            $count++;
        }

        return $count;
    }

    private static function matches(string $channel, string $endpoint): bool
    {
        return str_starts_with($channel, 'PJSIP/' . $endpoint . '-');
    }

    private static function nameFromClid(string $clid, string $number): string
    {
        if (preg_match('/^"?(.*?)"?\s*<[^>]*>$/', $clid, $m) === 1) {
            $name = trim($m[1]);

            return $name === $number ? '' : $name;
        }

        return '';
    }
}
