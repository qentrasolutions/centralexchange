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
use Tx9\Mail\EmergencyNotifier;
use Tx9\Mail\MailQueue;
use Tx9\Mail\MailSettings;
use Tx9\Mail\Mailer;
use Tx9\Telephony\InternalNumbers;
use Tx9\Webclient\Team;
use InvalidArgumentException;

/**
 * Notrufnummern: Verwaltung, Vorlagen, Reihenfolge, Wählplan und Benachrichtigung.
 */
final class EmergencyNumbersWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('DELETE FROM emergency_numbers');
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        (new UserRepository($this->pdo()))
            ->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);

        $this->dir = sys_get_temp_dir() . '/tx9-emergency-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'spool'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->session = new ArraySession();
        $this->engine = new FakeEngine();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                ],
                'mail_spool_dir' => $this->dir . '/spool',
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
        // Grundausstattung wie nach der Migration für die übrigen Tests
        if (self::$pdo !== null) {
            $this->pdo()->exec('DELETE FROM emergency_numbers');
            $this->pdo()->exec(
                "INSERT INTO emergency_numbers (name, number, position) VALUES ('Euronotruf', '112', 10),"
                . " ('Feuerwehr', '122', 20), ('Polizei', '133', 30), ('Rettung', '144', 40),"
                . " ('Bergrettung', '140', 50), ('Ärztenotdienst', '141', 60), ('Gasnotruf', '128', 70),"
                . " ('Rat auf Draht', '147', 80)",
            );
        }
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testMigrationKeepsTheBuiltInNumbers(): void
    {
        // setUp leert die Tabelle; die Migration selbst hat die bisherigen Nummern übernommen
        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/0022_emergency_numbers.sql');
        foreach (['112', '122', '128', '133', '140', '141', '144', '147'] as $number) {
            self::assertStringContainsString("'{$number}'", $migration);
        }
    }

    public function testCreateTemplateOrderAndDialplan(): void
    {
        $this->login();
        $this->pdo()->exec("INSERT INTO trunks (id, name, host, is_emergency_trunk) VALUES (11, 'NETPLANET', 'sip.netplanet.at', 1)");
        $this->pdo()->exec("INSERT INTO trunks (id, name, host, priority) VALUES (12, 'A1', 'sip.a1.net', 20)");
        $this->pdo()->exec(
            'INSERT INTO extensions (id, number, display_name, sip_username, sip_secret)'
            . " VALUES (5, '200', 'Empfang', 'ext200', 'GeheimGeheimGeheim1234')",
        );

        self::assertSame(200, $this->get('/emergency-numbers')->status);
        self::assertStringNotContainsString('Vorlagen', $this->get('/emergency-numbers')->body);
        self::assertSame(200, $this->get('/emergency-numbers/edit')->status);

        $response = $this->post('/emergency-numbers/save', [
            'name' => 'Rettung',
            'number' => '144',
            'enabled' => '1',
            'position' => '10',
            'caller_id' => '+43 1 234567',
            'trunk1_id' => '12',
            'trunk2_id' => '12',
            'trunk3_id' => '',
            'trunk4_id' => '11',
            'trunk5_id' => '',
            'notify' => '1',
            'notify_emails' => 'empfang@example.at; erste-hilfe@example.at',
            'notify_extensions_on' => ['5'],
        ]);
        self::assertSame(303, $response->status, $response->body);
        $row = $this->pdo()->query("SELECT * FROM emergency_numbers WHERE number = '144'")->fetch();
        self::assertSame('+431234567', $row['caller_id']);
        // Doppelte entfernt, Lücken geschlossen
        self::assertSame([12, 11, null], [
            $row['trunk1_id'] === null ? null : (int) $row['trunk1_id'],
            $row['trunk2_id'] === null ? null : (int) $row['trunk2_id'],
            $row['trunk3_id'],
        ]);
        self::assertSame('empfang@example.at, erste-hilfe@example.at', $row['notify_emails']);

        // Eine Notrufnummer darf keine interne Nummer überdecken – und umgekehrt
        $response = $this->post('/emergency-numbers/save', ['name' => 'X', 'number' => '200', 'position' => '20']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('schon intern vergeben', $response->body);
        try {
            (new InternalNumbers($this->pdo()))->assertFree('144', 'ring_groups', null);
            self::fail('144 als interne Nummer angenommen');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Notrufnummer', $e->getMessage());
        }

        // Weitere Nummern frei eintragen
        foreach (['112' => 20, '133' => 30] as $number => $position) {
            $response = $this->post('/emergency-numbers/save', [
                'name' => 'Notruf ' . $number,
                'number' => (string) $number,
                'position' => (string) $position,
                'trunk1_id' => '',
            ]);
            self::assertSame(303, $response->status, $response->body);
        }
        $id112 = (int) $this->pdo()->query("SELECT id FROM emergency_numbers WHERE number = '112'")->fetchColumn();

        // Nach oben
        $response = $this->post('/emergency-numbers/bulk', ['action' => 'up', 'ids' => [(string) $id112]]);
        self::assertSame(303, $response->status);
        $order = $this->pdo()->query('SELECT number FROM emergency_numbers ORDER BY position, id')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['112', '144', '133'], $order);

        // Deaktivieren: 133 ist dann keine Notrufnummer mehr im Wählplan
        $id133 = (int) $this->pdo()->query("SELECT id FROM emergency_numbers WHERE number = '133'")->fetchColumn();
        $this->post('/emergency-numbers/bulk', ['action' => 'disable', 'ids' => [(string) $id133]]);
        $plan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("exten => 0144,1,Goto(tx9-emergency,144,1)\n", $plan);
        self::assertStringNotContainsString('exten => 133,1,Goto(tx9-emergency', $plan);
        self::assertStringContainsString('Set(TX9_OUTBOUND_CID=+431234567)', $plan);
        self::assertStringContainsString($this->dir . '/spool/emergency-${TX9_EUID}.call', $plan);
    }

    public function testAtMostTenNumbers(): void
    {
        $this->login();
        for ($i = 0; $i < 10; $i++) {
            $this->pdo()->exec("INSERT INTO emergency_numbers (name, number) VALUES ('N{$i}', '19{$i}')");
        }
        self::assertStringNotContainsString('/emergency-numbers/edit"', $this->get('/emergency-numbers')->body);
        $response = $this->post('/emergency-numbers/save', ['name' => 'Elf', 'number' => '1999', 'position' => '10']);
        self::assertNotSame(303, $response->status);
        self::assertSame(10, (int) $this->pdo()->query('SELECT COUNT(*) FROM emergency_numbers')->fetchColumn());

        // Bearbeiten geht weiter
        $id = (int) $this->pdo()->query("SELECT id FROM emergency_numbers WHERE number = '190'")->fetchColumn();
        $response = $this->post('/emergency-numbers/save', [
            'id' => (string) $id, 'name' => 'Neu', 'number' => '190', 'position' => '10',
        ]);
        self::assertSame(303, $response->status, $response->body);
    }

    public function testNotifierRecordsEventMailsAndWebclientSeesTheCall(): void
    {
        $this->pdo()->exec(
            'INSERT INTO extensions (id, number, display_name, sip_username, sip_secret)'
            . " VALUES (5, '200', 'Empfang', 'ext200', 'GeheimGeheimGeheim1234'),"
            . " (6, '201', 'Max Muster', 'ext201', 'GeheimGeheimGeheim1234')",
        );
        $this->pdo()->exec(
            "INSERT INTO emergency_numbers (id, name, number, notify, notify_emails) VALUES (3, 'Rettung', '144', 1, 'empfang@example.at')",
        );
        $this->pdo()->exec('INSERT INTO emergency_number_notify (emergency_number_id, extension_id) VALUES (3, 5)');

        $spool = $this->dir . '/spool';
        file_put_contents($spool . '/emergency-1765141200.42.call', "1|1765141200|3|201|201|1765141200.42\n");
        file_put_contents($spool . '/emergency-kaputt.call', "Unsinn\n");
        $mailer = new Mailer(
            MailSettings::fromSettings([
                'mail_enabled' => '1',
                'mail_host' => 'smtp.example.at',
                'mail_from' => 'tx9@example.at',
            ]),
            new MailQueue($spool),
        );
        $events = new EventLog($this->pdo());
        $count = (new EmergencyNotifier($this->pdo(), $mailer, $events, $spool))->run();

        self::assertSame(1, $count);
        self::assertSame([], glob($spool . '/*.call'));
        $event = $events->latest(1)[0];
        self::assertSame('error', $event['severity']);
        self::assertStringContainsString('144 Rettung', (string) $event['message']);
        self::assertStringContainsString('Max Muster (Nebenstelle 201)', (string) $event['message']);
        $mails = glob($spool . '/*.eml') ?: [];
        self::assertCount(1, $mails);
        $mail = (string) file_get_contents($mails[0]);
        self::assertStringContainsString('To: empfang@example.at', $mail);

        // Webclient: nur Nebenstellen, die den Notruf melden sollen
        $this->engine->emergencyCalls = [
            ['number' => '144', 'extension' => '201', 'caller' => '+431234567', 'duration' => 35, 'uniqueid' => '1.2'],
            ['number' => '112', 'extension' => '201', 'caller' => '', 'duration' => 3, 'uniqueid' => '1.3'],
        ];
        $team = new Team($this->pdo(), $this->engine, $this->dir . '/cache/states.json');
        $calls = $team->emergencyCalls(5);
        self::assertCount(1, $calls);
        self::assertSame('Max Muster (201)', $calls[0]['who']);
        self::assertSame('Rettung', $calls[0]['label']);
        self::assertSame([], (new Team($this->pdo(), $this->engine, $this->dir . '/cache2/states.json'))->emergencyCalls(6));
    }

    private function login(): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => $this->token(),
            'login' => 'admin',
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function token(): string
    {
        return (new Csrf($this->session))->token();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(string $path, array $data): Response
    {
        return $this->kernel->handle(new Request('POST', $path, [], $data + ['_csrf' => $this->token()]));
    }

    private function get(string $path): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }

        return $this->kernel->handle(new Request('GET', $path, $query));
    }
}
