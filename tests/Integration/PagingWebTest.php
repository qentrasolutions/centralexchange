<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Auth\Role;
use Tx9\Auth\UserRepository;
use Tx9\Dashboard\SystemMetrics;
use Tx9\Event\EventLog;
use Tx9\Http\ArraySession;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Kernel;
use Tx9\Provisioning\Provisioning;
use Tx9\Settings\SettingsRepository;

/**
 * Durchsage-Gruppen: Verwaltung mit Prüfungen, erzeugter Wählplan und
 * Multicast-Kanäle in der Provisionierung der Tischtelefone.
 */
final class PagingWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $dir = '';
    private int $annaExt = 0;
    private int $benExt = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $anna = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $ben = $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insert->execute(['101', 'Anna Berger', $anna, '101-abcdef', 'SecretAnna1234567', '1234']);
        $this->annaExt = (int) $this->pdo()->lastInsertId();
        $insert->execute(['102', 'Ben Huber', $ben, '102-ghijkl', 'SecretBen12345678', '1234']);
        $this->benExt = (int) $this->pdo()->lastInsertId();

        $this->dir = sys_get_temp_dir() . '/tx9-pg-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->session = new ArraySession();
        $this->engine = new FakeEngine();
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

    public function testUnicastGroupIsCheckedAndWritesDialplan(): void
    {
        $this->adminLogin();
        self::assertSame(200, $this->get('/paging')->status);
        self::assertSame(200, $this->get('/paging/edit')->status);
        $group = [
            'name' => 'Alle Telefone', 'number' => '800', 'mode' => 'unicast', 'tone' => '1', 'skip_busy' => '1',
            'max_seconds' => '60', 'priority' => '5', 'codec' => 'g722', 'include_soft' => '1',
            'members_on' => [(string) $this->annaExt, (string) $this->benExt],
        ];

        self::assertSame(422, $this->post('/paging/save', ['members_on' => []] + $group)->status, 'ohne Mitglieder');
        self::assertSame(422, $this->post('/paging/save', ['number' => '101'] + $group)->status, 'Nummer vergeben');
        self::assertSame(303, $this->post('/paging/save', $group)->status);
        self::assertSame(
            422,
            $this->post('/parking/save', [
                'name' => 'P', 'number' => '800', 'slot_start' => '701', 'slot_count' => '2',
                'timeout_seconds' => '60', 'return_to_parker' => '1', 'return_ring_seconds' => '20',
                'fallback' => 'hangup',
            ])->status,
            'Durchsage-Nummer gehört zum gemeinsamen Nummernraum',
        );

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertMatchesRegularExpression('/exten => 800,1,Goto\(tx9-page-\d+,s,1\)/', $dialplan);
        self::assertStringContainsString('&PJSIP/101-abcdef&PJSIP/101-abcdef-web))', $dialplan);
        self::assertStringContainsString('Page(${TX9_PAGE:1},isb(tx9-autoanswer^page^1),20)', $dialplan);
        self::assertStringContainsString('exten => _*55X.,1,Set(TX9_IC_TARGET=', $dialplan);
        self::assertStringContainsString('Dial(PJSIP/102-ghijkl&PJSIP/102-ghijkl-web,20,ib(tx9-autoanswer^intercom^1))', $dialplan);
    }

    public function testMemberListIsAPickerWithoutOrder(): void
    {
        $this->adminLogin();
        $this->pdo()->exec("UPDATE users SET department = 'Lager' WHERE username = 'ben'");
        $html = $this->get('/paging/edit')->body;
        if (getenv('TX9_DUMP_HTML')) {
            file_put_contents((string) getenv('TX9_DUMP_HTML'), $html);
        }

        self::assertStringContainsString('data-members-search', $html);
        self::assertStringContainsString('data-members-all', $html);
        self::assertStringContainsString('<option value="d:lager">Lager</option>', $html);
        self::assertStringContainsString('name="members_on[]" value="' . $this->benExt . '"', $html);
        self::assertStringNotContainsString('members_pos[', $html, 'Durchsage: alle gleichzeitig, keine Reihenfolge');
    }

    public function testMulticastGroupNeedsValidAddressAndReachesThePhones(): void
    {
        $this->adminLogin();
        $group = [
            'name' => 'Lager', 'number' => '810', 'mode' => 'multicast', 'tone' => '1', 'max_seconds' => '60',
            'priority' => '2', 'codec' => 'alaw', 'include_soft' => '1', 'multicast_address' => '239.255.10.1',
            'multicast_port' => '10000', 'members_on' => [(string) $this->annaExt],
        ];
        self::assertSame(422, $this->post('/paging/save', ['multicast_address' => ''] + $group)->status);
        self::assertSame(422, $this->post('/paging/save', ['multicast_address' => '10.0.0.1'] + $group)->status);
        self::assertSame(422, $this->post('/paging/save', ['multicast_port' => '10001'] + $group)->status);
        self::assertSame(303, $this->post('/paging/save', $group)->status);
        self::assertSame(422, $this->post('/paging/save', ['name' => 'Halle', 'number' => '811'] + $group)->status, 'Adresse doppelt');

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString('Set(TX9_PAGE=&MulticastRTP/basic/239.255.10.1:10000//c(alaw))', $dialplan);

        $this->pdo()->prepare('INSERT INTO phones (mac, vendor, extension_id) VALUES (?, ?, ?)')
            ->execute(['001565aabbcc', 'yealink', $this->annaExt]);
        $phoneId = (int) $this->pdo()->lastInsertId();
        $provisioning = new Provisioning($this->pdo(), new SettingsRepository($this->pdo()), new EventLog($this->pdo()));
        $config = (string) $provisioning->preview($phoneId, 'pbx.example.at');
        self::assertStringContainsString("multicast.listen_address.1.ip_address = 239.255.10.1:10000\n", $config);
        self::assertStringContainsString("multicast.listen_address.1.label = Lager\n", $config);
        self::assertStringContainsString("multicast.codec = PCMA\n", $config);
    }

    private function adminLogin(): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => 'admin',
            'password' => 'geheim-123',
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
     * @param array<string, mixed> $data
     */
    private function post(string $path, array $data): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        $token = (new Csrf($this->session))->token();

        return $this->kernel->handle(new Request(
            'POST',
            $path,
            $query,
            $data + ['_csrf' => $token],
            ['HTTP_HOST' => 'pbx.example.at', 'HTTP_X_CSRF_TOKEN' => $token],
        ));
    }

    private function get(string $path): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }

        return $this->kernel->handle(new Request('GET', $path, $query, [], ['HTTP_HOST' => 'pbx.example.at']));
    }
}
