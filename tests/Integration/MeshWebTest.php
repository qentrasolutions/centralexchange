<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Event\EventLog;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;
use Cenx\Mesh\Envelope;
use Cenx\Mesh\MeshService;
use Cenx\Mesh\MeshSettings;
use Cenx\Mesh\MeshTransport;
use Cenx\Mesh\Replicator;
use Cenx\Settings\SettingsRepository;

/**
 * Knotenverbund: Admin-Seite, Schnittstelle der Knoten, Herzschlag mit
 * Ausfall und Rückkehr, Wege in der AstDB, Abgleich und Ausweich-Konten.
 * Der andere Knoten ("wien") wird im Test nachgestellt.
 */
final class MeshWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $asteriskDir;
    private string $key;
    /** @var (callable(string, array<string, mixed>): ?array<string, mixed>)|null Antwort des nachgestellten Knotens */
    private $remote = null;
    private int $remoteSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['mesh_nodes', 'mesh_records', 'mesh_guests'] as $table) {
            $this->pdo()->exec("DELETE FROM {$table}");
        }
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'mesh\\_%' OR name = 'asterisk_config_hash'");
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        (new UserRepository($this->pdo()))->create('admin', 'admin@example.at', 'Anna', 'geheim-123', Role::SystemAdmin);
        $this->key = MeshSettings::generateKey();

        $this->asteriskDir = sys_get_temp_dir() . '/cenx-mesh-' . bin2hex(random_bytes(4));
        mkdir($this->asteriskDir, 0777, true);
        $this->session = new ArraySession();
        $this->engine = new FakeEngine();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'asterisk' => ['config_dir' => $this->asteriskDir],
                'mesh_transport' => $this->transport(),
            ],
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
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'mesh\\_%'");
        parent::tearDown();
    }

    public function testAdminConfiguresNodeAndNeighbour(): void
    {
        $this->login();
        $page = $this->get('/mesh');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Knotenverbund einschalten', $page->body);

        $missing = $this->post('/mesh', ['enabled' => '1', 'node_id' => 'graz', 'interval' => '10', 'down_after' => '30']);
        self::assertSame(422, $missing->status);
        self::assertStringContainsString('braucht der Knoten Kennung', $missing->body);

        $generated = $this->post('/mesh', ['generate_key' => '1', 'node_id' => 'graz']);
        self::assertStringContainsString('Neuer Verbundschlüssel erzeugt', $generated->body);

        $response = $this->post('/mesh', $this->form());
        self::assertSame(303, $response->status, $response->body);
        $settings = new SettingsRepository($this->pdo());
        self::assertSame('graz', $settings->get('mesh_node_id'));
        self::assertSame('41', $settings->get('mesh_ranges'));
        self::assertStringContainsString('[cenx-mesh]', (string) file_get_contents($this->asteriskDir . '/extensions.conf'));

        // Nachbar als Standortverbindung: ohne Vorwahl und Nummernbereich
        $link = $this->post('/bridges/save', [
            'name' => 'Wien', 'host' => '10.0.0.12', 'port' => '5060', 'transport' => 'udp', 'enabled' => '1',
            'mesh' => '1', 'mesh_cost' => '50', 'mesh_url' => '', 'dial_prefix' => '', 'number_start' => '',
            'number_length' => '3', 'remote_username' => '', 'remote_secret' => '',
        ]);
        self::assertSame(303, $link->status, $link->body);
        self::assertSame('50', (string) $this->pdo()->query('SELECT mesh_cost FROM site_links')->fetchColumn());
        // Standortverbindungen im Verbund erzeugen keinen eigenen Endpunkt cenx-site-<id>
        self::assertStringNotContainsString('cenx-site-', (string) file_get_contents($this->asteriskDir . '/pjsip.conf'));
    }

    public function testHelloFromOtherNodeIsAnsweredAndRecorded(): void
    {
        $this->configure();
        $hello = $this->remoteHello(['standby' => [
            ['endpoint' => '42100', 'number' => '42100', 'name' => 'Bert', 'secret' => 'pw42100', 'srtp' => false],
            ['endpoint' => 'cenx-trick', 'number' => '42101', 'name' => 'X', 'secret' => 'pw', 'srtp' => false],
        ], 'to' => 'graz']);

        $response = $this->raw('/mesh/v1/hello', $hello);
        self::assertSame(200, $response->status, $response->body);
        $answer = Envelope::open($response->body, base64_decode($this->key));
        self::assertSame('graz', $answer['from']);
        self::assertSame('graz', $answer['routes'][0]['node']);
        self::assertSame(['41'], $answer['routes'][0]['info']['ranges']);
        self::assertArrayNotHasKey('standby', $answer); // wien ist nicht unser Ausweich-Knoten

        $node = $this->pdo()->query("SELECT * FROM mesh_nodes WHERE node_id = 'wien'")->fetch();
        self::assertSame('42', $node['ranges']);
        self::assertSame('10.0.0.12', $node['sip_host']);
        self::assertSame(1, (int) $node['direct']);
        // Ausweich-Konten von wien: gefährliche Namen werden verworfen
        self::assertSame(['42100'], $this->pdo()->query('SELECT endpoint FROM mesh_guests')->fetchAll(\PDO::FETCH_COLUMN));

        // Dieselbe Meldung noch einmal: abgelehnt
        self::assertSame(403, $this->raw('/mesh/v1/hello', $hello)->status);
        // Falscher Schlüssel: abgelehnt
        $forged = Envelope::seal(['type' => 'hello', 'from' => 'boese'], random_bytes(32));
        self::assertSame(403, $this->raw('/mesh/v1/hello', $forged)->status);
    }

    public function testHeartbeatRoutesNumbersAndDetectsFailure(): void
    {
        $this->configure();
        $this->pdo()->exec("INSERT INTO site_links (name, host, local_secret, mesh, mesh_cost)"
            . " VALUES ('Wien', '10.0.0.12', 'x', 1, 50)");
        $this->remote = fn (string $url, array $payload): ?array => str_ends_with($url, '/hello')
            ? $this->announcement(['to' => $payload['from']])
            : null;
        $service = $this->service();

        $service->tick();
        self::assertSame('cenx-node-wien', $this->engine->database['cenxroute/42'] ?? null);
        $node = $this->pdo()->query("SELECT * FROM mesh_nodes WHERE node_id = 'wien'")->fetch();
        self::assertSame(1, (int) $node['reachable']);
        self::assertSame(50, (int) $node['cost']);
        self::assertStringContainsString('[cenx-node-wien]', (string) file_get_contents($this->asteriskDir . '/pjsip.conf'));

        // wien antwortet nicht mehr; nach Ablauf der Frist gilt der Bereich als nicht erreichbar
        $this->remote = static fn (): ?array => null;
        $service->tick();
        self::assertSame('cenx-node-wien', $this->engine->database['cenxroute/42']);
        $this->pdo()->exec("UPDATE mesh_nodes SET last_heard = '2020-01-01 00:00:00'");
        $service->tick();
        self::assertSame('down', $this->engine->database['cenxroute/42']);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM event_log WHERE event_code = 'CENX-7002'")
            ->fetchColumn());

        // Rückkehr: ohne Neuladen wieder geroutet
        $reloads = $this->engine->reloads;
        $this->remote = fn (string $url, array $payload): ?array => $this->announcement(['to' => $payload['from']]);
        $service->tick();
        self::assertSame('cenx-node-wien', $this->engine->database['cenxroute/42']);
        self::assertSame($reloads, $this->engine->reloads);
    }

    public function testFallbackNodeGetsAccountsAndTakesOverGuestNumbers(): void
    {
        $this->configure(['backup_node' => 'wien']);
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, sip_username, sip_secret)"
            . " VALUES ('41100', 'Anna', '41100', 'geheimAnna1')");
        $this->pdo()->exec("INSERT INTO site_links (name, host, local_secret, mesh) VALUES ('Wien', '10.0.0.12', 'x', 1)");
        $received = [];
        $this->remote = function (string $url, array $payload) use (&$received): ?array {
            $received[] = $payload;

            return $this->announcement(['to' => $payload['from']]);
        };
        $service = $this->service();
        $service->tick(); // lernt die Kennung wien
        $service->tick(); // schickt die Zugänge an den Ausweich-Knoten
        $standby = end($received)['standby'] ?? [];
        self::assertSame('41100', $standby[0]['endpoint']);
        self::assertSame('geheimAnna1', $standby[0]['secret']);

        // Umgekehrt: Wir sind Ausweich-Knoten für wien, das ausgefallen ist; ein Gerät meldet sich hier an
        $this->pdo()->exec("INSERT INTO mesh_guests (endpoint, origin, number, display_name, secret)"
            . " VALUES ('42100', 'wien', '42100', 'Bert', 'pw')");
        $this->engine->contacts = [[
            'endpoint' => '42100', 'uri' => 'sip:42100@10.0.0.50', 'address' => '10.0.0.50', 'user_agent' => 'Yealink',
            'status' => 'Reachable', 'rtt_ms' => 3,
        ]];
        $service->tick();
        self::assertArrayNotHasKey('cenxroute/42100', $this->engine->database); // wien ist erreichbar
        $this->remote = static fn (): ?array => null;
        $this->pdo()->exec("UPDATE mesh_nodes SET last_heard = '2020-01-01 00:00:00'");
        $service->tick();
        self::assertSame('local:42100', $this->engine->database['cenxroute/42100']);
        self::assertSame('down', $this->engine->database['cenxroute/42']);
        $announcement = $service->announcement($service->config(), null);
        self::assertSame(['42100'], $announcement['routes'][0]['info']['guests']);
        self::assertStringContainsString("[42100]\ntype=endpoint\ncontext=cenx-from-guest", (string) file_get_contents(
            $this->asteriskDir . '/pjsip.conf',
        ));
    }

    public function testPhonebookIsReplicatedWithNewestChangeWinning(): void
    {
        $this->configure();
        $this->pdo()->exec("INSERT INTO contacts (first_name, last_name, phone_business) VALUES ('Max', 'Muster', '0316')");
        $replicator = new Replicator($this->pdo(), new SettingsRepository($this->pdo()), 'graz');
        $replicator->scan('contacts');
        $uuid = (string) $this->pdo()->query('SELECT mesh_uuid FROM contacts')->fetchColumn();

        // Ein anderer Knoten holt sich den Stand
        $pull = Envelope::seal(['type' => 'pull', 'from' => 'wien', 'dataset' => 'contacts', 'versions' => []], base64_decode($this->key));
        $answer = Envelope::open($this->raw('/mesh/v1/pull', $pull)->body, base64_decode($this->key));
        self::assertSame($uuid, $answer['records'][0]['key']);
        self::assertSame('Muster', $answer['records'][0]['data']['last_name']);

        // Hier während der Trennung geändert, dort später auch: dort gewinnt
        $this->pdo()->exec("UPDATE contacts SET phone_mobile = '0664111'");
        $replicator->scan('contacts', Replicator::now());
        $record = $answer['records'][0];
        $record['version'] = Replicator::now() + 1_000_000;
        $record['origin'] = 'wien';
        $record['data']['phone_mobile'] = '0664222';
        $result = $replicator->apply('contacts', [$record], 0);
        self::assertSame(1, $result['applied']);
        self::assertSame(['contacts/' . $uuid], $result['conflicts']);
        self::assertSame('0664222', $this->pdo()->query('SELECT phone_mobile FROM contacts')->fetchColumn());
        // Der eigene Scan erkennt die übernommene Änderung nicht als lokale Änderung
        self::assertSame(0, $replicator->scan('contacts'));

        // Ältere Änderung wird nicht übernommen, Löschen schon
        $record['version'] -= 5_000_000;
        $record['data']['phone_mobile'] = 'alt';
        self::assertSame(0, $replicator->apply('contacts', [$record])['applied']);
        $delete = ['key' => $uuid, 'version' => Replicator::now() + 9_000_000, 'origin' => 'wien', 'deleted' => true, 'data' => null];
        self::assertSame(1, $replicator->apply('contacts', [$delete])['applied']);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM contacts')->fetchColumn());
    }

    public function testFeatureCodesAreReplicatedOnlyIfValid(): void
    {
        $replicator = new Replicator($this->pdo(), new SettingsRepository($this->pdo()), 'graz');
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'feature\\_code\\_%'");
        $replicator->scan('feature_codes');
        $codes = $replicator->newerThan('feature_codes', [])[0];
        $codes['origin'] = 'wien';
        $codes['version'] = Replicator::now();
        $codes['data']['voicemail'] = '*98';
        self::assertSame(1, $replicator->apply('feature_codes', [$codes])['applied']);
        self::assertSame('*98', (new SettingsRepository($this->pdo()))->get('feature_code_voicemail'));

        $codes['version']++;
        $codes['data']['pickup'] = '*9'; // Anfang von *98: ungültig
        self::assertSame(0, $replicator->apply('feature_codes', [$codes])['applied']);
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'feature\\_code\\_%'");
    }

    // ------------------------------------------------------------------ Hilfen

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'enabled' => '1', 'node_id' => 'graz', 'name' => 'Graz', 'address' => '10.0.0.11', 'api_url' => '',
            'ranges' => '41', 'key' => $this->key, 'backup_node' => '', 'interval' => '10', 'down_after' => '30',
            'transport' => 'udp', 'sync_contacts' => '1', 'sync_feature_codes' => '1', 'sync_blocklist' => '1',
        ];
    }

    /**
     * @param array<string, string> $overrides
     */
    private function configure(array $overrides = []): void
    {
        $settings = new SettingsRepository($this->pdo());
        foreach (MeshSettings::fromInput($this->form($overrides)) as $name => $value) {
            $settings->set($name, $value);
        }
    }

    private function service(): MeshService
    {
        $configurator = \Cenx\Asterisk\AsteriskFactory::configurator(
            ['asterisk' => ['config_dir' => $this->asteriskDir]],
            $this->pdo(),
            $this->engine,
        );

        return new MeshService(
            $this->pdo(),
            new SettingsRepository($this->pdo()),
            $this->engine,
            new EventLog($this->pdo()),
            $this->transport(),
            static function () use ($configurator): void {
                $configurator->apply();
            },
        );
    }

    private function transport(): MeshTransport
    {
        return new class ($this) implements MeshTransport {
            public function __construct(private readonly MeshWebTest $test)
            {
            }

            public function send(array $requests, int $timeoutSeconds): array
            {
                $out = [];
                foreach ($requests as $id => $request) {
                    $out[$id] = $this->test->answer($request['url'], $request['body']);
                }

                return $out;
            }
        };
    }

    /**
     * Antwort des nachgestellten Knotens wien.
     *
     * @return array{status: int, body: string, ms: int}|null
     */
    public function answer(string $url, string $body): ?array
    {
        if ($this->remote === null) {
            return null;
        }
        $payload = Envelope::open($body, base64_decode($this->key));
        $reply = ($this->remote)($url, $payload);

        return $reply === null ? null : [
            'status' => 200,
            'body' => Envelope::seal($reply, base64_decode($this->key)),
            'ms' => 4,
        ];
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function announcement(array $extra = []): array
    {
        return $extra + [
            'type' => 'hello',
            'from' => 'wien',
            'boot' => 'b1',
            'seq' => ++$this->remoteSeq,
            'routes' => [[
                'node' => 'wien', 'path' => [], 'cost' => 0, 'hops' => 0,
                'info' => [
                    'name' => 'Wien', 'ranges' => ['42'], 'guests' => [],
                    'sip' => ['host' => '10.0.0.12', 'port' => 5060, 'transport' => 'udp'],
                    'api' => 'https://10.0.0.12',
                ],
            ]],
            'datasets' => [],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function remoteHello(array $extra = []): string
    {
        return Envelope::seal($this->announcement($extra), base64_decode($this->key));
    }

    private function raw(string $path, string $body): Response
    {
        return $this->kernel->handle(new Request('POST', $path, [], [], ['REMOTE_ADDR' => '10.0.0.12'], body: $body));
    }

    private function login(): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => 'admin',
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
