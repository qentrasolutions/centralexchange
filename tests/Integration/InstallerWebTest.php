<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Dashboard\SystemMetrics;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Installer\InstallState;
use Cenx\Kernel;

/**
 * Web-Installer von außen: Token, Systemprüfung, Admin, Nebenstellen,
 * Trunk, Abschluss mit geschriebener Asterisk-Konfiguration.
 */
final class InstallerWebTest extends DatabaseTestCase
{
    private string $varDir;
    private string $asteriskDir;
    private ArraySession $session;
    private Kernel $kernel;
    private string $token;
    private FakeEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('DELETE FROM user_recovery_codes');
        $this->varDir = sys_get_temp_dir() . '/cenx-var-' . bin2hex(random_bytes(4));
        $this->asteriskDir = sys_get_temp_dir() . '/cenx-ast-' . bin2hex(random_bytes(4));
        mkdir($this->asteriskDir);
        $this->token = (new InstallState($this->varDir))->createToken();
        $this->engine = new FakeEngine();
        $this->boot();
    }

    protected function tearDown(): void
    {
        foreach ([$this->varDir, $this->asteriskDir] as $dir) {
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }

    public function testEverythingRedirectsToInstallerWhilePending(): void
    {
        foreach (['/', '/login', '/settings'] as $path) {
            $response = $this->get($path);
            self::assertSame(303, $response->status, $path);
            self::assertSame('/install', $response->header('Location'));
        }
    }

    public function testWrongTokenIsRejected(): void
    {
        self::assertStringContainsString('Einrichtungs-Token', $this->get('/install')->body);
        self::assertSame(403, $this->post('/install/token', ['token' => 'falsch'])->status);
        // Ohne Token kommt niemand an die Schritte
        $this->post('/install/admin', ['username' => 'evil']);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function testFullInstallation(): void
    {
        self::assertSame(303, $this->post('/install/token', ['token' => $this->token])->status);
        self::assertStringContainsString('Systemprüfung', $this->get('/install')->body);
        self::assertSame(303, $this->post('/install/check')->status);

        // Admin: Fehler werden angezeigt, dann korrekt
        $short = $this->post('/install/admin', $this->adminInput(['password' => 'kurz', 'password_confirm' => 'kurz']));
        self::assertSame(422, $short->status);
        self::assertStringContainsString('mindestens 12 Zeichen', $short->body);
        self::assertSame(303, $this->post('/install/admin', $this->adminInput())->status);

        // Telefonanlage: 5 Nebenstellen ab 110 – 112 ist Notruf und wird übersprungen
        self::assertSame(303, $this->post('/install/telephony', [
            'fqdn' => 'pbx.example.at',
            'public_ip' => '',
            'extension_length' => '3',
            'first_extension' => '110',
            'extension_count' => '5',
            'max_concurrent_calls' => '10',
        ])->status);
        $numbers = $this->pdo()->query('SELECT number FROM extensions ORDER BY number')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['110', '111', '113', '114', '115'], $numbers);

        // Trunk mit Rufnummern in nationaler Schreibweise
        self::assertSame(303, $this->post('/install/trunk', [
            'name' => 'Provider A',
            'host' => 'sip.provider.at',
            'port' => '5060',
            'transport' => 'udp',
            'auth_mode' => 'register',
            'username' => '4312345',
            'secret' => 'GeheimesTrunkPasswort',
            'numbers' => "01 2345678, +43 1 2345679",
        ])->status);
        $dids = $this->pdo()->query('SELECT number, destination_type FROM dids ORDER BY number')->fetchAll();
        self::assertSame('+4312345678', $dids[0]['number']);
        self::assertSame('extension', $dids[0]['destination_type']);

        // Abschluss: Asterisk-Dateien geschrieben, Reload ausgelöst, Zugangsdaten angezeigt
        $finish = $this->post('/install/finish');
        self::assertSame(200, $finish->status, $finish->body);
        self::assertStringContainsString('Fertig', $finish->body);
        self::assertMatchesRegularExpression('/<code>110-[a-z0-9]{6}<\/code>/', $finish->body);
        self::assertFileExists($this->asteriskDir . '/pjsip.conf');
        self::assertStringContainsString('[cenx-trunk-', (string) file_get_contents($this->asteriskDir . '/pjsip.conf'));
        self::assertSame(1, $this->engine->reloads);

        // Danach ist der Installer weg und die normale Anmeldung da
        $this->boot();
        self::assertSame(404, $this->get('/install')->status);
        self::assertSame(200, $this->get('/login')->status);
        self::assertSame('required_admins', (string) $this->pdo()->query(
            "SELECT value FROM settings WHERE name = 'two_factor_mode'",
        )->fetchColumn());
    }

    public function testInstallerSpeaksTheChosenLanguage(): void
    {
        // Link aus install.sh: Token und Sprache in der Adresse
        $page = $this->get('/install', ['token' => $this->token, 'lang' => 'en']);
        self::assertStringContainsString('<html lang="en">', $page->body);
        self::assertStringContainsString('Setup token', $page->body);
        self::assertStringContainsString('value="' . $this->token . '"', $page->body);
        self::assertStringStartsWith('cenx_lang=en;', (string) $page->header('Set-Cookie'));

        // Die Wahl bleibt in der Sitzung, auch Fehlermeldungen kommen auf Englisch
        $this->post('/install/token', ['token' => $this->token]);
        self::assertStringContainsString('System check', $this->get('/install')->body);
        $this->post('/install/check');
        $short = $this->post('/install/admin', $this->adminInput(['password' => 'kurz', 'password_confirm' => 'kurz']));
        self::assertStringContainsString('The password needs at least 12 characters.', $short->body);
        $this->post('/install/admin', $this->adminInput());
        $this->post('/install/telephony', [
            'extension_length' => '3', 'first_extension' => '200', 'extension_count' => '1', 'max_concurrent_calls' => '5',
        ]);
        self::assertSame('Extension 200', (string) $this->pdo()->query(
            "SELECT display_name FROM extensions WHERE number = '200'",
        )->fetchColumn());
        $this->post('/install/trunk', ['skip' => '1']);
        self::assertStringContainsString('Finish setup', $this->get('/install')->body);
        self::assertSame(200, $this->post('/install/finish')->status);

        // Die Sprache der Einrichtung wird Standard der Anlage
        self::assertSame('en', (string) $this->pdo()->query(
            "SELECT value FROM settings WHERE name = 'default_language'",
        )->fetchColumn());
        $this->session = new ArraySession();
        $this->boot();
        self::assertStringContainsString('Sign in', $this->get('/login')->body);
    }

    public function testBrowserLanguageIsUsedWithoutChoice(): void
    {
        $page = $this->kernel->handle(new Request('GET', '/install', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9']));
        self::assertStringContainsString('Setup token', $page->body);
        self::assertNull($page->header('Set-Cookie'));

        $german = $this->kernel->handle(new Request('GET', '/install', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'de-AT,en;q=0.5']));
        self::assertStringContainsString('Einrichtungs-Token', $german->body);
    }

    public function testStepsCannotBeSkipped(): void
    {
        $this->post('/install/token', ['token' => $this->token]);

        $this->post('/install/finish');
        self::assertSame(0, $this->engine->reloads);
        self::assertFileDoesNotExist($this->asteriskDir . '/pjsip.conf');
    }

    public function testTrunkStepCanBeSkipped(): void
    {
        $this->post('/install/token', ['token' => $this->token]);
        $this->post('/install/check');
        $this->post('/install/admin', $this->adminInput());
        $this->post('/install/telephony', [
            'extension_length' => '4', 'first_extension' => '2000', 'extension_count' => '2', 'max_concurrent_calls' => '5',
        ]);

        self::assertSame(303, $this->post('/install/trunk', ['skip' => '1'])->status);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM trunks')->fetchColumn());
        self::assertSame(200, $this->post('/install/finish')->status);
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function adminInput(array $overrides = []): array
    {
        return $overrides + [
            'username' => 'chef',
            'display_name' => 'Chefin',
            'email' => 'chef@example.at',
            'password' => 'ein-langes-passwort',
            'password_confirm' => 'ein-langes-passwort',
            'two_factor_mode' => 'required_admins',
        ];
    }

    private function boot(): void
    {
        $this->session ??= new ArraySession();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'asterisk' => ['config_dir' => $this->asteriskDir],
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
            new InstallState($this->varDir),
        );
    }

    /**
     * @param array<string, string> $query
     */
    private function get(string $path, array $query = []): Response
    {
        return $this->kernel->handle(new Request('GET', $path, $query));
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data = []): Response
    {
        $data['_csrf'] = (new Csrf($this->session))->token();

        return $this->kernel->handle(new Request('POST', $path, [], $data));
    }
}
