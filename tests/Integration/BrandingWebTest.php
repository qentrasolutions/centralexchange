<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Auth\Role;
use Tx9\Auth\UserRepository;
use Tx9\Branding\Logo;
use Tx9\Dashboard\SystemMetrics;
use Tx9\Http\ArraySession;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Kernel;

/**
 * Einstellungen > Logo und Kopfleiste: Name, Anzeige, Schaltflächen und eigene
 * Links in Admin-Webinterface und Webclient.
 */
final class BrandingWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $this->session = new ArraySession();
        $this->boot();
    }

    public function testDefaultsShowTx9LogoWithBothVariants(): void
    {
        $this->login('/login', 'admin', 'geheim-123');
        $page = $this->get('/');
        self::assertStringContainsString('brand-logo--main', $page->body);
        self::assertStringContainsString('brand-logo--alt', $page->body);
        // Mitgeliefertes Logo enthält den Namen, daher nur Logo
        self::assertStringContainsString('topbar__title visually-hidden', $page->body);
        self::assertStringContainsString('https://github.com/qentrasolutions/centralexchange#readme', $page->body);

        $settings = $this->get('/settings/branding');
        self::assertSame(200, $settings->status);
        self::assertStringContainsString('name="links[5][label]"', $settings->body);

        self::assertSame('image/png', $this->get('/branding/logo-light')->header('Content-Type'));
        self::assertSame('image/png', $this->get('/branding/icon')->header('Content-Type'));
    }

    public function testAdminCustomisesTopBarForBothInterfaces(): void
    {
        $this->login('/login', 'admin', 'geheim-123');
        $response = $this->post('/settings/branding', [
            'title' => '  Muster   GmbH ',
            'display' => 'both',
            'buttons' => ['theme', 'help'],
            'help_url' => 'https://intranet.example.at/hilfe',
            'links' => [
                ['label' => 'Intranet', 'url' => 'https://intranet.example.at', 'place' => 'both'],
                ['label' => '', 'url' => '', 'place' => 'both'],
                ['label' => 'Wartung', 'url' => '/reports', 'place' => 'admin'],
                ['label' => 'Zeiterfassung', 'url' => 'https://zeit.example.at', 'place' => 'webclient'],
            ],
        ]);
        self::assertSame(303, $response->status, $response->body);

        $this->boot();
        $admin = $this->get('/')->body;
        self::assertStringContainsString('<title>Dashboard · Muster GmbH</title>', $admin);
        self::assertStringContainsString('<span class="topbar__title">Muster GmbH</span>', $admin);
        self::assertStringContainsString('href="https://intranet.example.at" target="_blank" rel="noopener">Intranet</a>', $admin);
        self::assertStringContainsString('href="/reports">Wartung</a>', $admin);
        self::assertStringNotContainsString('Zeiterfassung', $admin);
        self::assertStringContainsString('href="https://intranet.example.at/hilfe"', $admin);
        // Design-Umschalter und Sprachauswahl ausgeblendet, Nachtmodus bleibt
        self::assertStringNotContainsString('data-design-toggle', $admin);
        self::assertStringNotContainsString('data-lang-switch', $admin);
        self::assertStringContainsString('data-theme-toggle', $admin);

        $this->session = new ArraySession();
        $this->boot();
        self::assertStringContainsString('<h1 class="">Muster GmbH</h1>', $this->get('/login')->body);
        $this->login('/app/login', 'ben', 'geheim-456');
        $app = $this->get('/app')->body;
        self::assertStringContainsString('Zeiterfassung', $app);
        self::assertStringContainsString('Intranet', $app);
        self::assertStringNotContainsString('Wartung', $app);
        self::assertStringNotContainsString('data-design-toggle', $app);
        $manifest = json_decode($this->get('/app/manifest.webmanifest')->body, true);
        self::assertSame('Muster GmbH', $manifest['short_name']);
    }

    public function testRejectsUnsafeLinksAndKeepsInput(): void
    {
        $this->login('/login', 'admin', 'geheim-123');
        $response = $this->post('/settings/branding', [
            'title' => 'Muster',
            'display' => 'logo',
            'help_url' => '',
            'links' => [['label' => 'Böse', 'url' => 'javascript:alert(1)', 'place' => 'both']],
        ]);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('javascript:alert(1)', $response->body); // Eingabe bleibt stehen (escaped)
        self::assertStringNotContainsString('href="javascript:', $response->body);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM settings WHERE name = 'branding_links'")->fetchColumn());

        // Leerer Hilfe-Link blendet den Knopf aus
        self::assertSame(303, $this->post('/settings/branding', ['title' => '', 'display' => 'title', 'help_url' => '', 'buttons' => ['help']])->status);
        $this->boot();
        $page = $this->get('/')->body;
        self::assertStringNotContainsString('title="Hilfe"', $page);
        self::assertStringNotContainsString('brand-logo', $page);
        self::assertStringContainsString('<span class="topbar__title">TX9</span>', $page);
    }

    public function testStoredLogoWithWhiteBackgroundBecomesTransparent(): void
    {
        $image = imagecreatetruecolor(300, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 50, 30, 250, 70, imagecolorallocate($image, 10, 60, 200));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();
        (new Logo($this->pdo(), Logo::LOGO))->store($jpeg);
        $this->boot(); // Kernel liest das Logo beim Start

        $this->login('/login', 'admin', 'geheim-123');
        $page = $this->get('/settings/branding')->body;
        self::assertStringContainsString('/settings/logo/transparent', $page);
        self::assertStringContainsString('erscheint in der Kopfleiste als Kasten', $page);
        self::assertStringContainsString('steht deshalb als Kasten in der Kopfleiste', $this->get('/settings/colors')->body);
        $response = $this->post('/settings/logo/transparent', ['slot' => Logo::LOGO]);
        self::assertSame(303, $response->status, $response->body);

        $logo = $this->get('/branding/logo');
        self::assertSame('image/png', $logo->header('Content-Type'));
        $out = imagecreatefromstring($logo->body);
        self::assertNotFalse($out);
        self::assertSame(127, (imagecolorat($out, 0, 0) >> 24) & 0x7F);

        // Hinweise verschwinden
        self::assertStringNotContainsString('als Kasten', $this->get('/settings/branding')->body);
        self::assertStringNotContainsString('als Kasten', $this->get('/settings/colors')->body);

        // Schon transparent: nichts mehr zu tun
        self::assertStringContainsString(
            'Kein einfarbiger Hintergrund',
            $this->post('/settings/logo/transparent', ['slot' => Logo::LOGO])->body,
        );
    }

    public function testOnlySystemAdminsMaySave(): void
    {
        (new UserRepository($this->pdo()))->create('pbx', 'pbx@example.at', 'Paula Pbx', 'geheim-789', Role::TelephonyAdmin);
        $this->login('/login', 'pbx', 'geheim-789');
        self::assertSame(403, $this->post('/settings/branding', ['title' => 'X', 'display' => 'both'])->status);
        self::assertStringContainsString('disabled', $this->get('/settings/branding')->body);
    }

    private function boot(): void
    {
        $this->kernel = new Kernel(['app_key' => self::APP_KEY], $this->pdo(), $this->session, metrics: new SystemMetrics());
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
     * @param array<string, mixed> $data
     */
    private function post(string $path, array $data): Response
    {
        return $this->kernel->handle(new Request(
            'POST',
            $path,
            [],
            $data + ['_csrf' => (new Csrf($this->session))->token()],
            ['HTTP_HOST' => 'pbx.example.at'],
        ));
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path, [], [], ['HTTP_HOST' => 'pbx.example.at']));
    }
}
