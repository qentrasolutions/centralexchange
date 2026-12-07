<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Auth\Role;
use Tx9\Auth\UserRepository;
use Tx9\Dashboard\HealthMonitor;
use Tx9\Dashboard\SystemMetrics;
use Tx9\Http\ArraySession;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Kernel;
use Tx9\Mesh\MeshSettings;

/**
 * Dashboard: Telefone, die angemeldet, aber nicht erreichbar sind, und Zustand
 * der Knoten im Knotenverbund, jeweils mit Verlauf.
 */
final class DashboardHealthTest extends DatabaseTestCase
{
    private FakeEngine $engine;
    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['health_samples', 'health_unreachable', 'mesh_node_samples', 'mesh_nodes', 'mesh_guests'] as $table) {
            $this->pdo()->exec("DELETE FROM {$table}");
        }
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'mesh\\_%'");
        $this->engine = new FakeEngine();
        $this->now = (int) strtotime('2026-12-07 10:07:00 UTC');

        $this->pdo()->exec(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES'
                . " ('100', 'Empfang', 'e100', 'x'), ('101', 'Buchhaltung', 'e101', 'x'), ('102', 'Lager', 'e102', 'x')",
        );
        $this->pdo()->exec(
            "INSERT INTO phones (mac, vendor, model, extension_id) SELECT '001565aabbcc', 'yealink', 'T54W', id"
                . " FROM extensions WHERE number = '101'",
        );
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'mesh\\_%'");
        parent::tearDown();
    }

    public function testCountsRegisteredButUnreachableDevices(): void
    {
        $this->engine->contacts = [
            $this->contact('e100', 'Reachable'),
            $this->contact('e100-web', 'Unknown'),
            $this->contact('e101', 'Unreachable', '192.0.2.10:5060'),
            // Zwei Kontakte: einer antwortet, also erreichbar
            $this->contact('e102', 'Unreachable'),
            $this->contact('e102', 'Reachable'),
            // Trunk und fremde Endpunkte zählen nicht
            $this->contact('trunk-1', 'Unreachable'),
        ];

        $phones = $this->monitor()->snapshot([], true)['phones'];

        self::assertSame(4, $phones['registered']);
        self::assertSame(2, $phones['reachable']);
        self::assertSame(1, $phones['unknown']);
        self::assertSame(1, $phones['unreachable']);
        self::assertCount(1, $phones['devices']);
        self::assertSame('101', $phones['devices'][0]['number']);
        self::assertSame('phone', $phones['devices'][0]['kind']);
        self::assertSame('Yealink T54W', $phones['devices'][0]['label']);
        self::assertSame('192.0.2.10:5060', $phones['devices'][0]['address']);
        self::assertSame('2026-12-07T10:07:00Z', $phones['devices'][0]['since']);

        // Verlauf: 48 halbe Stunden, die laufende enthält die Probe
        self::assertCount(48, $phones['history']);
        self::assertSame('2026-12-07T10:00:00Z', $phones['history'][47]['start']);
        self::assertSame(1, $phones['history'][47]['unreachable']);
        self::assertSame(4, $phones['history'][47]['registered']);
        self::assertNull($phones['history'][0]['unreachable']);
    }

    public function testRemembersSinceWhenADeviceIsUnreachable(): void
    {
        $this->engine->contacts = [$this->contact('e101', 'Unreachable')];
        $this->monitor()->sample([], true);
        $this->now += 600;
        $phones = $this->monitor()->snapshot([], true)['phones'];
        self::assertSame('2026-12-07T10:07:00Z', $phones['devices'][0]['since']);
        // Höchstwert der halben Stunde bleibt, auch wenn es wieder antwortet
        $this->engine->contacts = [$this->contact('e101', 'Reachable')];
        $this->now += 60;
        $phones = $this->monitor()->snapshot([], true)['phones'];
        self::assertSame([], $phones['devices']);
        self::assertSame(1, $phones['history'][47]['unreachable']);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM health_unreachable')->fetchColumn());
    }

    public function testMobileDevicesAndWebclientAreNamed(): void
    {
        $this->pdo()->exec(
            "INSERT INTO users (username, email, display_name, password_hash, role) VALUES ('u', 'u@example.at', 'U', 'x', 'user')",
        );
        $this->pdo()->exec(
            "INSERT INTO mobile_devices (user_id, extension_id, label, sip_secret) SELECT u.id, e.id, 'Pixel 8', 's'"
                . " FROM users u, extensions e WHERE u.username = 'u' AND e.number = '100'",
        );
        $deviceId = (int) $this->pdo()->query('SELECT MAX(id) FROM mobile_devices')->fetchColumn();
        $this->engine->contacts = [
            $this->contact('e100-m' . $deviceId, 'Unreachable'),
            $this->contact('e100-web', 'Unreachable'),
        ];

        $devices = $this->monitor()->snapshot([], true)['phones']['devices'];

        self::assertSame(['mobile', 'web'], array_column($devices, 'kind'));
        self::assertSame('Pixel 8', $devices[0]['label']);
    }

    public function testWithoutEngineNothingIsRecorded(): void
    {
        $phones = $this->monitor()->snapshot([], false)['phones'];

        self::assertFalse($phones['connected']);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM health_samples')->fetchColumn());
    }

    public function testNodeStates(): void
    {
        $settings = $this->meshSettings();
        $seen = gmdate('Y-m-d H:i:s', $this->now - 20);
        $old = gmdate('Y-m-d H:i:s', $this->now - 7200);
        $this->pdo()->exec(
            'INSERT INTO mesh_nodes (node_id, name, reachable, direct, via, hops, rtt_ms, loss_pct, last_seen) VALUES'
                . " ('wien', 'Wien', 1, 1, 'wien', 1, 12, 0, '{$seen}'),"
                . " ('linz', 'Linz', 1, 1, 'linz', 1, 40, 30, '{$seen}'),"
                . " ('salzburg', 'Salzburg', 1, 0, 'wien', 2, NULL, 0, '{$seen}'),"
                . " ('bregenz', 'Bregenz', 0, 0, NULL, 0, 90, 100, '{$old}')",
        );

        $nodes = $this->monitor()->snapshot($settings, true)['nodes'];

        self::assertTrue($nodes['enabled']);
        self::assertTrue($nodes['self']['running']);
        self::assertSame(['online' => 2, 'degraded' => 1, 'offline' => 1], $nodes['counts']);
        self::assertSame(['bregenz', 'linz', 'salzburg', 'wien'], array_column($nodes['list'], 'id'));
        self::assertSame(['offline', 'degraded', 'online', 'online'], array_column($nodes['list'], 'state'));
        self::assertNull($nodes['list'][0]['rtt_ms'], 'Laufzeit nur für direkte Nachbarn');
        self::assertSame('wien', $nodes['list'][2]['via']);
        self::assertSame('offline', $nodes['list'][0]['history'][47]);
        self::assertNull($nodes['list'][0]['history'][46]);

        // Schlechtester Zustand der halben Stunde bleibt stehen
        $this->pdo()->exec("UPDATE mesh_nodes SET reachable = 1, direct = 1, loss_pct = 0 WHERE node_id = 'bregenz'");
        $this->now += 60;
        $nodes = $this->monitor()->snapshot($settings, true)['nodes'];
        $bregenz = array_column($nodes['list'], null, 'id')['bregenz'];
        self::assertSame('online', $bregenz['state']);
        self::assertSame('offline', $bregenz['history'][47]);
    }

    public function testStoppedMeshServiceMakesNodesUnknown(): void
    {
        $settings = $this->meshSettings();
        $settings['mesh_last_tick'] = gmdate('Y-m-d H:i:s', $this->now - 600);
        $this->pdo()->exec("INSERT INTO mesh_nodes (node_id, reachable) VALUES ('wien', 1)");

        $nodes = $this->monitor()->snapshot($settings, true)['nodes'];

        self::assertFalse($nodes['self']['running']);
        self::assertSame('unknown', $nodes['list'][0]['state']);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM mesh_node_samples')->fetchColumn());
    }

    public function testDashboardShowsBothTilesAndApiDeliversThem(): void
    {
        (new UserRepository($this->pdo()))->create('admin', 'admin@example.at', 'Anna', 'geheim-123', Role::SystemAdmin);
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        foreach ($this->meshSettings() as $name => $value) {
            $this->pdo()->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
        }
        $this->pdo()->exec("REPLACE INTO settings (name, value) VALUES ('mesh_last_tick', UTC_TIMESTAMP())");
        $this->pdo()->exec("INSERT INTO mesh_nodes (node_id, name, reachable, direct, rtt_ms) VALUES ('wien', 'Wien <A>', 1, 1, 8)");
        $this->engine->contacts = [$this->contact('e101', 'Unreachable')];
        $session = new ArraySession();
        $kernel = new Kernel(['app_key' => self::APP_KEY], $this->pdo(), $session, $this->engine, new SystemMetrics());
        $kernel->handle(new Request('GET', '/login'));
        $kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($session))->token(), 'login' => 'admin', 'password' => 'geheim-123',
        ]));

        $page = $kernel->handle(new Request('GET', '/'))->body;
        self::assertStringContainsString('Telefone: angemeldet, aber nicht erreichbar', $page);
        self::assertStringContainsString('Buchhaltung', $page);
        self::assertStringContainsString('Wien &lt;A&gt;', $page);
        self::assertStringContainsString('8 ms', $page);

        $api = $kernel->handle(new Request('GET', '/api/dashboard'));
        self::assertInstanceOf(Response::class, $api);
        $data = json_decode($api->body, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $data['snapshot']['health']['phones']['unreachable']);
        self::assertStringContainsString('Buchhaltung', $data['widgets']['phones']);
        self::assertStringContainsString('Wien &lt;A&gt;', $data['widgets']['nodes']);
    }

    private function monitor(): HealthMonitor
    {
        return new HealthMonitor($this->pdo(), $this->engine, fn (): int => $this->now);
    }

    /**
     * @return array<string, string>
     */
    private function meshSettings(): array
    {
        return [
            'mesh_enabled' => '1',
            'mesh_node_id' => 'graz',
            'mesh_node_name' => 'Graz',
            'mesh_address' => '198.51.100.1',
            'mesh_key' => base64_encode(str_repeat('k', 32)),
            'mesh_last_tick' => gmdate('Y-m-d H:i:s', $this->now - 5),
        ];
    }

    /**
     * @return array{endpoint: string, uri: string, address: string, user_agent: string, status: string, rtt_ms: int|null}
     */
    private function contact(string $endpoint, string $status, string $address = '198.51.100.7:5060'): array
    {
        return [
            'endpoint' => $endpoint,
            'uri' => 'sip:' . $endpoint . '@' . $address,
            'address' => $address,
            'user_agent' => 'Test',
            'status' => $status,
            'rtt_ms' => null,
        ];
    }
}
