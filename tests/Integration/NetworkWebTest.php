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
use Cenx\System\SystemCommand;
use Cenx\System\SystemResult;
use Cenx\Tests\Unit\CertificateTest;

/**
 * Einstellungen > Netzwerk und Firewall sowie > Zertifikat.
 */
final class NetworkWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeSystemRunner $system;
    private FakeEngine $engine;
    private string $asteriskDir;
    private string $tlsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec(
            "DELETE FROM settings WHERE name LIKE 'nat\\_%' OR name LIKE 'firewall\\_%' OR name LIKE 'fail2ban\\_%'"
            . " OR name LIKE 'rtp\\_%' OR name IN ('public_ip', 'acme_email', 'asterisk_config_hash')",
        );
        $this->pdo()->exec("UPDATE settings SET value = '' WHERE name = 'fqdn'");
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);

        $base = sys_get_temp_dir() . '/cenx-net-' . bin2hex(random_bytes(4));
        $this->asteriskDir = $base . '/asterisk';
        $this->tlsDir = $base . '/tls';
        mkdir($this->asteriskDir, 0777, true);
        mkdir($this->tlsDir, 0777, true);

        $this->session = new ArraySession();
        $this->system = new FakeSystemRunner();
        $this->engine = new FakeEngine();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'asterisk' => ['config_dir' => $this->asteriskDir],
                'tls_dir' => $this->tlsDir,
                'dns_lookup' => false,
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
            system: $this->system,
        );
    }

    protected function tearDown(): void
    {
        foreach ([$this->asteriskDir, $this->tlsDir] as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($dir);
        }
        @rmdir(dirname($this->asteriskDir));
        parent::tearDown();
    }

    public function testNetworkPageShowsDefaultsAndStatus(): void
    {
        $this->login();
        $response = $this->get('/settings/network');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Telefone von außen (NAT)', $response->body);
        self::assertStringContainsString('name="rtp_start" min="1024" max="65535" value="10000"', $response->body);
        self::assertStringContainsString('ufw aktiv', $response->body);
        self::assertStringContainsString('3 gesperrt', $response->body);
        // Sidebar markiert „Einstellungen“ auch auf Unterseiten
        self::assertMatchesRegularExpression('#href="/settings" class="is-active"#', $response->body);
    }

    public function testSavingWritesAsteriskConfigAndAppliesFirewall(): void
    {
        $this->login();
        $response = $this->post('/settings/network', $this->form());

        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/settings/network?saved=1', $response->header('Location'));
        self::assertSame([SystemCommand::NetworkApply->value], $this->system->changing());
        self::assertSame(1, $this->engine->reloads);

        $transports = (string) file_get_contents($this->asteriskDir . '/transports.conf');
        self::assertStringContainsString('external_signaling_address=203.0.113.10', $transports);
        self::assertStringContainsString('local_net=192.168.0.0/16', $transports);
        self::assertStringContainsString('rtpstart=12000', (string) file_get_contents($this->asteriskDir . '/rtp.conf'));

        $stored = $this->pdo()->query("SELECT value FROM settings WHERE name = 'firewall_admin_nets'")->fetchColumn();
        self::assertSame('192.168.0.0/16, 127.0.0.0/8', $stored);
        self::assertSame(
            1,
            (int) $this->pdo()->query("SELECT COUNT(*) FROM audit_log WHERE action = 'settings.network'")->fetchColumn(),
        );
    }

    public function testInvalidInputIsRejectedWithoutApplying(): void
    {
        $this->login();
        $response = $this->post('/settings/network', $this->form(['local_nets' => '192.168.0.0/99']));

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Lokale Netze: Ungültiges Präfix', $response->body);
        self::assertStringContainsString('192.168.0.0/99', $response->body, 'Eingabe bleibt stehen');
        self::assertSame([], $this->system->changing());
        self::assertSame(0, $this->engine->reloads);
    }

    public function testAdminCannotLockThemselvesOut(): void
    {
        $this->login();
        $response = $this->post('/settings/network', $this->form(['admin_nets' => '10.0.0.0/8']), '198.51.100.7');

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Du würdest dich aussperren', $response->body);
        self::assertSame([], $this->system->changing());
    }

    public function testHelperFailureIsShown(): void
    {
        $this->system->results[SystemCommand::NetworkApply->value] = new SystemResult(1, "ERROR: ufw kaputt");
        $this->login();
        $response = $this->post('/settings/network', $this->form());

        self::assertSame(500, $response->status);
        self::assertStringContainsString('Firewall und fail2ban konnten nicht angewendet werden', $response->body);
        self::assertStringContainsString('ERROR: ufw kaputt', $response->body);
    }

    public function testOnlySystemAdminsMayChangeNetwork(): void
    {
        (new UserRepository($this->pdo()))
            ->create('tech', 'tech@example.at', 'Tom Technik', 'geheim-456', Role::TelephonyAdmin);
        $this->login('tech', 'geheim-456');

        self::assertStringContainsString('Nur Systemadministratoren', $this->get('/settings/network')->body);
        self::assertSame(403, $this->post('/settings/network', $this->form())->status);
        self::assertSame(403, $this->post('/settings/certificate', ['domain' => 'tel.firma.at'])->status);
    }

    public function testCertificatePageShowsCurrentCertificate(): void
    {
        file_put_contents($this->tlsDir . '/fullchain.pem', CertificateTest::selfSignedPem('alt.firma.at'));
        $this->login();
        $response = $this->get('/settings/certificate');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('selbst signiert', $response->body);
        self::assertStringContainsString('alt.firma.at', $response->body);
        self::assertStringContainsString('Zertifikat anfordern', $response->body);
    }

    public function testIssuingCertificate(): void
    {
        $this->login();
        $response = $this->post('/settings/certificate', [
            'domain' => 'Tel.Firma.at',
            'email' => 'it@firma.at',
            'action' => 'issue',
        ]);

        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/settings/certificate?issued=1', $response->header('Location'));
        self::assertSame([SystemCommand::CertificateIssue->value], $this->system->changing());
        self::assertSame('tel.firma.at', $this->setting('fqdn'));
        self::assertSame('it@firma.at', $this->setting('acme_email'));
    }

    public function testCertificateFailureShowsCertbotOutput(): void
    {
        $this->system->results[SystemCommand::CertificateIssue->value] = new SystemResult(
            1,
            "Certbot failed to authenticate some domains\nDetail: Timeout during connect (likely firewall problem)",
        );
        $this->login();
        $response = $this->post('/settings/certificate', ['domain' => 'tel.firma.at', 'action' => 'issue']);

        self::assertSame(502, $response->status);
        self::assertStringContainsString('Port 80', $response->body);
        self::assertStringContainsString('likely firewall problem', $response->body);
    }

    public function testInvalidDomainIsNotSaved(): void
    {
        $this->login();
        $response = $this->post('/settings/certificate', ['domain' => '203.0.113.10', 'action' => 'issue']);

        self::assertSame(422, $response->status);
        self::assertSame([], $this->system->changing());
        self::assertSame('', $this->setting('fqdn'));
    }

    public function testSaveWithoutIssuing(): void
    {
        $this->login();
        $response = $this->post('/settings/certificate', ['domain' => 'tel.firma.at', 'action' => 'save']);

        self::assertSame('/settings/certificate?saved=1', $response->header('Location'));
        self::assertSame([], $this->system->changing());
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'external_address' => '203.0.113.10',
            'local_nets' => '192.168.0.0/16',
            'rtp_start' => '12000',
            'rtp_end' => '14000',
            'firewall_enabled' => '1',
            'ssh_port' => '22',
            'admin_nets' => "192.168.0.0/16\n127.0.0.0/8",
            'sip_nets' => '',
            'fail2ban_enabled' => '1',
            'max_retry' => '5',
            'ban_minutes' => '60',
            'ignore_nets' => '',
        ];
    }

    private function setting(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT value FROM settings WHERE name = ?');
        $stmt->execute([$name]);

        return (string) $stmt->fetchColumn();
    }

    private function login(string $user = 'admin', string $password = 'geheim-123'): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => $this->csrfToken(),
            'login' => $user,
            'password' => $password,
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function csrfToken(): string
    {
        return (new Csrf($this->session))->token();
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path, [], [], ['REMOTE_ADDR' => '127.0.0.1']));
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data, string $ip = '127.0.0.1'): Response
    {
        return $this->kernel->handle(
            new Request('POST', $path, [], $data + ['_csrf' => $this->csrfToken()], ['REMOTE_ADDR' => $ip]),
        );
    }
}
