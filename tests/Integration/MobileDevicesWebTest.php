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
 * Smartphones per QR-Code verbinden: Webclient, Einmal-Abruf durch die App,
 * eigener SIP-Endpunkt je Gerät und Sperren im Admin-Webinterface.
 */
final class MobileDevicesWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("INSERT INTO settings (name, value) VALUES ('fqdn', 'pbx.example.at')"
            . " ON DUPLICATE KEY UPDATE value = VALUES(value)");
        $users = new UserRepository($this->pdo());
        $anna = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $ben = $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $users->create('tel', 'tel@example.at', 'Tele Admin', 'geheim-789', Role::TelephonyAdmin);
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insert->execute(['101', 'Anna Berger', $anna, '101-abcdef', 'SecretAnna1234567', '1234']);
        $insert->execute(['102', 'Ben Huber', $ben, '102-ghijkl', 'SecretBen12345678', '1234']);

        $this->dir = sys_get_temp_dir() . '/cenx-mobile-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->engine = new FakeEngine();
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                ],
                'tls_dir' => $this->dir,
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testQrCodeProvisionsLinphoneOnceAndCreatesOwnEndpoint(): void
    {
        $this->login('/app/login', 'anna', 'geheim-123');
        self::assertSame([], $this->json($this->get('/app/api/mobile'))['devices']);

        $created = $this->json($this->post('/app/api/mobile/create', ['label' => 'iPhone']));
        self::assertStringStartsWith('https://pbx.example.at/mobile/provision/', $created['url']);
        self::assertStringContainsString('<svg', $created['qr_svg']);
        self::assertSame('pending', $created['device']['status']);
        self::assertSame(900, $created['expires_in']);
        self::assertArrayNotHasKey('sip_secret', $created['device']);
        $id = (int) $created['device']['id'];
        $path = (string) parse_url($created['url'], PHP_URL_PATH);

        // Noch nicht abgerufen: kein Endpunkt in Asterisk
        $pjsip = $this->pjsip();
        self::assertStringNotContainsString('101-abcdef-m' . $id, $pjsip);

        // Linphone ruft die Adresse ab und bekommt ein Konto mit eigenem Zugang
        $reloads = $this->engine->reloads;
        $xml = $this->anonymous($path, ['HTTP_USER_AGENT' => 'Linphone/5.2.5 (iPhone) LinphoneSDK']);
        self::assertSame(200, $xml->status, $xml->body);
        self::assertStringStartsWith('application/xml', (string) $xml->header('Content-Type'));
        self::assertSame('no-store', $xml->header('Cache-Control'));
        $doc = simplexml_load_string($xml->body);
        self::assertNotFalse($doc);
        $entries = [];
        foreach ($doc->section as $section) {
            foreach ($section->entry as $entry) {
                $entries[(string) $section['name'] . '.' . (string) $entry['name']] = (string) $entry;
            }
        }
        $username = '101-abcdef-m' . $id;
        self::assertSame('1', $entries['misc.transient_provisioning']);
        self::assertSame('<sip:pbx.example.at:5060;transport=udp>', $entries['proxy_0.reg_proxy']);
        self::assertSame('"Anna Berger" <sip:' . $username . '@pbx.example.at>', $entries['proxy_0.reg_identity']);
        self::assertSame($username, $entries['auth_info_0.username']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9]{24}$/', $entries['auth_info_0.passwd']);
        self::assertNotSame('SecretAnna1234567', $entries['auth_info_0.passwd']);
        self::assertGreaterThan($reloads, $this->engine->reloads);

        // Eigener Endpunkt, und die Nebenstelle klingelt auch dort
        $pjsip = $this->pjsip();
        self::assertStringContainsString("[{$username}]\ntype=endpoint", $pjsip);
        self::assertStringContainsString("password={$entries['auth_info_0.passwd']}", $pjsip);
        self::assertStringContainsString('set_var=CENX_EXTENSION=101', $pjsip);
        self::assertStringContainsString(
            'Dial(PJSIP/101-abcdef&PJSIP/101-abcdef-web&PJSIP/' . $username,
            (string) file_get_contents($this->dir . '/asterisk/extensions.conf'),
        );

        // Zweiter Abruf: Adresse ist verbraucht
        $again = $this->anonymous($path);
        self::assertSame(404, $again->status);
        self::assertStringNotContainsString($entries['auth_info_0.passwd'], $again->body);

        $devices = $this->json($this->get('/app/api/mobile'))['devices'];
        self::assertCount(1, $devices);
        self::assertSame('active', $devices[0]['status']);
        self::assertSame('iPhone', $devices[0]['label']);
        self::assertStringStartsWith('Linphone/5.2.5', $devices[0]['user_agent']);
    }

    public function testJsonFormatForOwnApp(): void
    {
        $this->login('/app/login', 'anna', 'geheim-123');
        $created = $this->json($this->post('/app/api/mobile/create', ['label' => '']));
        self::assertSame('Smartphone', $created['device']['label']);
        $response = $this->anonymous((string) parse_url($created['url'], PHP_URL_PATH), [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $data = $this->json($response);
        self::assertSame('cenx-mobile/1', $data['format']);
        self::assertSame('https://pbx.example.at', $data['server']);
        self::assertSame('101', $data['extension']);
        self::assertSame('udp', $data['sip']['transport']);
        self::assertSame('off', $data['sip']['srtp']);
    }

    public function testTlsIsUsedWhenCertificateIsInstalled(): void
    {
        file_put_contents($this->dir . '/fullchain.pem', 'cert');
        file_put_contents($this->dir . '/privkey.pem', 'key');
        $this->login('/app/login', 'anna', 'geheim-123');
        $created = $this->json($this->post('/app/api/mobile/create', ['label' => 'Pixel']));
        $xml = $this->anonymous((string) parse_url($created['url'], PHP_URL_PATH));
        self::assertStringContainsString('&lt;sip:pbx.example.at:5061;transport=tls&gt;', $xml->body);
        self::assertStringContainsString('<entry name="media_encryption" overwrite="true">srtp</entry>', $xml->body);
        self::assertStringContainsString("media_encryption=sdes\nmedia_encryption_optimistic=yes", $this->pjsip());
    }

    public function testInvalidExpiredAndForeignTokensAreRejected(): void
    {
        self::assertSame(404, $this->anonymous('/mobile/provision/abc')->status);
        self::assertSame(404, $this->anonymous('/mobile/provision/' . str_repeat('x', 43))->status);

        $this->login('/app/login', 'anna', 'geheim-123');
        $created = $this->json($this->post('/app/api/mobile/create', ['label' => 'Alt']));
        $this->pdo()->exec("UPDATE mobile_devices SET token_expires_at = '2020-01-01 00:00:00'");
        self::assertSame(404, $this->anonymous((string) parse_url($created['url'], PHP_URL_PATH))->status);
        self::assertSame('expired', $this->json($this->get('/app/api/mobile'))['devices'][0]['status']);

        // Neuer QR-Code verwirft den alten, noch nicht abgerufenen
        $this->json($this->post('/app/api/mobile/create', ['label' => 'Neu']));
        $devices = $this->json($this->get('/app/api/mobile'))['devices'];
        self::assertSame(['Neu'], array_column($devices, 'label'));

        // Fremde Geräte lassen sich nicht entfernen
        $this->session = new ArraySession();
        $this->setUpKernelSession();
        $this->login('/app/login', 'ben', 'geheim-456');
        self::assertSame(404, $this->post('/app/api/mobile/delete', ['id' => (string) $devices[0]['id']])->status);
    }

    public function testUserRemovesOwnDeviceAndAdminBlocksDevice(): void
    {
        $this->login('/app/login', 'anna', 'geheim-123');
        $ids = [];
        foreach (['iPhone', 'Tablet'] as $label) {
            $created = $this->json($this->post('/app/api/mobile/create', ['label' => $label]));
            self::assertSame(200, $this->anonymous((string) parse_url($created['url'], PHP_URL_PATH))->status);
            $ids[] = (int) $created['device']['id'];
        }

        $result = $this->json($this->post('/app/api/mobile/delete', ['id' => (string) $ids[0]]));
        self::assertSame(['Tablet'], array_column($result['devices'], 'label'));
        self::assertStringNotContainsString('101-abcdef-m' . $ids[0], $this->pjsip());
        self::assertStringContainsString('101-abcdef-m' . $ids[1], $this->pjsip());

        // Admin sieht das Gerät unter Telefone und sperrt es
        $this->session = new ArraySession();
        $this->setUpKernelSession();
        $this->login('/login', 'tel', 'geheim-789');
        $page = $this->get('/phones');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Tablet', $page->body);
        self::assertStringContainsString('/phones/mobile/revoke', $page->body);
        $revoke = $this->post('/phones/mobile/revoke', [
            'id' => (string) $ids[1],
            '_csrf' => (new Csrf($this->session))->token(),
        ]);
        self::assertSame('/phones', $revoke->header('Location'));
        self::assertStringNotContainsString('101-abcdef-m' . $ids[1], $this->pjsip());
        self::assertStringContainsString('gesperrt', $this->get('/phones')->body);
        self::assertSame(1, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'mobile.revoked'",
        )->fetchColumn());
    }

    public function testLimitPerExtension(): void
    {
        $this->login('/app/login', 'anna', 'geheim-123');
        for ($i = 0; $i < 5; $i++) {
            $created = $this->json($this->post('/app/api/mobile/create', ['label' => 'Gerät ' . $i]));
            $this->anonymous((string) parse_url($created['url'], PHP_URL_PATH));
        }
        $response = $this->post('/app/api/mobile/create', ['label' => 'Zu viel']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Höchstens 5', $response->body);
    }

    private function setUpKernelSession(): void
    {
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                ],
                'tls_dir' => $this->dir,
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
    }

    private function pjsip(): string
    {
        $file = $this->dir . '/asterisk/pjsip.conf';

        return is_file($file) ? (string) file_get_contents($file) : '';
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
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        self::assertSame(200, $response->status, $response->body);

        return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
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
            $data,
            ['HTTP_HOST' => 'pbx.example.at', 'HTTP_X_CSRF_TOKEN' => (new Csrf($this->session))->token()],
        ));
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path, [], [], ['HTTP_HOST' => 'pbx.example.at']));
    }

    /**
     * Abruf durch die App: ohne Anmeldung, eigene Sitzung.
     *
     * @param array<string, string> $server
     */
    private function anonymous(string $path, array $server = []): Response
    {
        $kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                ],
                'tls_dir' => $this->dir,
            ],
            $this->pdo(),
            new ArraySession(),
            $this->engine,
            new SystemMetrics(),
        );

        return $kernel->handle(new Request('GET', $path, [], [], ['HTTP_HOST' => 'pbx.example.at', 'REMOTE_ADDR' => '198.51.100.7'] + $server));
    }
}
