<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;

/**
 * Einstellungen > Firewall-Prüfung.
 */
final class FirewallCheckWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'firewall\\_%'");
        // Nicht ins Internet: ein STUN-Server, der nie antwortet
        $this->pdo()->exec("INSERT INTO settings (name, value) VALUES ('firewall_stun_servers', '127.0.0.1:9')");
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('tech', 'tech@example.at', 'Tom Technik', 'geheim-456', Role::TelephonyAdmin);

        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY, 'acme_dir' => sys_get_temp_dir() . '/cenx-missing', 'tls_dir' => '/nonexistent'],
            $this->pdo(),
            $this->session,
            new FakeEngine(),
            new SystemMetrics(),
            system: new FakeSystemRunner(),
        );
    }

    public function testPageExplainsProbe(): void
    {
        $this->login();
        $page = $this->get('/settings/firewall-check');

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Gegenstelle', $page->body);
        self::assertStringContainsString('/settings/firewall-check/probe', $page->body);
        self::assertStringContainsString('127.0.0.1:9', $page->body);
    }

    public function testRunWithoutProbeNeverClaimsSuccess(): void
    {
        $this->login();
        $page = $this->post('/settings/firewall-check/run', []);

        self::assertSame(200, $page->status, $page->body);
        self::assertStringContainsString('Keiner der STUN-Server hat geantwortet.', $page->body);
        self::assertStringContainsString('Nur mit Gegenstelle von außen prüfbar.', $page->body);
        self::assertStringNotContainsString('Firewall-Prüfung bestanden', $page->body);
        self::assertSame(
            1,
            (int) $this->pdo()->query("SELECT COUNT(*) FROM audit_log WHERE action = 'network.firewall_check'")->fetchColumn(),
        );
    }

    public function testSavingGeneratesKeyOnceAndStoresItEncrypted(): void
    {
        $this->login();
        $page = $this->post('/settings/firewall-check', [
            'probe_url' => 'http://203.0.113.50:8099',
            'probe_token' => '',
            'probe_sip_port' => '5060',
            'stun_servers' => '127.0.0.1:9',
        ]);
        self::assertSame(200, $page->status, $page->body);
        self::assertSame(1, preg_match("/CENX_PROBE_TOKEN='([0-9a-f]{48})'/", $page->body, $m));

        $stored = (string) $this->pdo()->query("SELECT value FROM settings WHERE name = 'firewall_probe_token'")->fetchColumn();
        self::assertNotSame('', $stored);
        self::assertStringNotContainsString($m[1], $stored);
        $audit = (string) $this->pdo()->query("SELECT details FROM audit_log WHERE action = 'settings.firewall_check'")->fetchColumn();
        self::assertStringNotContainsString($m[1], $audit);

        // Erneut speichern ohne Schlüssel: bleibt, und wird nicht wieder angezeigt
        $again = $this->post('/settings/firewall-check', [
            'probe_url' => 'http://203.0.113.50:8099',
            'probe_token' => '',
            'probe_sip_port' => '5060',
            'stun_servers' => '127.0.0.1:9',
        ]);
        self::assertSame(303, $again->status);
        self::assertSame($stored, (string) $this->pdo()->query(
            "SELECT value FROM settings WHERE name = 'firewall_probe_token'",
        )->fetchColumn());
    }

    public function testInvalidProbeAddressIsRejected(): void
    {
        $this->login();
        $page = $this->post('/settings/firewall-check', [
            'probe_url' => 'ftp://example.org',
            'probe_token' => 'ein-langer-schluessel',
            'probe_sip_port' => '5060',
            'stun_servers' => '',
        ]);
        self::assertSame(422, $page->status);
    }

    public function testOnlySystemAdminsMaySaveButOthersMayRunAndDownload(): void
    {
        $this->login('tech', 'geheim-456');
        $denied = $this->post('/settings/firewall-check', ['probe_url' => '', 'probe_sip_port' => '5060']);
        self::assertSame(403, $denied->status);

        $script = $this->get('/settings/firewall-check/probe');
        self::assertSame(200, $script->status);
        self::assertStringContainsString('CENX_PROBE_TOKEN', $script->body);
        self::assertStringContainsString('attachment', $script->header('Content-Disposition') ?? '');
    }

    private function login(string $user = 'admin', string $password = 'geheim-123'): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $user,
            'password' => $password,
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path, [], [], ['REMOTE_ADDR' => '127.0.0.1']));
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data): Response
    {
        return $this->kernel->handle(new Request(
            'POST',
            $path,
            [],
            $data + ['_csrf' => (new Csrf($this->session))->token()],
            ['REMOTE_ADDR' => '127.0.0.1'],
        ));
    }
}
