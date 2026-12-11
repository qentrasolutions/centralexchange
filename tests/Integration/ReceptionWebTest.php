<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use DateTimeImmutable;
use Tx9\Auth\Role;
use Tx9\Auth\UserRepository;
use Tx9\Dashboard\SystemMetrics;
use Tx9\Http\ArraySession;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Kernel;
use Tx9\Reception\WakeupCalls;
use Tx9\Reception\WakeupSettings;

/**
 * Empfang: Vermittlungsplatz (Gespräche, Weiterverbinden, Parken, Auflegen)
 * und Weckrufe vom Stellen über Anruf, Schlummern und Wiederholung bis zur
 * Meldung „nicht bestätigt“.
 */
final class ReceptionWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $dir = '';
    private int $annaExt = 0;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'wakeup\\_%'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $empfang = $users->create('empfang', 'empfang@example.at', 'Eva Empfang', 'geheim-123', Role::Reception);
        $anna = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insert->execute(['100', 'Empfang', $empfang, '100-zentrale', 'SecretEva12345678', '1234']);
        $insert->execute(['101', 'Anna Berger', $anna, '101-abcdef', 'SecretAnna1234567', '1234']);
        $this->annaExt = (int) $this->pdo()->lastInsertId();

        $this->dir = sys_get_temp_dir() . '/tx9-rx-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->now = new DateTimeImmutable('2026-12-11 22:00:00');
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
                'clock' => fn (): DateTimeImmutable => $this->now,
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

    public function testOnlyReceptionAndAdminsSeeTheView(): void
    {
        $this->webLogin('anna', 'geheim-123');
        self::assertStringNotContainsString('data-nav="reception"', $this->get('/app')->body);
        self::assertSame(403, $this->get('/app/api/reception')->status);
        self::assertSame(403, $this->post('/app/api/wakeup/save', ['extension_id' => (string) $this->annaExt, 'time' => '06:30'])->status);
        $boot = json_decode($this->get('/app/api/bootstrap')->body, true);
        self::assertFalse($boot['user']['reception']);

        $this->session = new ArraySession();
        $this->rebuildKernel();
        $this->webLogin('empfang', 'geheim-123');
        $page = $this->get('/app')->body;
        self::assertStringContainsString('data-nav="reception"', $page);
        self::assertStringContainsString('data-start-view="reception"', $page);
        $boot = json_decode($this->get('/app/api/bootstrap')->body, true);
        self::assertTrue($boot['user']['reception']);
        self::assertSame('**', $boot['extension']['pickup_code']);
        $state = json_decode($this->get('/app/api/reception')->body, true);
        self::assertSame('never', $state['wakeup']['runner']);
    }

    public function testSwitchboardTransfersParksAndHangsUpOwnCallsOnly(): void
    {
        $this->engine->channels = [
            $this->channel('PJSIP/100-zentrale-web-0000000a', 'Up', '0664123456', 'Kunde Maier', 75, 'b1'),
            $this->channel('PJSIP/tx9-trunk-1-0000000b', 'Up', '100', 'Empfang', 75, 'b1'),
            $this->channel('PJSIP/101-abcdef-0000000c', 'Up', '102', '', 30, 'b2'),
        ];
        $this->webLogin('empfang', 'geheim-123');
        $state = json_decode($this->get('/app/api/reception')->body, true);
        self::assertCount(1, $state['calls']['mine']);
        self::assertSame('PJSIP/100-zentrale-web-0000000a', $state['calls']['mine'][0]['channel']);
        self::assertSame('Kunde Maier', $state['calls']['mine'][0]['name']);
        self::assertSame('up', $state['calls']['mine'][0]['state']);
        self::assertSame(['with' => 'Kunde Maier 0664123456', 'duration' => 75], $state['calls']['busy']['100']);
        self::assertSame(['with' => '102', 'duration' => 30], $state['calls']['busy']['101']);

        $mine = 'PJSIP/100-zentrale-web-0000000a';
        $response = $this->post('/app/api/reception/action', ['action' => 'transfer', 'channel' => $mine, 'target' => '101']);
        self::assertSame(200, $response->status, $response->body);
        self::assertSame(
            ['action' => 'BlindTransfer', 'channel' => $mine, 'context' => 'tx9-internal', 'exten' => '101'],
            end($this->engine->actions),
        );
        $this->post('/app/api/reception/action', ['action' => 'park', 'channel' => $mine]);
        self::assertSame('*0', end($this->engine->actions)['exten']);
        $this->post('/app/api/reception/action', ['action' => 'hangup', 'channel' => $mine]);
        self::assertSame(['action' => 'Hangup', 'channel' => $mine], end($this->engine->actions));

        // Fremde Gespräche und Unsinn als Ziel lehnt die Anlage gar nicht erst an
        $count = count($this->engine->actions);
        self::assertSame(422, $this->post('/app/api/reception/action', [
            'action' => 'transfer', 'channel' => 'PJSIP/101-abcdef-0000000c', 'target' => '100',
        ])->status);
        self::assertSame(422, $this->post('/app/api/reception/action', [
            'action' => 'transfer', 'channel' => $mine, 'target' => '101,s,1)',
        ])->status);
        self::assertSame(422, $this->post('/app/api/reception/action', ['action' => 'kick', 'channel' => $mine])->status);
        self::assertCount($count, $this->engine->actions);
    }

    public function testWakeupLifecycle(): void
    {
        $this->webLogin('empfang', 'geheim-123');
        $ext = (string) $this->annaExt;
        self::assertSame(422, $this->post('/app/api/wakeup/save', ['extension_id' => $ext, 'time' => '25:00'])->status);
        self::assertSame(422, $this->post('/app/api/wakeup/save', [
            'extension_id' => $ext, 'time' => '06:30', 'date' => '2026-12-11',
        ])->status, 'liegt in der Vergangenheit');
        self::assertSame(422, $this->post('/app/api/wakeup/save', ['extension_id' => '999999', 'time' => '06:30'])->status);

        $response = $this->post('/app/api/wakeup/save', [
            'extension_id' => $ext, 'time' => '6:30', 'repeat' => 'once', 'note' => 'Zimmer 12',
        ]);
        self::assertSame(200, $response->status, $response->body);
        $saved = json_decode($response->body, true);
        self::assertSame('2026-12-12 06:30:00', $saved['due_at'], 'ohne Datum: nächster Morgen');
        $id = (int) $saved['id'];
        $state = json_decode($this->get('/app/api/reception')->body, true);
        self::assertSame('Anna Berger', $state['wakeups'][0]['name']);
        self::assertSame('06:30', $state['wakeups'][0]['time']);
        self::assertSame('scheduled', $state['wakeups'][0]['status']);

        $calls = new WakeupCalls($this->pdo(), $this->engine);
        $settings = WakeupSettings::fromSettings([]);
        self::assertSame(0, $calls->run(new DateTimeImmutable('2026-12-12 06:29:00'), $settings)['called']);

        // 06:30: Anruf über alle Geräte, Ergebnis kommt über die Asterisk-Datenbank
        self::assertSame(1, $calls->run(new DateTimeImmutable('2026-12-12 06:30:02'), $settings)['called']);
        $originate = end($this->engine->actions);
        self::assertSame('Local/101@tx9-wakeup-ring/n', $originate['channel']);
        self::assertSame('tx9-wakeup', $originate['context']);
        self::assertSame(['TX9_WAKEUP' => (string) $id], $originate['variables']);
        self::assertSame('calling', $calls->find($id)['status']);

        // Taste 2: Schlummern, nach 10 Minuten noch einmal
        $this->engine->database['tx9-wakeup/' . $id] = 'snooze';
        self::assertSame(1, $calls->run(new DateTimeImmutable('2026-12-12 06:31:00'), $settings)['snoozed']);
        self::assertSame('2026-12-12 06:41:00', $calls->find($id)['due_at']);
        self::assertArrayNotHasKey('tx9-wakeup/' . $id, $this->engine->database);
        self::assertSame(1, $calls->run(new DateTimeImmutable('2026-12-12 06:41:00'), $settings)['called']);

        // Taste 1: bestätigt
        $this->engine->database['tx9-wakeup/' . $id] = 'confirmed';
        self::assertSame(1, $calls->run(new DateTimeImmutable('2026-12-12 06:42:00'), $settings)['confirmed']);
        $row = $calls->find($id);
        self::assertSame(['done', 'confirmed'], [$row['status'], $row['result']]);

        // Stornieren geht nur, solange er offen ist; Entfernen erst danach
        self::assertSame(422, $this->post('/app/api/wakeup/action', ['action' => 'cancel', 'id' => (string) $id])->status);
        self::assertSame(200, $this->post('/app/api/wakeup/action', ['action' => 'dismiss', 'id' => (string) $id])->status);
        self::assertNull($calls->find($id));
    }

    public function testUnansweredWakeupIsRetriedThenMissedAndRecurringOnesContinue(): void
    {
        $this->pdo()->exec("INSERT INTO settings (name, value) VALUES ('wakeup_attempts', '2'), ('wakeup_retry_minutes', '5')"
            . ' ON DUPLICATE KEY UPDATE value = VALUES(value)');
        $settings = WakeupSettings::fromSettings(['wakeup_attempts' => '2', 'wakeup_retry_minutes' => '5']);
        $calls = new WakeupCalls($this->pdo(), $this->engine, new \Tx9\Event\EventLog($this->pdo()));
        $friday = new DateTimeImmutable('2026-12-11 20:00:00'); // Freitag
        $id = $calls->create($this->annaExt, '07:00', '', 'weekdays', '', null, $friday);
        self::assertSame('2026-12-14 07:00:00', $calls->find($id)['due_at'], 'werktags: Montag');

        $calls->run(new DateTimeImmutable('2026-12-14 07:00:01'), $settings);
        self::assertSame(0, $calls->run(new DateTimeImmutable('2026-12-14 07:01:00'), $settings)['retried'], 'klingelt noch');
        self::assertSame(1, $calls->run(new DateTimeImmutable('2026-12-14 07:02:01'), $settings)['retried']);
        self::assertSame('2026-12-14 07:05:01', $calls->find($id)['due_at']);
        $calls->run(new DateTimeImmutable('2026-12-14 07:05:01'), $settings);
        self::assertSame(2, (int) $calls->find($id)['attempts']);
        self::assertSame(1, $calls->run(new DateTimeImmutable('2026-12-14 07:08:00'), $settings)['missed']);

        $row = $calls->find($id);
        self::assertSame(['scheduled', 'missed', '2026-12-15 07:00:00', 0], [
            $row['status'], $row['result'], $row['due_at'], (int) $row['attempts'],
        ]);
        $event = $this->pdo()->query("SELECT message FROM event_log WHERE event_code = 'TX9-8001'")->fetchColumn();
        self::assertStringContainsString('101', (string) $event);

        // Server war aus: über 30 Minuten zu spät wird nicht mehr geweckt
        $stats = $calls->run(new DateTimeImmutable('2026-12-15 08:00:00'), $settings);
        self::assertSame([0, 1], [$stats['called'], $stats['missed']]);
        self::assertSame('2026-12-16 07:00:00', $calls->find($id)['due_at']);
        self::assertTrue($calls->cancel($id));
        self::assertSame('cancelled', $calls->find($id)['status']);
    }

    public function testSettingsPageWritesDialplan(): void
    {
        $this->adminLogin();
        $page = $this->get('/settings/wakeup');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('noch nie gelaufen', $page->body);
        self::assertStringContainsString('wakeup:run &gt;&gt;/var/log/tx9-telephony.log', $page->body);
        $this->pdo()->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
            ->execute(['wakeup_last_run', gmdate('Y-m-d H:i:s')]);
        self::assertStringNotContainsString('Der Dienst läuft nicht', $this->get('/settings/wakeup')->body);
        self::assertSame(422, $this->post('/settings/wakeup', [
            'attempts' => '0', 'retry_minutes' => '5', 'snooze_minutes' => '10', 'ring_seconds' => '45',
        ])->status);
        $response = $this->post('/settings/wakeup', [
            'attempts' => '4', 'retry_minutes' => '3', 'snooze_minutes' => '9', 'ring_seconds' => '30', 'prompt_id' => '0',
        ]);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame(4, WakeupSettings::fromSettings((new \Tx9\Settings\SettingsRepository($this->pdo()))->all())->attempts);
        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("[tx9-wakeup-ring]\n", $dialplan);
        self::assertStringContainsString(
            'exten => 101,1,Set(CALLERID(all)="Weckruf" <101>)',
            $dialplan,
        );
        self::assertStringContainsString('Dial(PJSIP/101-abcdef&PJSIP/101-abcdef-web,30)', $dialplan);
        self::assertStringContainsString('Set(DB(tx9-wakeup/${TX9_WAKEUP_ID})=confirmed)', $dialplan);
        self::assertStringContainsString('Read(TX9_KEY,this-is-yr-wakeup-call&to-confirm-wakeup&press-1,1,,1,6)', $dialplan);
    }

    /**
     * @return array<string, mixed>
     */
    private function channel(string $name, string $state, string $number, string $callerName, int $duration, string $bridge): array
    {
        return [
            'channel' => $name, 'state' => $state, 'caller_number' => '', 'caller_name' => '',
            'connected_number' => $number, 'connected_name' => $callerName, 'duration' => $duration,
            'bridge' => $bridge, 'context' => 'tx9-internal', 'exten' => '', 'uniqueid' => '1.1',
        ];
    }

    private function rebuildKernel(): void
    {
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => ['config_dir' => $this->dir . '/asterisk', 'sounds_dir' => $this->dir . '/sounds'],
                'tls_dir' => $this->dir,
                'clock' => fn (): DateTimeImmutable => $this->now,
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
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

    private function webLogin(string $login, string $password): void
    {
        $this->get('/app/login');
        $response = $this->kernel->handle(new Request('POST', '/app/login', [], [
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
        $token = (new Csrf($this->session))->token();

        return $this->kernel->handle(new Request(
            'POST',
            $path,
            [],
            $data + ['_csrf' => $token],
            ['HTTP_HOST' => 'pbx.example.at', 'HTTP_X_CSRF_TOKEN' => $token],
        ));
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path, [], [], ['HTTP_HOST' => 'pbx.example.at']));
    }
}
