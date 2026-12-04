<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;

/**
 * Durchstich durch das Admin-Webinterface: Login, Dashboard, API, Aktionen.
 */
final class AdminWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        (new UserRepository($this->pdo()))
            ->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $this->session = new ArraySession();
        // Grundtests ohne zweiten Faktor; der hat eigene Tests in TwoFactorWebTest.
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY],
            $this->pdo(),
            $this->session,
            metrics: new SystemMetrics(),
        );
    }

    public function testDashboardRequiresLogin(): void
    {
        $response = $this->get('/');

        self::assertSame(303, $response->status);
        self::assertSame('/login', $response->header('Location'));
        self::assertSame(401, $this->get('/api/dashboard', ['HTTP_ACCEPT' => 'application/json'])->status);
    }

    public function testLoginFormRejectsMissingCsrfToken(): void
    {
        $response = $this->kernel->handle(
            new Request('POST', '/login', [], ['login' => 'admin', 'password' => 'geheim-123']),
        );

        self::assertSame(400, $response->status);
        self::assertNull($this->session->get('user_id'));
    }

    public function testLoginAndDashboard(): void
    {
        $this->login();

        $response = $this->get('/');
        self::assertSame(200, $response->status);
        self::assertStringContainsString('Systemstatus', $response->body);
        self::assertStringContainsString('Anlagenstatus', $response->body);
        self::assertStringContainsString('Informationen', $response->body);
        self::assertStringContainsString('Ereignisprotokoll', $response->body);
        self::assertStringContainsString('Anna Admin', $response->body);
        // Navigation in der Reihenfolge von F-UI-01, aktiver Bereich markiert
        self::assertMatchesRegularExpression(
            '/Dashboard.*Telefone.*Nebenstellen.*SIP-Trunks.*Einstellungen/s',
            $response->body,
        );
        self::assertStringContainsString('aria-current="page"', $response->body);
        self::assertStringContainsString("default-src 'self'", (string) $response->header('Content-Security-Policy'));
    }

    public function testInterfaceSwitchesToEnglish(): void
    {
        $this->login();

        $dashboard = $this->get('/', [], ['lang' => 'en']);
        self::assertStringStartsWith('cenx_lang=en;', (string) $dashboard->header('Set-Cookie'));
        self::assertStringContainsString('<html lang="en" data-theme="light">', $dashboard->body);
        self::assertStringContainsString('System status', $dashboard->body);
        self::assertStringContainsString('>Extensions<', $dashboard->body);
        self::assertStringContainsString('id="cenx-i18n"', $dashboard->body);
        self::assertStringNotContainsString('>Systemstatus<', $dashboard->body);

        // Die Wahl bleibt in der Sitzung
        foreach (['/settings' => 'Security', '/account' => 'Recovery codes', '/backup' => 'Storage targets'] as $path => $text) {
            $page = $this->get($path);
            self::assertSame(200, $page->status, $path);
            self::assertStringContainsString($text, $page->body, $path);
        }
        $api = json_decode($this->get('/api/dashboard', ['HTTP_ACCEPT' => 'application/json'])->body, true);
        self::assertIsArray($api);

        // Zurück auf Deutsch
        self::assertStringContainsString('Systemstatus', $this->get('/', [], ['lang' => 'de'])->body);
    }

    public function testDashboardApiReturnsLiveValues(): void
    {
        $this->pdo()->exec("INSERT INTO trunks (name, host) VALUES ('Provider A', 'sip.example.at')");
        $this->pdo()->exec(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret)'
            . " VALUES ('100', 'Empfang', 'e100', 'x')",
        );
        (new EventLog($this->pdo()))->record(Severity::Error, 'Trunk', 'CENX-2001', 'Provider A nicht erreichbar');
        $this->login();

        $response = $this->get('/api/dashboard', ['HTTP_ACCEPT' => 'application/json']);
        $data = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->status);
        self::assertSame(['active' => 0, 'total' => 1], $data['snapshot']['pbx']['trunks']);
        self::assertSame(['registered' => 0, 'total' => 1], $data['snapshot']['pbx']['extensions']);
        self::assertSame(15, $data['snapshot']['pbx']['calls']['max']);
        self::assertFalse($data['snapshot']['pbx']['engine_connected']);
        self::assertArrayNotHasKey('_cpu_sample', $data['snapshot']);
        self::assertSame('CENX-2001', $data['events'][0]['event_code']);

        $filtered = json_decode($this->get('/api/dashboard', [], ['severity' => 'info'])->body, true);
        self::assertSame([], $filtered['events']);
    }

    public function testEventMessagesAreEscaped(): void
    {
        (new EventLog($this->pdo()))->record(Severity::Warning, 'Test', 'CENX-9999', '<script>alert(1)</script>');
        $this->login();

        $body = $this->get('/')->body;
        self::assertStringNotContainsString('<script>alert(1)</script>', $body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $body);
    }

    public function testClearingEventLogNeedsCsrfAndIsAudited(): void
    {
        (new EventLog($this->pdo()))->record(Severity::Info, 'Test', 'CENX-0002', 'alt');
        $this->login();

        self::assertSame(400, $this->kernel->handle(new Request('POST', '/events/clear'))->status);

        $response = $this->kernel->handle(new Request('POST', '/events/clear', [], ['_csrf' => $this->csrfToken()]));
        self::assertSame(303, $response->status);

        $messages = $this->pdo()->query('SELECT message FROM event_log')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(1, $messages);
        self::assertStringContainsString('bereinigt', (string) $messages[0]);
        self::assertSame(
            1,
            (int) $this->pdo()->query("SELECT COUNT(*) FROM audit_log WHERE action = 'event_log.clear'")->fetchColumn(),
        );
    }

    public function testPlaceholderPagesAreReachable(): void
    {
        $this->login();

        $response = $this->get('/trunks');
        self::assertSame(200, $response->status);
        self::assertStringContainsString('SIP-Trunks', $response->body);
    }

    public function testLogout(): void
    {
        $this->login();
        $this->kernel->handle(new Request('POST', '/logout', [], ['_csrf' => $this->csrfToken()]));

        self::assertSame(303, $this->get('/')->status);
    }

    private function login(): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => $this->csrfToken(),
            'login' => 'admin',
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/', $response->header('Location'));
    }

    private function csrfToken(): string
    {
        return (new Csrf($this->session))->token();
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $query
     */
    private function get(string $path, array $server = [], array $query = []): Response
    {
        return $this->kernel->handle(new Request('GET', $path, $query, [], $server));
    }
}
