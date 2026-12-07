<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Auth\Role;
use Tx9\Auth\UserRepository;
use Tx9\Dashboard\DashboardLayout;
use Tx9\Dashboard\HealthMonitor;
use Tx9\Dashboard\SystemMetrics;
use Tx9\Http\ArraySession;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Kernel;

/**
 * Dashboard anpassen: Kacheln je Konto anordnen, ein-/ausblenden, Breite,
 * Zurücksetzen, und die optionale Kachel „Verschlüsselung (TLS)“.
 */
final class DashboardLayoutWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $tlsDir;
    private int $adminId = 0;
    private int $secondAdminId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $this->adminId = $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $this->secondAdminId = $users->create('otto', 'otto@example.at', 'Otto', 'geheim-789', Role::SystemAdmin);
        $this->tlsDir = sys_get_temp_dir() . '/tx9-tls-' . bin2hex(random_bytes(4));
        mkdir($this->tlsDir);
        $this->engine = new FakeEngine();
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY, 'tls_dir' => $this->tlsDir],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tlsDir . '/*') ?: []);
        rmdir($this->tlsDir);
        parent::tearDown();
    }

    public function testDefaultLayoutKeepsTlsTileHidden(): void
    {
        $this->login();
        $page = $this->get('/')->body;

        self::assertSame(array_keys(DashboardLayout::TILES), $this->tileOrder($page));
        self::assertMatchesRegularExpression('/data-tile="tls"[^>]*hidden>/', $page);
        self::assertDoesNotMatchRegularExpression('/data-tile="system"[^>]*hidden>/', $page);
        self::assertStringContainsString('Dashboard anpassen', $page);
        self::assertStringContainsString('data-tile-toggle="tls">', $page);
        self::assertStringContainsString('data-tile-toggle="system" checked', $page);
        self::assertStringContainsString('class="card tile tile--half" data-tile="phones"', $page);
        // Ereignisprotokoll bleibt per #events erreichbar
        self::assertMatchesRegularExpression('/data-tile="events"[^>]*id="events"/', $page);
    }

    public function testSavesLayoutPerAccount(): void
    {
        $this->login();
        $layout = [
            ['id' => 'tls', 'visible' => true, 'size' => 'two-thirds'],
            ['id' => 'events', 'visible' => true, 'size' => 'full'],
            ['id' => 'system', 'visible' => false, 'size' => 'third'],
            // Unbekannte, doppelte und fehlerhafte Einträge fallen weg
            ['id' => 'evil', 'visible' => true, 'size' => 'full'],
            ['id' => 'tls', 'visible' => false, 'size' => 'third'],
            ['id' => 'pbx', 'visible' => true, 'size' => 'gigantic'],
            'kaputt',
        ];
        $response = $this->post('/api/dashboard/layout', ['layout' => json_encode($layout)]);
        self::assertSame(200, $response->status, $response->body);
        $saved = json_decode($response->body, true)['layout'];

        // Fehlende Kacheln (hier Schnellzugriff) hinter ihrem Standard-Vorgänger
        self::assertSame(['tls', 'quicklinks', 'events', 'system', 'pbx', 'info', 'phones', 'nodes'], array_column($saved, 'id'));
        self::assertSame(['id' => 'tls', 'visible' => true, 'size' => 'two-thirds'], $saved[0]);
        self::assertFalse($saved[3]['visible']);
        self::assertSame('third', $saved[4]['size']);

        $page = $this->get('/')->body;
        self::assertSame(array_column($saved, 'id'), $this->tileOrder($page));
        self::assertMatchesRegularExpression('/data-tile="system"[^>]*hidden>/', $page);
        self::assertStringContainsString('class="card tile tile--two-thirds" data-tile="tls"', $page);
        self::assertStringContainsString('Verschlüsselung (TLS)', $page);

        // Das andere Admin-Konto sieht weiter den Standard
        $layouts = new DashboardLayout($this->pdo());
        self::assertSame(DashboardLayout::defaults(), $layouts->forUser($this->secondAdminId));
        self::assertSame($saved, $layouts->forUser($this->adminId));
    }

    public function testResetAndInvalidInput(): void
    {
        $this->login();
        $saved = $this->post('/api/dashboard/layout', ['layout' => json_encode([['id' => 'tls', 'visible' => true]])]);
        self::assertSame(200, $saved->status, $saved->body);
        self::assertNotNull($this->storedLayout());

        self::assertSame(422, $this->post('/api/dashboard/layout', ['layout' => '{"id": "x"}'])->status);
        self::assertSame(422, $this->post('/api/dashboard/layout', ['layout' => 'nicht json'])->status);

        $reset = $this->post('/api/dashboard/layout', ['reset' => '1']);
        self::assertSame(DashboardLayout::defaults(), json_decode($reset->body, true)['layout']);
        self::assertNull($this->storedLayout());

        // Standard wird nicht gespeichert, damit neue Kacheln später ihre Standard-Position bekommen
        $this->post('/api/dashboard/layout', ['layout' => json_encode(DashboardLayout::defaults())]);
        self::assertNull($this->storedLayout());

        // Ohne CSRF-Token nichts ändern
        $response = $this->kernel->handle(new Request('POST', '/api/dashboard/layout', [], ['reset' => '1']));
        self::assertSame(400, $response->status);
    }

    public function testNewTilesAppearAtTheirDefaultPosition(): void
    {
        $layout = DashboardLayout::normalize([
            ['id' => 'events', 'visible' => true, 'size' => 'full'],
            ['id' => 'system', 'visible' => true, 'size' => 'third'],
        ]);
        // Fehlende Kacheln hinter ihren Standard-Vorgänger
        self::assertSame(
            ['events', 'system', 'pbx', 'info', 'phones', 'nodes', 'tls', 'quicklinks'],
            array_column($layout, 'id'),
        );
        self::assertFalse($layout[6]['visible']);
    }

    public function testTlsTileCountsDevices(): void
    {
        $this->pdo()->exec(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret, user_id) VALUES'
                . " ('100', 'Empfang', 'e100', 'x', {$this->adminId}), ('101', 'Lager', 'e101', 'x', NULL)",
        );
        $this->pdo()->exec(
            "INSERT INTO phones (mac, vendor, model, extension_id, transport) SELECT '001565aabb01', 'yealink', 'T54W', id, 'tls'"
                . " FROM extensions WHERE number = '100'",
        );
        $this->pdo()->exec(
            "INSERT INTO phones (mac, vendor, model, extension_id, transport) SELECT '001565aabb02', 'snom', 'D785', id, 'udp'"
                . " FROM extensions WHERE number = '101'",
        );
        $this->pdo()->exec(
            'INSERT INTO mobile_devices (user_id, extension_id, label, sip_secret, enrolled_at)'
                . " SELECT {$this->adminId}, id, 'Pixel', 's', UTC_TIMESTAMP() FROM extensions WHERE number = '100'",
        );
        $mobileId = (int) $this->pdo()->lastInsertId();
        $this->engine->contacts = [
            $this->contact('e100', 'sip:e100@198.51.100.7:5061;transport=tls'),
            $this->contact('e101', 'sip:e101@198.51.100.8:5060'),
            $this->contact('e100-web', 'sip:abc@df7jal23ls0d.invalid;transport=ws'),
            $this->contact('e100-m' . $mobileId, 'sip:e100@198.51.100.9:40000;transport=TCP'),
        ];
        $this->login();

        // Ohne Zertifikat: nur der Webclient zählt als verschlüsselt eingerichtet
        $tls = $this->api()['snapshot']['health']['tls'];
        self::assertFalse($tls['certificate']);
        self::assertSame(['total' => 2, 'encrypted' => 0, 'registered' => 2, 'registered_encrypted' => 1], $tls['rows']['phone']);
        self::assertSame(['total' => 1, 'encrypted' => 0, 'registered' => 1, 'registered_encrypted' => 0], $tls['rows']['mobile']);
        self::assertSame(['total' => 1, 'encrypted' => 1, 'registered' => 1, 'registered_encrypted' => 1], $tls['rows']['web']);

        // Mit Zertifikat
        touch($this->tlsDir . '/fullchain.pem');
        touch($this->tlsDir . '/privkey.pem');
        $data = $this->api();
        $tls = $data['snapshot']['health']['tls'];
        self::assertTrue($tls['certificate']);
        self::assertSame(1, $tls['rows']['phone']['encrypted']);
        self::assertSame(1, $tls['rows']['mobile']['encrypted']);
        self::assertSame(4, $tls['total']);
        self::assertSame(3, $tls['encrypted']);
        self::assertSame(2, $tls['registered_encrypted']);
        self::assertStringContainsString('1 Tischtelefon meldet sich noch ohne TLS an.', $data['widgets']['tls']);
        self::assertStringContainsString('data-tls-encrypted="3"', $data['widgets']['tls']);
    }

    public function testSecureContactDetection(): void
    {
        self::assertTrue(HealthMonitor::secureContact('sips:100@192.0.2.1:5061'));
        self::assertTrue(HealthMonitor::secureContact('sip:100@192.0.2.1:5061;transport=TLS'));
        self::assertTrue(HealthMonitor::secureContact('sip:x@y.invalid;transport=wss;ob'));
        self::assertFalse(HealthMonitor::secureContact('sip:100@192.0.2.1:5060;transport=tcp'));
        self::assertFalse(HealthMonitor::secureContact('sip:100@192.0.2.1:5060;transport=tlsx'));
        self::assertFalse(HealthMonitor::secureContact('sip:100@192.0.2.1:5060'));
    }

    /**
     * @return array<string, mixed>
     */
    private function api(): array
    {
        return json_decode($this->get('/api/dashboard')->body, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function contact(string $endpoint, string $uri): array
    {
        return [
            'endpoint' => $endpoint, 'uri' => $uri, 'address' => '198.51.100.7:5060',
            'user_agent' => 'Test', 'status' => 'Reachable', 'rtt_ms' => 10,
        ];
    }

    private function storedLayout(): ?string
    {
        $value = $this->pdo()->query("SELECT dashboard_layout FROM users WHERE id = {$this->adminId}")->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @return list<string>
     */
    private function tileOrder(string $page): array
    {
        preg_match_all('/<section class="card tile[^"]*" data-tile="([a-z]+)"/', $page, $m);

        return $m[1];
    }

    private function login(): void
    {
        $this->get('/login');
        $response = $this->post('/login', ['login' => 'admin', 'password' => 'geheim-123']);
        self::assertSame(303, $response->status);
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path));
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data): Response
    {
        $data['_csrf'] = (new Csrf($this->session))->token();

        return $this->kernel->handle(new Request('POST', $path, [], $data, ['HTTP_ACCEPT' => 'application/json']));
    }
}
