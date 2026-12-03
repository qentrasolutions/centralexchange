<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Controller\DesignController;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;
use Cenx\View\UiDesign;

/**
 * Umschalten zwischen klassischem und modernem Design: am Konto gespeichert,
 * gilt in Admin-Webinterface und Webclient, Anmeldeseite folgt dem Cookie.
 */
final class DesignWebTest extends DatabaseTestCase
{
    private const MODERN_ATTR = 'data-design="modern"';

    private ArraySession $session;
    private Kernel $kernel;
    private int $adminId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $this->adminId = $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY],
            $this->pdo(),
            $this->session,
            metrics: new SystemMetrics(),
        );
    }

    public function testClassicIsDefaultAndUnchanged(): void
    {
        $this->login('/login', 'admin', 'geheim-123');

        $page = $this->get('/');
        self::assertSame(200, $page->status);
        self::assertStringNotContainsString(self::MODERN_ATTR, $page->body);
        self::assertStringContainsString('/assets/css/admin.css', $page->body);
        // Umschalter in der Kopfleiste bietet das moderne Design an
        self::assertStringContainsString('name="design" value="modern"', $page->body);
        self::assertSame(UiDesign::CLASSIC, (new UiDesign($this->pdo()))->forUser($this->adminId));
    }

    public function testAdminSwitchesToModernAndBack(): void
    {
        $this->login('/login', 'admin', 'geheim-123');

        $switched = $this->post('/account/design', ['design' => 'modern', 'return' => '/extensions']);
        self::assertSame(303, $switched->status);
        self::assertSame('/extensions', $switched->header('Location'));
        self::assertStringStartsWith('cenx_design=modern;', (string) $switched->header('Set-Cookie'));
        self::assertSame(UiDesign::MODERN, (new UiDesign($this->pdo()))->forUser($this->adminId));

        foreach (['/', '/account', '/extensions', '/settings'] as $path) {
            $page = $this->get($path);
            self::assertSame(200, $page->status, $path);
            self::assertStringContainsString(self::MODERN_ATTR, $page->body, $path);
        }
        self::assertStringContainsString('name="design" value="classic"', $this->get('/')->body);

        $back = $this->post('/account/design', ['design' => 'classic', 'return' => '/']);
        self::assertSame('/', $back->header('Location'));
        self::assertStringNotContainsString(self::MODERN_ATTR, $this->get('/')->body);
    }

    public function testRejectsUnknownDesignAndForeignReturnTargets(): void
    {
        $this->login('/login', 'admin', 'geheim-123');

        $response = $this->post('/account/design', ['design' => 'neon', 'return' => 'https://evil.example/']);
        self::assertSame('/account', $response->header('Location'));
        self::assertSame(UiDesign::CLASSIC, (new UiDesign($this->pdo()))->forUser($this->adminId));

        foreach (['//evil.example', '/\\evil.example', "/x\r\nLocation: y", 'relative', ''] as $target) {
            self::assertSame('/account', DesignController::safeReturn($target), $target);
        }
        self::assertSame('/settings/network', DesignController::safeReturn('/settings/network'));
    }

    public function testDesignSwitchNeedsCsrfToken(): void
    {
        $this->login('/login', 'admin', 'geheim-123');

        $response = $this->kernel->handle(new Request('POST', '/account/design', [], ['design' => 'modern']));
        self::assertSame(400, $response->status);
        self::assertSame(UiDesign::CLASSIC, (new UiDesign($this->pdo()))->forUser($this->adminId));
    }

    public function testWebclientSwitchesViaApiForEveryAccount(): void
    {
        $this->login('/app/login', 'ben', 'geheim-456');
        self::assertStringNotContainsString(self::MODERN_ATTR, $this->get('/app')->body);

        $response = $this->post('/app/api/design', ['design' => 'modern']);
        self::assertSame(200, $response->status, $response->body);
        self::assertSame(['design' => 'modern'], json_decode($response->body, true));
        self::assertStringStartsWith('cenx_design=modern;', (string) $response->header('Set-Cookie'));

        $app = $this->get('/app');
        self::assertStringContainsString(self::MODERN_ATTR, $app->body);
        self::assertStringContainsString('/assets/css/modern-webclient.css', $app->body);
        self::assertStringContainsString('data-design-toggle', $app->body);

        self::assertSame(422, $this->post('/app/api/design', ['design' => 'neon'])->status);
        // Ein Benutzerkonto ohne Admin-Rechte darf das Admin-Formular nicht nutzen
        self::assertSame('/login', $this->post('/account/design', ['design' => 'classic'])->header('Location'));
    }

    public function testLoginPageFollowsCookie(): void
    {
        $classic = $this->kernel->handle(new Request('GET', '/login'));
        self::assertStringNotContainsString(self::MODERN_ATTR, $classic->body);

        $modern = $this->kernel->handle(new Request('GET', '/app/login', cookies: [UiDesign::COOKIE => 'modern']));
        self::assertStringContainsString(self::MODERN_ATTR, $modern->body);
        self::assertStringContainsString('/assets/css/modern-admin.css', $modern->body);

        $junk = $this->kernel->handle(new Request('GET', '/login', cookies: [UiDesign::COOKIE => '"><script>']));
        self::assertStringNotContainsString(self::MODERN_ATTR, $junk->body);
        self::assertStringNotContainsString('"><script>', $junk->body);
    }

    private function login(string $path, string $login, string $password): void
    {
        $this->get($path);
        $response = $this->kernel->handle(new Request('POST', $path, [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $login,
            'password' => $password,
        ]));
        self::assertSame(303, $response->status, $response->body);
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
            ['HTTP_HOST' => 'pbx.example.at', 'HTTP_X_CSRF_TOKEN' => (new Csrf($this->session))->token()],
        ));
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path, [], [], ['HTTP_HOST' => 'pbx.example.at']));
    }
}
