<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Auth\Role;
use Tx9\Auth\UserRepository;
use Tx9\Dashboard\SystemMetrics;
use Tx9\Http\ArraySession;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Kernel;

/**
 * Einstellungen > Codecs und eigene Codecs je Nebenstelle.
 */
final class CodecsWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $asteriskDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec(
            "DELETE FROM settings WHERE name LIKE 'codecs\\_%' OR name IN ('asterisk_config_hash', 'prompt_language')",
        );
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('technik', 'technik@example.at', 'Tom Technik', 'geheim-123', Role::TelephonyAdmin);

        $this->asteriskDir = sys_get_temp_dir() . '/tx9-codecs-' . bin2hex(random_bytes(4));
        mkdir($this->asteriskDir, 0777, true);
        $this->session = new ArraySession();
        $this->engine = new FakeEngine();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY, 'asterisk' => ['config_dir' => $this->asteriskDir]],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
            system: new FakeSystemRunner(),
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->asteriskDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->asteriskDir);
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'codecs\\_%' OR name = 'prompt_language'");
        parent::tearDown();
    }

    public function testPageShowsDefaultsAvailabilityAndTranscoding(): void
    {
        $this->pdo()->exec("INSERT INTO trunks (name, host, codecs) VALUES ('Magenta', 'sip.example.at', 'alaw,g722')");
        $this->login();
        $page = $this->get('/settings/codecs');

        self::assertSame(200, $page->status);
        self::assertStringContainsString('href="/settings/codecs" aria-current="page"', $page->body);
        self::assertStringContainsString('name="default_on[]" value="g722" checked', $page->body);
        self::assertStringContainsString('name="mobile_on[]" value="opus" checked', $page->body);
        // G.729 nicht geladen: Hinweis mit Installationsbefehl
        self::assertStringContainsString('bin/tx9-install-g729', $page->body);
        self::assertStringContainsString('Trunk Magenta', $page->body);
        self::assertStringContainsString('direkt (G.722)', $page->body);
        // Webclient bietet G.729 gar nicht erst an
        self::assertStringNotContainsString('name="webrtc_on[]" value="g729"', $page->body);

        $this->engine->modules['codec_g729'] = true;
        self::assertStringNotContainsString('bin/tx9-install-g729', $this->get('/settings/codecs')->body);
        $this->engine->modules = null;
        self::assertStringContainsString('Asterisk ist nicht erreichbar', $this->get('/settings/codecs')->body);
    }

    public function testG729OnlyForSmartphones(): void
    {
        $this->pdo()->exec(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret)'
            . " VALUES ('100', 'Empfang', 'e100', 'GeheimGeheimGeheim1234')",
        );
        $id = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec(
            'INSERT INTO mobile_devices (extension_id, user_id, label, sip_secret, enrolled_at)'
            . " SELECT {$id}, id, 'Handy', 'MobilGeheim1234567890ab', NOW() FROM users WHERE username = 'admin'",
        );
        $this->login();
        $response = $this->post('/settings/codecs', [
            'default_on' => ['g722', 'alaw', 'ulaw'],
            'default_pos' => ['g722' => '1', 'alaw' => '2', 'ulaw' => '3'],
            'desk_mode' => 'inherit',
            'mobile_mode' => 'own',
            'mobile_on' => ['g729', 'alaw'],
            'mobile_pos' => ['g729' => '1', 'alaw' => '2'],
            'webrtc_mode' => 'inherit',
        ]);

        self::assertSame(303, $response->status, $response->body);
        self::assertSame('g729,alaw', $this->pdo()->query("SELECT value FROM settings WHERE name = 'codecs_mobile'")->fetchColumn());
        self::assertSame('', $this->pdo()->query("SELECT value FROM settings WHERE name = 'codecs_webrtc'")->fetchColumn());
        $pjsip = (string) file_get_contents($this->asteriskDir . '/pjsip.conf');
        self::assertMatchesRegularExpression('/\[e100\]\ntype=endpoint\ncontext=tx9-internal\ndisallow=all\nallow=g722,alaw,ulaw\n/', $pjsip);
        self::assertMatchesRegularExpression('/\[e100-web\]\ntype=endpoint\ncontext=tx9-internal\ndisallow=all\nallow=g722,alaw,ulaw\n/', $pjsip);
        self::assertMatchesRegularExpression('/\\[e100-m\\d+\\]\\ntype=endpoint\\n(?:[^\\[]*\\n)?allow=g729,alaw\\n/', $pjsip);
        $audit = $this->pdo()->query("SELECT details FROM audit_log WHERE action = 'settings.codecs'")->fetchColumn();
        self::assertStringContainsString('g729', (string) $audit);
    }

    public function testInvalidSelectionsAreRejected(): void
    {
        $this->login();
        $response = $this->post('/settings/codecs', ['desk_mode' => 'inherit', 'mobile_mode' => 'inherit', 'webrtc_mode' => 'inherit']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('mindestens einen Codec', $response->body);

        $response = $this->post('/settings/codecs', [
            'default_on' => ['alaw'], 'mobile_mode' => 'own', 'webrtc_mode' => 'inherit', 'desk_mode' => 'inherit',
        ]);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Smartphone-App', $response->body);
        self::assertFalse($this->pdo()->query("SELECT value FROM settings WHERE name = 'codecs_default'")->fetchColumn());
    }

    public function testExtensionGetsOwnCodecs(): void
    {
        $this->login();
        $response = $this->post('/extensions/save', [
            'number' => '101', 'display_name' => 'Außendienst', 'enabled' => '1', 'outbound_permission' => 'mobile',
            'max_contacts' => '3', 'ring_timeout_seconds' => '20', 'codecs' => 'PCMA, g722', 'mobile_codecs' => 'G.729,alaw',
        ]);
        self::assertSame(303, $response->status, $response->body);
        $row = $this->pdo()->query("SELECT codecs, mobile_codecs FROM extensions WHERE number = '101'")->fetch();
        self::assertSame(['codecs' => 'alaw,g722', 'mobile_codecs' => 'g729,alaw'], $row);
        self::assertStringContainsString('allow=alaw,g722', (string) file_get_contents($this->asteriskDir . '/pjsip.conf'));
        self::assertStringContainsString('Außendienst', $this->get('/settings/codecs')->body);

        $response = $this->post('/extensions/save', [
            'number' => '102', 'display_name' => 'X', 'enabled' => '1', 'outbound_permission' => 'mobile',
            'max_contacts' => '3', 'ring_timeout_seconds' => '20', 'codecs' => 'g723',
        ]);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Unbekannter Codec: g723', $response->body);
    }

    public function testOnlySystemAdminsMaySave(): void
    {
        $this->login('technik');
        self::assertStringContainsString('<fieldset disabled>', $this->get('/settings/codecs')->body);
        self::assertSame(403, $this->post('/settings/codecs', ['default_on' => ['alaw']])->status);
    }

    public function testPromptLanguageIsSwitchableAndReachesEveryEndpoint(): void
    {
        $this->pdo()->exec(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret)'
            . " VALUES ('100', 'Empfang', 'e100', 'GeheimGeheimGeheim1234')",
        );
        $this->login();
        $page = $this->get('/settings');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('name="prompt_language" value="de"', $page->body);
        self::assertMatchesRegularExpression('/value="de"\s+checked/', $page->body);

        self::assertSame(303, $this->post('/settings/prompts', ['prompt_language' => 'en'])->status);
        self::assertSame('en', $this->pdo()->query("SELECT value FROM settings WHERE name = 'prompt_language'")->fetchColumn());
        $pjsip = (string) file_get_contents($this->asteriskDir . '/pjsip.conf');
        self::assertStringContainsString("language=en\n", $pjsip);
        self::assertStringNotContainsString('language=de', $pjsip);

        self::assertSame(422, $this->post('/settings/prompts', ['prompt_language' => 'xx'])->status);
        self::assertSame(303, $this->post('/settings/prompts', ['prompt_language' => 'de'])->status);
        self::assertStringContainsString("language=de\n", (string) file_get_contents($this->asteriskDir . '/pjsip.conf'));

        $this->login('technik');
        self::assertSame(403, $this->post('/settings/prompts', ['prompt_language' => 'en'])->status);
    }

    private function login(string $user = 'admin'): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $user,
            'password' => 'geheim-123',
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
