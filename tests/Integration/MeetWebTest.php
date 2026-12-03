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
use Cenx\Meet\Jwt;
use Cenx\Meet\Meetings;
use Cenx\System\SystemCommand;
use Cenx\System\SystemResult;

/**
 * Videokonferenzen mit Jitsi Meet: Einstellungen, Meetings im Webclient,
 * Einladungslinks für Gäste und Firmenlogo, über die echte Kernel-Verdrahtung.
 */
final class MeetWebTest extends DatabaseTestCase
{
    private const SECRET = 'test-secret-0123456789abcdef0123456789abcdef';

    private ArraySession $session;
    private FakeSystemRunner $system;
    private int $annaId = 0;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec(
            "UPDATE settings SET value = CASE name WHEN 'jitsi_max_participants' THEN '12' WHEN 'jitsi_guests' THEN '1'"
            . " WHEN 'jitsi_branding' THEN '1' WHEN 'jitsi_jvb_port' THEN '20500' ELSE '' END WHERE name LIKE 'jitsi\\_%'",
        );
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Sabine Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('tel', 'tel@example.at', 'Tom Telefonie', 'geheim-123', Role::TelephonyAdmin);
        $this->annaId = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-123', Role::User);
        $this->dir = sys_get_temp_dir() . '/cenx-meet-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/asterisk', 0777, true);
        $this->session = new ArraySession();
        $this->system = new FakeSystemRunner();
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
        parent::tearDown();
    }

    public function testMeetingsAreOffWithoutJitsi(): void
    {
        $this->loginApp('anna');
        $list = $this->json($this->get('/app/api/meetings'));
        self::assertFalse($list['enabled']);
        self::assertSame(409, $this->post('/app/api/meetings/create', ['title' => 'Test'])->status);
        // Ohne Jitsi lässt der Webclient keinen fremden Server zu
        $csp = (string) $this->get('/app')->header('Content-Security-Policy');
        self::assertStringNotContainsString('frame-src', $csp);
    }

    public function testInstallerDefaultsFromConfigSwitchJitsiOn(): void
    {
        $kernel = $this->kernel([
            'enabled' => true,
            'domain' => 'meet.example.at',
            'app_id' => 'cenx',
            'app_secret' => self::SECRET,
        ]);
        $this->loginApp('anna', $kernel);
        $list = $this->json($this->get('/app/api/meetings', $kernel));
        self::assertTrue($list['enabled']);
        self::assertSame('meet.example.at', $list['domain']);
        self::assertSame(12, $list['max_participants']);

        $csp = (string) $this->get('/app', $kernel)->header('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self' https://meet.example.at;", $csp);
        self::assertStringContainsString("frame-src 'self' https://meet.example.at;", $csp);
        self::assertStringContainsString('/assets/js/meet.js', $this->get('/app', $kernel)->body);
    }

    public function testAdminConfiguresJitsi(): void
    {
        $this->loginAdmin('admin');
        $page = $this->get('/settings/meetings');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Jitsi', $page->body);

        $response = $this->post('/settings/meetings', $this->form());
        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/settings/meetings?saved=1', $response->header('Location'));
        self::assertSame(['jitsi-apply'], $this->system->changing());
        self::assertSame('1', $this->setting('jitsi_enabled'));
        self::assertSame('meet.example.at', $this->setting('jitsi_domain'));
        self::assertSame('8', $this->setting('jitsi_max_participants'));
        // Geheimnis nur verschlüsselt gespeichert und nie im Protokoll
        self::assertNotSame('', $this->setting('jitsi_app_secret'));
        self::assertStringNotContainsString(self::SECRET, $this->setting('jitsi_app_secret'));
        $audit = (string) $this->pdo()->query("SELECT details FROM audit_log WHERE action = 'settings.meetings'")->fetchColumn();
        self::assertStringNotContainsString(self::SECRET, $audit);

        // Leeres Geheimnis behält das gespeicherte
        $this->system->calls = [];
        $before = $this->setting('jitsi_app_secret');
        self::assertSame(303, $this->post('/settings/meetings', $this->form(['app_secret' => '']))->status);
        $this->loginApp('anna', $this->kernel());
        $join = $this->createAndJoin();
        self::assertNotNull(Jwt::decode($join['jwt'], self::SECRET));
        self::assertNotSame('', $before);
    }

    public function testInvalidSettingsAreRejected(): void
    {
        $this->loginAdmin('admin');
        foreach (
            [
            ['domain' => '10.0.0.1'],
            ['app_secret' => 'zu-kurz'],
            ['max_participants' => '1'],
            ['jvb_port' => '15000'], // im RTP-Bereich 10000–20000
            ['domain' => ''],
            ] as $bad
        ) {
            $response = $this->post('/settings/meetings', $this->form($bad));
            self::assertSame(422, $response->status, json_encode($bad, JSON_THROW_ON_ERROR));
        }
        self::assertSame([], $this->system->changing());
        self::assertSame('', $this->setting('jitsi_domain'));
    }

    public function testOnlySystemAdminMayChangeJitsi(): void
    {
        $this->loginAdmin('tel');
        self::assertSame(200, $this->get('/settings/meetings')->status);
        self::assertSame(403, $this->post('/settings/meetings', $this->form())->status);
        self::assertSame([], $this->system->changing());
    }

    public function testHelperFailureIsShown(): void
    {
        $this->system->results[SystemCommand::JitsiApply->value] = new SystemResult(1, 'prosody: kaputt');
        $this->loginAdmin('admin');
        $response = $this->post('/settings/meetings', $this->form());
        self::assertSame(500, $response->status);
        self::assertStringContainsString('prosody: kaputt', $response->body);
    }

    public function testUserCreatesJoinsAndDeletesMeeting(): void
    {
        $this->enable();
        $this->loginApp('anna');
        $created = $this->json($this->post('/app/api/meetings/create', ['title' => 'Projekt Übersicht']));
        $meeting = $created['meeting'];
        self::assertSame('Projekt Übersicht', $meeting['title']);
        self::assertMatchesRegularExpression('/^projekt-uebersicht-[a-z0-9]{10}$/', $meeting['room']);
        self::assertMatchesRegularExpression('#^https://pbx\.example\.at/meet/[a-z0-9]{24}$#', $meeting['link']);

        $join = $this->json($this->post('/app/api/meetings/join', ['id' => (string) $meeting['id']]));
        self::assertSame('meet.example.at', $join['domain']);
        $claims = Jwt::decode($join['jwt'], self::SECRET);
        self::assertIsArray($claims);
        self::assertSame('cenx', $claims['iss']);
        self::assertSame('meet.example.at', $claims['sub']);
        // Jitsi-Raum ohne Bindestriche, Token und URL nennen denselben Raum
        self::assertSame(Meetings::jitsiRoom($meeting['room']), $claims['room']);
        self::assertSame($claims['room'], $join['room']);
        self::assertMatchesRegularExpression('/^[a-z0-9]+$/', $join['room']);
        self::assertSame('Anna Berger', $claims['context']['user']['name']);
        self::assertSame('true', $claims['context']['user']['moderator']);

        // Ohne Titel gibt es einen sinnvollen Namen
        $untitled = $this->json($this->post('/app/api/meetings/create', ['title' => '']));
        self::assertSame('Meeting von Anna Berger', $untitled['meeting']['title']);
        self::assertCount(2, $this->json($this->get('/app/api/meetings'))['meetings']);

        // Ben sieht Annas Meetings nicht und darf sie nicht löschen
        $this->session = new ArraySession();
        $this->loginApp('ben');
        self::assertSame([], $this->json($this->get('/app/api/meetings'))['meetings']);
        self::assertSame(404, $this->post('/app/api/meetings/delete', ['id' => (string) $meeting['id']])->status);
        // … betritt es aber über den Raumnamen (Link einer Kollegin)
        $benJoin = $this->json($this->post('/app/api/meetings/join', ['room' => $meeting['room']]));
        self::assertSame('Ben Huber', Jwt::decode($benJoin['jwt'], self::SECRET)['context']['user']['name'] ?? null);

        $this->session = new ArraySession();
        $this->loginApp('anna');
        self::assertSame(200, $this->post('/app/api/meetings/delete', ['id' => (string) $meeting['id']])->status);
        self::assertCount(1, $this->json($this->get('/app/api/meetings'))['meetings']);
    }

    public function testMeetingApiNeedsLoginAndCsrf(): void
    {
        $this->enable();
        self::assertSame(401, $this->get('/app/api/meetings')->status);
        $this->loginApp('anna');
        $response = $this->kernel()->handle(new Request('POST', '/app/api/meetings/create', [], ['title' => 'x'], [
            'HTTP_HOST' => 'pbx.example.at',
            'HTTP_X_CSRF_TOKEN' => 'falsch',
        ]));
        self::assertSame(400, $response->status);
    }

    public function testGuestJoinsWithInvitationLink(): void
    {
        $this->enable();
        $this->loginApp('anna');
        $meeting = $this->json($this->post('/app/api/meetings/create', ['title' => 'Kundentermin']))['meeting'];
        $path = (string) parse_url($meeting['link'], PHP_URL_PATH);

        // Gast ohne Konto
        $this->session = new ArraySession();
        $page = $this->get($path);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Kundentermin', $page->body);
        self::assertStringContainsString('name="name"', $page->body);

        $code = substr($path, strlen('/meet/'));
        self::assertSame(422, $this->post('/meet/join', ['code' => $code, 'name' => ''])->status);
        $room = $this->post('/meet/join', ['code' => $code, 'name' => 'Karl Kunde']);
        self::assertSame(200, $room->status);
        self::assertStringContainsString('https://meet.example.at', (string) $room->header('Content-Security-Policy'));
        self::assertMatchesRegularExpression('#<script type="application/json" id="cenx-meet">(.*?)</script>#s', $room->body);
        preg_match('#<script type="application/json" id="cenx-meet">(.*?)</script>#s', $room->body, $m);
        $data = json_decode($m[1], true);
        $claims = Jwt::decode($data['jwt'], self::SECRET);
        self::assertSame('Karl Kunde', $claims['context']['user']['name']);
        self::assertSame('false', $claims['context']['user']['moderator']);
        self::assertSame(Meetings::jitsiRoom($meeting['room']), $claims['room']);
        self::assertSame($claims['room'], $data['room']);

        // Neuer Link: der alte gilt nicht mehr
        $this->session = new ArraySession();
        $this->loginApp('anna');
        $renewed = $this->json($this->post('/app/api/meetings/link', ['id' => (string) $meeting['id']]))['meeting'];
        self::assertNotSame($meeting['link'], $renewed['link']);
        self::assertSame(404, $this->get($path)->status);
        self::assertSame(404, $this->get('/meet/unsinn')->status);
    }

    public function testGuestLinksCanBeSwitchedOff(): void
    {
        $this->enable(['jitsi_guests' => '0']);
        $this->loginApp('anna');
        $meeting = $this->json($this->post('/app/api/meetings/create', ['title' => 'Intern']))['meeting'];
        $path = (string) parse_url($meeting['link'], PHP_URL_PATH);
        // Angemeldet geht es weiter …
        self::assertSame(200, $this->get($path)->status);
        // … ohne Konto nicht
        $this->session = new ArraySession();
        self::assertSame(404, $this->get($path)->status);
    }

    public function testBrandingForJitsiUsesCompanyLogo(): void
    {
        $this->enable();
        $this->pdo()->prepare('INSERT INTO branding_assets (name, mime_type, data, hash) VALUES (?, ?, ?, ?)')
            ->execute(['logo', 'image/png', 'png-bytes', str_repeat('ab', 20)]);

        $response = $this->get('/meet/branding');
        self::assertSame(200, $response->status);
        self::assertSame('https://meet.example.at', $response->header('Access-Control-Allow-Origin'));
        $data = $this->json($response);
        self::assertSame('https://pbx.example.at/branding/logo?v=abababababab', $data['logoImageUrl']);

        // Über den Jitsi-Server auf demselben Server weitergeleitet
        $proxied = $this->kernel()->handle(new Request('GET', '/meet/branding', [], [], [
            'HTTP_HOST' => '127.0.0.1',
            'HTTP_X_FORWARDED_HOST' => 'meet.example.at',
        ]));
        self::assertSame('https://meet.example.at/cenx-logo?v=abababababab', $this->json($proxied)['logoImageUrl']);

        // Logo im Meeting ausgeschaltet
        $this->pdo()->exec("UPDATE settings SET value = '0' WHERE name = 'jitsi_branding'");
        self::assertArrayNotHasKey('logoImageUrl', $this->json($this->get('/meet/branding')));
    }

    /**
     * @return array<string, mixed>
     */
    private function createAndJoin(): array
    {
        $meeting = $this->json($this->post('/app/api/meetings/create', ['title' => 'Test']))['meeting'];

        return $this->json($this->post('/app/api/meetings/join', ['id' => (string) $meeting['id']]));
    }

    /**
     * Jitsi wie nach dem Speichern der Einstellungen einschalten.
     *
     * @param array<string, string> $extra
     */
    private function enable(array $extra = []): void
    {
        $values = $extra + [
            'jitsi_enabled' => '1',
            'jitsi_domain' => 'meet.example.at',
            'jitsi_app_id' => 'cenx',
            'jitsi_app_secret' => base64_encode((new \Cenx\Security\SecretBox(self::APP_KEY))->encrypt(self::SECRET)),
        ];
        $stmt = $this->pdo()->prepare('UPDATE settings SET value = ? WHERE name = ?');
        foreach ($values as $name => $value) {
            $stmt->execute([$value, $name]);
        }
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'enabled' => '1',
            'domain' => 'https://Meet.Example.at/',
            'app_id' => 'cenx',
            'app_secret' => self::SECRET,
            'max_participants' => '8',
            'guests' => '1',
            'branding' => '1',
            'jvb_port' => '20500',
        ];
    }

    /**
     * @param array<string, mixed>|null $jitsi Startwerte wie aus config.php
     */
    private function kernel(?array $jitsi = null): Kernel
    {
        $config = [
            'app_key' => self::APP_KEY,
            'var_dir' => $this->dir,
            'asterisk' => ['config_dir' => $this->dir . '/asterisk'],
            'tls_dir' => $this->dir,
        ];
        if ($jitsi !== null) {
            $config['jitsi'] = $jitsi;
        }

        return new Kernel($config, $this->pdo(), $this->session, new FakeEngine(), new SystemMetrics(), system: $this->system);
    }

    private function loginApp(string $login, ?Kernel $kernel = null): void
    {
        $kernel ??= $this->kernel();
        $this->get('/app/login', $kernel);
        $response = $kernel->handle(new Request('POST', '/app/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $login,
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function loginAdmin(string $login): void
    {
        $this->get('/login');
        $response = $this->kernel()->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $login,
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function setting(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT value FROM settings WHERE name = ?');
        $stmt->execute([$name]);

        return (string) $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        $data = json_decode($response->body, true);
        self::assertIsArray($data, $response->body);

        return $data;
    }

    private function get(string $path, ?Kernel $kernel = null): Response
    {
        return ($kernel ?? $this->kernel())->handle(new Request('GET', $path, [], [], [
            'HTTP_HOST' => 'pbx.example.at',
            'REMOTE_ADDR' => '127.0.0.1',
        ]));
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data): Response
    {
        $token = (new Csrf($this->session))->token();

        return $this->kernel()->handle(new Request('POST', $path, [], $data + ['_csrf' => $token], [
            'HTTP_HOST' => 'pbx.example.at',
            'HTTP_X_CSRF_TOKEN' => $token,
            'REMOTE_ADDR' => '127.0.0.1',
        ]));
    }
}
