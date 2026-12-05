<?php

declare(strict_types=1);

namespace Cenx\Mesh;

/**
 * Wegewahl im Knotenverbund (M-KNO-05, M-KNO-06): Pfadvektor wie bei BGP.
 *
 * Jeder Knoten meldet seinen Nachbarn die Wege, die er selbst benutzt, mit dem
 * vollständigen Pfad. Ein Empfänger verwirft jeden Weg, in dessen Pfad er
 * selbst vorkommt (Schleifenschutz), und nimmt je Ziel den günstigsten:
 * Summe der Verbindungskosten, bei Gleichstand weniger Sprünge, dann die
 * kleinere Kennung des nächsten Knotens (damit alle Knoten gleich entscheiden).
 * Ein Knoten, für den kein Weg mehr gemeldet wird, ist nicht erreichbar.
 */
final class RouteTable
{
    public const MAX_HOPS = 8;

    /**
     * @param array<string, array{cost: int, routes: list<array<string, mixed>>}> $neighbors
     *        erreichbare Nachbarn mit Kosten der Verbindung und ihrer letzten Routing-Meldung
     * @return array<string, array{via: string, path: list<string>, cost: int, hops: int, info: array<string, mixed>}>
     */
    public static function compute(string $self, array $neighbors): array
    {
        $best = [];
        ksort($neighbors);
        foreach ($neighbors as $neighbor => $data) {
            $neighbor = (string) $neighbor;
            if ($neighbor === $self) {
                continue;
            }
            foreach ($data['routes'] as $route) {
                $node = (string) ($route['node'] ?? '');
                $tail = array_values(array_map('strval', is_array($route['path'] ?? null) ? $route['path'] : []));
                if ($node === '' || $node === $self || !MeshSettings::validNodeId($node)) {
                    continue;
                }
                // Der Nachbar meldet sich selbst mit leerem Pfad, alle anderen Ziele mit dem Pfad dorthin
                if ($node === $neighbor ? $tail !== [] : end($tail) !== $node) {
                    continue;
                }
                $path = array_merge([$neighbor], $tail);
                if (
                    in_array($self, $path, true) || count($path) > self::MAX_HOPS
                    || count(array_unique($path)) !== count($path)
                ) {
                    continue;
                }
                $cost = max(1, (int) $data['cost']) + max(0, (int) ($route['cost'] ?? 0));
                $candidate = [
                    'via' => $neighbor,
                    'path' => $path,
                    'cost' => $cost,
                    'hops' => count($path),
                    'info' => is_array($route['info'] ?? null) ? $route['info'] : [],
                ];
                if (!isset($best[$node]) || self::better($candidate, $best[$node])) {
                    $best[$node] = $candidate;
                }
            }
        }
        ksort($best);

        return $best;
    }

    /**
     * Routing-Meldung: der Knoten selbst und alle Ziele, die er erreicht.
     *
     * @param array<string, mixed> $selfInfo
     * @param array<string, array{via: string, path: list<string>, cost: int, hops: int,
     *                            info: array<string, mixed>}> $table
     * @return list<array<string, mixed>>
     */
    public static function advertise(string $self, array $selfInfo, array $table): array
    {
        $routes = [['node' => $self, 'path' => [], 'cost' => 0, 'hops' => 0, 'info' => $selfInfo]];
        foreach ($table as $node => $route) {
            $routes[] = [
                'node' => (string) $node,
                'path' => $route['path'],
                'cost' => $route['cost'],
                'hops' => $route['hops'],
                'info' => $route['info'],
            ];
        }

        return $routes;
    }

    /**
     * @param array{via: string, cost: int, hops: int} $a
     * @param array{via: string, cost: int, hops: int} $b
     */
    private static function better(array $a, array $b): bool
    {
        return [$a['cost'], $a['hops'], $a['via']] < [$b['cost'], $b['hops'], $b['via']];
    }
}
