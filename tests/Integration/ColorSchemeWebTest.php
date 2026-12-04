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
use Cenx\Settings\SettingsRepository;
use Cenx\View\ColorScheme;
use Cenx\View\UiTheme;

/**
 * Einstellungen > Farben: Schemen für Tag und Nacht, /theme.css für alle
 * Seiten, Nachtmodus je Browser.
 */
final class ColorSchemeWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('tel', 'tel@example.at', 'Tom Tel', 'geheim-789', Role::TelephonyAdmin);
        $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY],
            $this->pdo(),
            $this->session,
            metrics: new SystemMetrics(),
        );
    }

    public function testEveryPageLinksThemeAndIsLightByDefault(): void
    {
        $login = $this->get('/login');
        self::assertStringContainsString('data-theme="light"', $login->body);
        self::assertMatchesRegularExpression('#<link rel="stylesheet" href="/theme\.css\?v=[0-9a-f]{12}">#', $login->body);

        $this->login('/login', 'admin', 'geheim-123');
        $page = $this->get('/');
        self::assertStringContainsString('data-theme="light"', $page->body);
        self::assertStringContainsString('/theme.css?v=', $page->body);
        self::assertStringContainsString('action="/account/theme"', $page->body);
        self::assertStringContainsString('name="theme" value="dark"', $page->body);

        $css = $this->get('/theme.css');
        self::assertSame(200, $css->status);
        self::assertStringStartsWith('text/css', (string) $css->header('Content-Type'));
        self::assertSame('no-cache', $css->header('Cache-Control'));
        self::assertStringContainsString(':root[data-theme="dark"][lang]', $css->body);
        // Ohne Schema bleiben die Tagesfarben der Designs unverändert
        self::assertStringNotContainsString(":root[lang] {", $css->body);
    }

    public function testWebclientFollowsDeviceUntilChosen(): void
    {
        $this->login('/app/login', 'ben', 'geheim-456');
        $app = $this->get('/app');
        self::assertStringContainsString('data-theme="auto"', $app->body);
        self::assertStringContainsString('/theme.css?v=', $app->body);
        self::assertStringContainsString('data-theme-toggle', $app->body);

        $dark = $this->get('/app', [UiTheme::COOKIE => 'dark']);
        self::assertStringContainsString('data-theme="dark"', $dark->body);
    }

    public function testSystemAdminSavesPresetsAndCustomColors(): void
    {
        $this->login('/login', 'admin', 'geheim-123');
        $before = $this->themeVersion();

        $page = $this->get('/settings/colors');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('value="feldgrau"', $page->body);
        self::assertStringContainsString('value="rotlicht"', $page->body);
        self::assertStringContainsString('data-scheme-preview', $page->body);
        self::assertStringContainsString('type="color"', $page->body);

        $saved = $this->post('/settings/colors', ['day_preset' => 'oliv', 'night_preset' => 'rotlicht']);
        self::assertSame(303, $saved->status, $saved->body);
        self::assertSame('/settings/colors?saved=1', $saved->header('Location'));
        $css = $this->get('/theme.css')->body;
        self::assertStringContainsString('--cenx-brand: #556b2f;', $css);
        self::assertStringContainsString('--wc-text: #e5594b;', $css);
        $after = $this->themeVersion();
        self::assertNotSame($before, $after);
        self::assertSame('public, max-age=31536000, immutable', $this->get('/theme.css?v=' . $after)->header('Cache-Control'));

        $colors = array_fill_keys(ColorScheme::TOKENS, '#f5f5f5');
        $colors['text'] = '#1A1A1A';
        $colors['chrome'] = '#223344';
        $custom = $this->post('/settings/colors', [
            'day_preset' => 'custom',
            'day_colors' => $colors,
            'night_preset' => 'nacht',
        ]);
        self::assertSame(303, $custom->status);
        $stored = (new ColorScheme(new SettingsRepository($this->pdo())))->load();
        self::assertSame('custom', $stored['day']['preset']);
        self::assertSame('#1a1a1a', $stored['day']['colors']['text']);
        self::assertSame('nacht', $stored['night']['preset']);
        self::assertStringContainsString('--cenx-topbar-bg: #223344;', $this->get('/theme.css')->body);
        // Schlecht lesbare Kombination wird angezeigt, aber nicht verhindert
        self::assertStringContainsString('zu schwach', $this->get('/settings/colors')->body);

        $reset = $this->post('/settings/colors', ['reset' => '1', 'day_preset' => 'oliv']);
        self::assertSame('/settings/colors?saved=defaults', $reset->header('Location'));
        self::assertStringNotContainsString(":root[lang] {", $this->get('/theme.css')->body);
    }

    public function testInvalidColorsAreRejectedAndKept(): void
    {
        $this->login('/login', 'admin', 'geheim-123');
        $colors = array_fill_keys(ColorScheme::TOKENS, '#336699');
        $colors['accent'] = 'url(javascript:alert(1))';
        $response = $this->post('/settings/colors', [
            'day_preset' => 'custom',
            'day_colors' => $colors,
            'night_preset' => 'standard',
        ]);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Ungültige Farbe bei „Akzent“', $response->body);
        self::assertStringContainsString('value="#336699"', $response->body);
        self::assertStringNotContainsString('javascript:alert', $response->body);
        $stored = (new ColorScheme(new SettingsRepository($this->pdo())))->load();
        self::assertSame(ColorScheme::STANDARD, $stored['day']['preset']);

        self::assertSame(422, $this->post('/settings/colors', ['day_preset' => 'rotlicht'])->status);
    }

    public function testOnlySystemAdminsChangeColors(): void
    {
        $this->login('/login', 'tel', 'geheim-789');
        $page = $this->get('/settings/colors');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Nur Systemadministratoren dürfen die Farben ändern.', $page->body);
        self::assertSame(403, $this->post('/settings/colors', ['day_preset' => 'oliv'])->status);
    }

    public function testNightModeToggleSetsCookie(): void
    {
        $this->login('/login', 'admin', 'geheim-123');
        $response = $this->post('/account/theme', ['theme' => 'dark', 'return' => '/extensions']);
        self::assertSame(303, $response->status);
        self::assertSame('/extensions', $response->header('Location'));
        $cookie = (string) $response->header('Set-Cookie');
        self::assertStringStartsWith('cenx_theme=dark;', $cookie);
        self::assertStringNotContainsString('HttpOnly', $cookie);

        $page = $this->get('/extensions', [UiTheme::COOKIE => 'dark']);
        self::assertStringContainsString('data-theme="dark"', $page->body);
        self::assertStringContainsString('name="theme" value="light"', $page->body);

        $junk = $this->post('/account/theme', ['theme' => '"><x', 'return' => 'https://evil.example/']);
        self::assertSame('/account', $junk->header('Location'));
        self::assertStringStartsWith('cenx_theme=light;', (string) $junk->header('Set-Cookie'));
        $page = $this->get('/', [UiTheme::COOKIE => '"><script>']);
        self::assertStringContainsString('data-theme="light"', $page->body);
        self::assertStringNotContainsString('"><script>', $page->body);

        // Ohne Formular-Token kein Umschalten
        $forged = $this->kernel->handle(new Request('POST', '/account/theme', [], ['theme' => 'dark']));
        self::assertSame(400, $forged->status);
    }

    public function testLoginPageFollowsNightCookie(): void
    {
        $page = $this->get('/app/login', [UiTheme::COOKIE => 'auto']);
        self::assertStringContainsString('data-theme="auto"', $page->body);
    }

    private function themeVersion(): string
    {
        preg_match('#/theme\.css\?v=([0-9a-f]{12})#', $this->get('/')->body, $m);

        return $m[1] ?? '';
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

    /**
     * @param array<string, string> $cookies
     */
    private function get(string $path, array $cookies = []): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }

        return $this->kernel->handle(new Request('GET', $path, $query, [], ['HTTP_HOST' => 'pbx.example.at'], cookies: $cookies));
    }
}
