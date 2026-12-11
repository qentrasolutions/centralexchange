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
use Tx9\Telephony\QueueCallbacks;

/**
 * Warteschlangen mit Rückruf: Einstellungen, Ablauf der Rückrufe (Anfordern, Einreihen
 * am alten Platz, Wiederholen, Verfallen), Live-Ansicht und Webclient.
 */
final class QueueCallbackWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $dir = '';
    private int $annaExt = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $anna = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insert->execute(['101', 'Anna Berger', $anna, '101-abcdef', 'SecretAnna1234567', '1234']);
        $this->annaExt = (int) $this->pdo()->lastInsertId();

        $this->dir = sys_get_temp_dir() . '/tx9-qcb-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var', 'callback'] as $sub) {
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
                'queue_callbacks' => ['spool_dir' => $this->dir . '/callback'],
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

    /**
     * @return array<string, string>
     */
    private function queueForm(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Kundendienst', 'number' => '600', 'strategy' => 'rrmemory', 'agent_ring_seconds' => '15',
            'wrapup_seconds' => '10', 'periodic_seconds' => '60', 'announce_position' => '1',
            'announce_frequency' => '60', 'announce_holdtime' => '1', 'max_wait_seconds' => '300',
            'fallback' => 'hangup:', 'callback_enabled' => '1', 'callback_key' => '2',
            'callback_offer_seconds' => '40', 'callback_attempts' => '2', 'callback_retry_seconds' => '60',
            'callback_expire_minutes' => '30', 'callback_permission' => 'mobile',
            'callback_caller_id' => '+43 1 2345678', 'members_on' => [(string) $this->annaExt],
        ];
    }

    private function createQueue(): int
    {
        $this->adminLogin();
        $response = $this->post('/queues/save', $this->queueForm());
        self::assertSame(303, $response->status, $response->body);

        return (int) $this->pdo()->query("SELECT id FROM queues WHERE number = '600'")->fetchColumn();
    }

    public function testCallbackSettingsAreSavedAndWrittenToAsterisk(): void
    {
        $this->adminLogin();
        self::assertSame(200, $this->get('/queues/edit')->status);
        self::assertSame(422, $this->post('/queues/save', $this->queueForm(['callback_caller_id' => 'abc']))->status);
        $id = $this->createQueue();

        $row = $this->pdo()->query("SELECT * FROM queues WHERE id = {$id}")->fetch();
        self::assertSame('+4312345678', $row['callback_caller_id']);
        self::assertSame('2', $row['callback_key']);
        self::assertSame(1, (int) $row['announce_holdtime']);

        $conf = (string) file_get_contents($this->dir . '/asterisk/queues.conf');
        self::assertStringContainsString("context=tx9-qcb-key-{$id}\n", $conf);
        self::assertStringContainsString("periodic-announce-frequency=40\n", $conf);
        self::assertStringContainsString("announce-holdtime=yes\n", $conf);
        $plan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("[tx9-qcb-key-{$id}]", $plan);
        self::assertStringContainsString($this->dir . '/callback/req-${TX9_CBUID}.txt', $plan);

        $list = $this->get('/queues');
        self::assertStringContainsString('Taste 2', $list->body);
        self::assertStringContainsString('href="/queues/live"', $list->body);
    }

    public function testCallbackIsQueuedAtOldPlaceRetriedAndCompleted(): void
    {
        $id = $this->createQueue();
        $callbacks = new QueueCallbacks($this->pdo(), $this->engine, $this->dir . '/callback');
        $now = time();
        $this->spool('req-1700.1.txt', "queue={$id}|number=+436641234567|caller=+436641234567|position=3"
            . "|waited=95|uniqueid=1700.1|end=1");
        // Gleiche Nummer nochmals: kein zweiter Rückruf; halb geschriebene Datei bleibt liegen
        $this->spool('req-1700.2.txt', "queue={$id}|number=06641234567|caller=|position=1|waited=5|uniqueid=1700.2|end=1");
        $this->spool('req-1700.3.txt', "queue={$id}|number=0699");

        $result = $callbacks->run($now);
        self::assertSame(1, $result['imported']);
        self::assertSame(1, $result['started']);
        self::assertFileExists($this->dir . '/callback/req-1700.3.txt');
        $row = $this->pdo()->query('SELECT * FROM queue_callbacks')->fetch();
        self::assertSame('06641234567', $row['number']);
        self::assertSame('queued', $row['status']);
        self::assertSame(95, (int) $row['waited_seconds']);
        $cb = (int) $row['id'];
        $originate = $this->engine->actions[array_key_last($this->engine->actions)];
        self::assertSame("Local/{$cb}-3-06641234567@tx9-qcb-wait-{$id}/n", $originate['channel']);
        self::assertSame("tx9-qcb-dial-{$id}", $originate['context']);
        self::assertSame("{$cb}-06641234567", $originate['exten']);

        // Agent hat angenommen, Anrufer hebt nicht ab: neuer Versuch nach 60 Sekunden, hinten in der Schlange
        $this->spool("dial-{$cb}.txt", 'answered=1|agent=101');
        $callbacks->run($now + 5);
        self::assertSame('calling', $this->callbackStatus($cb));
        $this->spool("dial-{$cb}.txt", 'answered=1|agent=101|dialstatus=NOANSWER|end=1');
        self::assertSame(1, $callbacks->run($now + 10)['retry']);
        self::assertSame('retry', $this->callbackStatus($cb));
        self::assertSame(0, $callbacks->run($now + 30)['started']);
        self::assertSame(1, $callbacks->run($now + 71)['started']);
        $originate = $this->engine->actions[array_key_last($this->engine->actions)];
        self::assertSame("Local/{$cb}-0-06641234567@tx9-qcb-wait-{$id}/n", $originate['channel']);

        $this->spool("agent-{$cb}.txt", '101');
        $this->spool("dial-{$cb}.txt", 'answered=1|agent=101|dialstatus=ANSWER|end=1');
        self::assertSame(1, $callbacks->run($now + 90)['done']);
        $row = $this->pdo()->query("SELECT * FROM queue_callbacks WHERE id = {$cb}")->fetch();
        self::assertSame('done', $row['status']);
        self::assertSame('101', $row['agent']);
        self::assertSame(2, (int) $row['attempts']);
        self::assertFileDoesNotExist($this->dir . "/callback/dial-{$cb}.txt");
        self::assertFileDoesNotExist($this->dir . "/callback/agent-{$cb}.txt");
    }

    public function testCallbackExpiresAndFailsAfterLastAttempt(): void
    {
        $id = $this->createQueue();
        $callbacks = new QueueCallbacks($this->pdo(), $this->engine, $this->dir . '/callback');
        $now = time();
        $this->spool('req-1.1.txt', "queue={$id}|number=0316123456|caller=0316123456|position=1|waited=1|uniqueid=1.1|end=1");
        $this->spool('req-1.2.txt', "queue={$id}|number=0512123456|caller=0512123456|position=2|waited=1|uniqueid=1.2|end=1");
        $callbacks->run($now);
        [$first, $second] = $this->pdo()->query('SELECT id FROM queue_callbacks ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);

        // Kein Agent in 30 Minuten frei
        $this->spool("wait-{$first}.txt", 'queuestatus=TIMEOUT|end=1');
        self::assertSame(1, $callbacks->run($now + 1800)['failed']);
        self::assertSame('failed', $this->callbackStatus((int) $first));

        // Zwei Versuche besetzt: danach nicht erreicht
        $this->spool("dial-{$second}.txt", 'answered=1|agent=101|dialstatus=BUSY|end=1');
        $callbacks->run($now + 10);
        $callbacks->run($now + 80);
        $this->spool("dial-{$second}.txt", 'answered=1|agent=101|dialstatus=BUSY|end=1');
        self::assertSame(1, $callbacks->run($now + 90)['failed']);
        $row = $this->pdo()->query("SELECT * FROM queue_callbacks WHERE id = {$second}")->fetch();
        self::assertSame('failed', $row['status']);
        self::assertSame('Besetzt.', $row['error']);

        // „Jetzt erneut“ fängt wieder bei null Versuchen an
        self::assertTrue($callbacks->retryNow((int) $second));
        self::assertSame('retry', $this->callbackStatus((int) $second));
    }

    public function testLiveViewShowsWaitingCallersAgentsAndCallbacks(): void
    {
        $id = $this->createQueue();
        $this->pdo()->prepare(
            "INSERT INTO queue_callbacks (queue_id, number, position, status, attempts, started_at, uniqueid, created_at)"
            . " VALUES (?, '06641234567', 2, 'queued', 1, UTC_TIMESTAMP(), '42.1', UTC_TIMESTAMP())",
        )->execute([$id]);
        $cb = (int) $this->pdo()->lastInsertId();
        $this->engine->queueState = ["tx9-queue-{$id}" => [
            'waiting' => 2, 'longest_wait' => 95, 'completed' => 7, 'abandoned' => 1, 'holdtime' => 40,
            'talktime' => 120,
            'agents' => [[
                'name' => '101', 'interface' => 'Local/101@tx9-agent/n', 'status' => '1', 'paused' => false,
                'calls' => 4, 'in_call' => false, 'last_call' => 1_800_000_000, 'dynamic' => false,
            ]],
            'callers' => [
                ['position' => 1, 'number' => '0316999', 'name' => 'Huber', 'wait' => 95,
                    'channel' => 'PJSIP/tx9-trunk-1-0001'],
                ['position' => 2, 'number' => '06641234567', 'name' => 'Rückruf 06641234567', 'wait' => 3,
                    'channel' => "Local/{$cb}-2-06641234567@tx9-qcb-wait-{$id}-0002;2"],
            ],
        ]];

        $page = $this->get('/queues/live');
        self::assertSame(200, $page->status, $page->body);
        self::assertStringContainsString('Kundendienst', $page->body);
        self::assertStringContainsString('0316999', $page->body);
        self::assertStringContainsString('Anna Berger', $page->body);
        self::assertStringContainsString('1:35', $page->body);
        self::assertStringContainsString('an Platz 2 eingereiht', $page->body);
        $partial = $this->get('/queues/live?partial=1&queue=' . $id);
        self::assertSame(200, $partial->status);
        self::assertStringContainsString('Rückruf', json_decode($partial->body, true)['html']);

        $response = $this->post('/queues/live/action', ['action' => 'pause', 'queue_id' => (string) $id, 'agent' => '101']);
        self::assertSame(303, $response->status);
        self::assertContains(
            ['action' => 'QueuePause', 'queue' => "tx9-queue-{$id}", 'interface' => 'Local/101@tx9-agent/n', 'paused' => '1'],
            $this->engine->actions,
        );
        $response = $this->post('/queues/live/action', ['action' => 'cancel', 'id' => (string) $cb]);
        self::assertSame(303, $response->status);
        self::assertSame('cancelled', $this->callbackStatus($cb));
        self::assertSame(["Local/{$cb}-2-06641234567@tx9-qcb-wait-{$id}-"], $this->engine->hungUp);
        // Abgebrochen lässt sich nicht nochmals abbrechen
        $this->post('/queues/live/action', ['action' => 'cancel', 'id' => (string) $cb]);
        self::assertStringContainsString('lässt sich gerade nicht ändern', $this->get('/queues/live')->body);
    }

    public function testWebclientShowsCallbacksAndAgentCanPause(): void
    {
        $id = $this->createQueue();
        $this->pdo()->prepare(
            "INSERT INTO queue_callbacks (queue_id, number, status, uniqueid, created_at)"
            . " VALUES (?, '0316123', 'waiting', '7.1', UTC_TIMESTAMP())",
        )->execute([$id]);
        $this->session = new ArraySession();
        $this->kernelLogin('anna', 'geheim-123');

        $queues = json_decode($this->get('/app/api/queues')->body, true)['queues'];
        self::assertSame(1, $queues[0]['callbacks']);
        self::assertTrue($queues[0]['static']);
        $response = $this->post('/app/api/queues/pause', ['queue_id' => (string) $id, 'paused' => '1']);
        self::assertSame(200, $response->status, $response->body);
        self::assertContains(
            ['action' => 'QueuePause', 'queue' => "tx9-queue-{$id}", 'interface' => 'Local/101@tx9-agent/n', 'paused' => '1'],
            $this->engine->actions,
        );
    }

    private function callbackStatus(int $id): string
    {
        return (string) $this->pdo()->query("SELECT status FROM queue_callbacks WHERE id = {$id}")->fetchColumn();
    }

    private function spool(string $name, string $content): void
    {
        file_put_contents($this->dir . '/callback/' . $name, $content);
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

    private function kernelLogin(string $login, string $password): void
    {
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => ['config_dir' => $this->dir . '/asterisk', 'sounds_dir' => $this->dir . '/sounds'],
                'queue_callbacks' => ['spool_dir' => $this->dir . '/callback'],
                'tls_dir' => $this->dir,
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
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
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }

        return $this->kernel->handle(new Request('GET', $path, $query, [], ['HTTP_HOST' => 'pbx.example.at']));
    }
}
