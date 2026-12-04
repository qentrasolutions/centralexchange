<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Mesh;

use Cenx\Mesh\RouteTable;
use PHPUnit\Framework\TestCase;

/**
 * Wegewahl im Knotenverbund: Pfadvektor mit Kosten, Sprüngen und Schleifenschutz.
 */
final class RouteTableTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function info(string $ranges): array
    {
        return ['name' => '', 'ranges' => [$ranges], 'guests' => [], 'sip' => [], 'api' => ''];
    }

    /**
     * Meldung eines Knotens: er selbst und seine Wege.
     *
     * @param array<string, array{path: list<string>, cost: int}> $routes
     * @return list<array<string, mixed>>
     */
    private static function announce(string $node, string $ranges, array $routes = []): array
    {
        $out = [['node' => $node, 'path' => [], 'cost' => 0, 'hops' => 0, 'info' => self::info($ranges)]];
        foreach ($routes as $dest => $route) {
            $out[] = ['node' => $dest, 'path' => $route['path'], 'cost' => $route['cost'],
                'hops' => count($route['path']), 'info' => self::info('9')];
        }

        return $out;
    }

    public function testDirectNeighbourIsOneHop(): void
    {
        $table = RouteTable::compute('a', ['b' => ['cost' => 10, 'routes' => self::announce('b', '42')]]);

        self::assertSame(['b'], array_keys($table));
        self::assertSame('b', $table['b']['via']);
        self::assertSame(['b'], $table['b']['path']);
        self::assertSame(10, $table['b']['cost']);
        self::assertSame(1, $table['b']['hops']);
        self::assertSame(['42'], $table['b']['info']['ranges']);
    }

    public function testNodeBehindNeighbourIsReachedViaNeighbour(): void
    {
        // a — b — c: a hört c nicht direkt, b meldet c
        $table = RouteTable::compute('a', [
            'b' => ['cost' => 10, 'routes' => self::announce('b', '42', ['c' => ['path' => ['c'], 'cost' => 50]])],
        ]);

        self::assertSame('b', $table['c']['via']);
        self::assertSame(['b', 'c'], $table['c']['path']);
        self::assertSame(60, $table['c']['cost']);
        self::assertSame(2, $table['c']['hops']);
    }

    public function testRoutesThroughOwnNodeAreIgnored(): void
    {
        // b kennt c nur über a: das darf a nicht zurück übernehmen (Schleife)
        $table = RouteTable::compute('a', [
            'b' => ['cost' => 10, 'routes' => self::announce('b', '42', [
                'c' => ['path' => ['a', 'c'], 'cost' => 20],
                'a' => ['path' => ['a'], 'cost' => 10],
            ])],
        ]);

        self::assertSame(['b'], array_keys($table));
    }

    public function testCheaperPathWinsOverFewerHops(): void
    {
        // Satellit direkt (200) gegen Glasfaser über b (10 + 10)
        $table = RouteTable::compute('a', [
            'c' => ['cost' => 200, 'routes' => self::announce('c', '43')],
            'b' => ['cost' => 10, 'routes' => self::announce('b', '42', ['c' => ['path' => ['c'], 'cost' => 10]])],
        ]);

        self::assertSame('b', $table['c']['via']);
        self::assertSame(20, $table['c']['cost']);
    }

    public function testFailoverToRemainingPathWhenNeighbourDisappears(): void
    {
        $both = [
            'c' => ['cost' => 200, 'routes' => self::announce('c', '43')],
            'b' => ['cost' => 10, 'routes' => self::announce('b', '42', ['c' => ['path' => ['c'], 'cost' => 10]])],
        ];
        self::assertSame('b', RouteTable::compute('a', $both)['c']['via']);

        unset($both['b']);
        self::assertSame('c', RouteTable::compute('a', $both)['c']['via']);
    }

    public function testEqualCostIsDecidedByHopsThenNodeId(): void
    {
        $table = RouteTable::compute('a', [
            'y' => ['cost' => 10, 'routes' => self::announce('y', '45', ['z' => ['path' => ['z'], 'cost' => 10]])],
            'x' => ['cost' => 10, 'routes' => self::announce('x', '44', ['z' => ['path' => ['z'], 'cost' => 10]])],
        ]);

        self::assertSame('x', $table['z']['via']);
    }

    public function testTooLongAndMalformedPathsAreRejected(): void
    {
        $long = ['n1', 'n2', 'n3', 'n4', 'n5', 'n6', 'n7', 'n8'];
        $table = RouteTable::compute('a', [
            'b' => ['cost' => 10, 'routes' => [
                ...self::announce('b', '42'),
                ['node' => 'n8', 'path' => $long, 'cost' => 1, 'info' => []],
                ['node' => 'q', 'path' => ['r'], 'cost' => 1, 'info' => []],      // Pfad endet nicht am Ziel
                ['node' => 'b', 'path' => ['x', 'b'], 'cost' => 1, 'info' => []], // Nachbar mit Pfad
                ['node' => 'BAD!', 'path' => ['BAD!'], 'cost' => 1, 'info' => []],
            ]],
        ]);

        self::assertSame(['b'], array_keys($table));
        self::assertSame(1, $table['b']['hops']);
    }

    public function testAdvertisementStartsWithSelf(): void
    {
        $table = RouteTable::compute('a', ['b' => ['cost' => 10, 'routes' => self::announce('b', '42')]]);
        $routes = RouteTable::advertise('a', ['ranges' => ['41']], $table);

        self::assertSame('a', $routes[0]['node']);
        self::assertSame([], $routes[0]['path']);
        self::assertSame('b', $routes[1]['node']);
        self::assertSame(['b'], $routes[1]['path']);
        // Was a meldet, übernimmt b ohne Schleife: b sieht sich selbst im Pfad
        self::assertSame([], array_keys(RouteTable::compute('b', ['a' => ['cost' => 10, 'routes' => [$routes[1]]]])));
    }
}
