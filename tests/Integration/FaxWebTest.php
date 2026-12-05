<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Event\EventLog;
use Cenx\Fax\FaxJobs;
use Cenx\Fax\FaxService;
use Cenx\Fax\MailToFax;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;
use Cenx\Mail\MailQueue;
use Cenx\Mail\Mailer;
use Cenx\Mail\MailSettings;
use Cenx\Settings\SettingsRepository;

/**
 * Fax: Faxboxen im Admin, Ziel eingehender Regeln, T.38 am Trunk, Versand
 * aus dem Webclient mit Berechtigungen, Faxdienst (Empfang, Versand,
 * Wiederholung, E-Mail) und Mail-to-Fax.
 */
final class FaxWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private FakeFaxConverter $converter;
    private string $dir = '';
    private int $annaExt = 0;
    private int $annaId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash' OR name LIKE 'fax\\_%'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $this->annaId = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $ben = $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insert->execute(['101', 'Anna Berger', $this->annaId, '101-abcdef', 'SecretAnna1234567', '1234']);
        $this->annaExt = (int) $this->pdo()->lastInsertId();
        $insert->execute(['102', 'Ben Huber', $ben, '102-ghijkl', 'SecretBen12345678', '1234']);
        $this->pdo()->exec(
            "INSERT INTO trunks (id, name, host, auth_mode, username, secret, codecs)"
            . " VALUES (5, 'Provider', 'sip.example.at', 'register', 'user5', 'pass5pass5', 'alaw')",
        );

        $this->dir = sys_get_temp_dir() . '/cenx-fax-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var', 'spool/in', 'spool/out', 'archive', 'mail'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->session = new ArraySession();
        $this->engine = new FakeEngine();
        $this->converter = new FakeFaxConverter();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                ],
                'fax' => ['spool_dir' => $this->dir . '/spool', 'archive_dir' => $this->dir . '/archive'],
                'fax_converter' => $this->converter,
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

    public function testFaxBoxIsInboundDestinationAndWritesDialplan(): void
    {
        $this->adminLogin();
        self::assertSame(200, $this->get('/fax')->status);
        self::assertSame(200, $this->get('/fax/edit')->status);
        $box = [
            'name' => 'Buchhaltung', 'number' => '790', 'station_id' => '+43 1 234-5678', 'email' => 'fax@example.at',
            'may_send' => '1', 'header' => 'Müller GmbH', 'caller_id' => '', 'permission' => 'national',
            'members_on' => [(string) $this->annaExt],
        ];
        self::assertSame(422, $this->post('/fax/save', ['number' => '101'] + $box)->status, 'Nummer vergeben');
        self::assertSame(422, $this->post('/fax/save', ['email' => 'kein-mail'] + $box)->status);
        self::assertSame(
            422,
            $this->post('/fax/save', ['email' => '', 'members_on' => []] + $box)->status,
            'ohne Empfänger kommt kein Fax an',
        );
        self::assertSame(303, $this->post('/fax/save', $box)->status);
        $row = $this->pdo()->query('SELECT * FROM fax_boxes')->fetch();
        self::assertSame('+43 1 2345678', $row['station_id']);
        self::assertSame('Mueller GmbH', $row['header']);
        $boxId = (int) $row['id'];

        // Eingehende Regel mit Ziel Faxbox, T.38 am Trunk
        self::assertStringContainsString('fax:' . $boxId, $this->get('/inbound-rules/edit')->body);
        self::assertSame(303, $this->post('/inbound-rules/save', [
            'number' => '+4312345699', 'description' => 'Fax', 'trunk_id' => '5',
            'destination' => 'fax:' . $boxId, 'closed' => 'hangup', 'enabled' => '1',
        ])->status);
        $trunk = $this->pdo()->query('SELECT * FROM trunks WHERE id = 5')->fetch();
        $response = $this->post('/trunks/save', [
            'id' => '5',
            'name' => 'Provider', 'host' => 'sip.example.at', 'port' => '5060', 'transport' => 'udp',
            'codecs' => 'alaw', 'enabled' => '1', 'auth_mode' => 'register', 'username' => 'user5',
            'priority' => (string) $trunk['priority'], 'dial_format' => 'national', 't38' => '1',
        ]);
        self::assertSame(303, $response->status, strip_tags($response->body));

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("exten => +4312345699,1,NoOp(Durchwahl Fax)\n same => n,Goto(cenx-faxbox-{$boxId},s,1)", $dialplan);
        self::assertStringContainsString("exten => 790,1,Goto(cenx-faxbox-{$boxId},s,1)", $dialplan);
        self::assertStringContainsString('Set(FAXOPT(localstationid)=+43 1 2345678)', $dialplan);
        self::assertStringContainsString('Set(FAXOPT(headerinfo)=Mueller GmbH)', $dialplan);
        self::assertStringContainsString('ReceiveFax(${CENX_FAXBASE}.tif,f)', $dialplan);
        self::assertStringContainsString($this->dir . '/spool/in/fax-${CENX_FAXBOX}-', $dialplan);
        self::assertStringContainsString("[cenx-faxdial-{$boxId}]", $dialplan);
        self::assertStringContainsString('Set(CENX_PERM=1)', $dialplan);
        $pjsip = (string) file_get_contents($this->dir . '/asterisk/pjsip.conf');
        self::assertStringContainsString("t38_udptl=yes\n", $pjsip);

        // Box in Verwendung: nicht löschen
        self::assertSame(303, $this->post('/fax/delete', ['id' => (string) $boxId])->status);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM fax_boxes')->fetchColumn());
    }

    public function testWebclientSendsOnlyFromOwnBoxesAndServiceRetriesAndReports(): void
    {
        $boxId = $this->createBox(['email' => 'fax@example.at']);
        $this->enableMail();

        // Ben ist kein Mitglied: sieht nichts und darf nicht senden
        $this->webLogin('ben', 'geheim-456');
        self::assertSame([], $this->json($this->get('/app/api/fax'))['boxes']);
        $pdf = $this->pdf();
        self::assertSame(403, $this->upload($boxId, '0316123456', $pdf)->status);

        $this->session = new ArraySession();
        $this->rebuildKernel();
        $this->webLogin('anna', 'geheim-123');
        $list = $this->json($this->get('/app/api/fax'));
        self::assertSame('Buchhaltung', $list['boxes'][0]['name']);
        self::assertSame(422, $this->upload($boxId, '101', $pdf)->status, 'interne Nummer');
        $notPdf = $this->dir . '/x.pdf';
        file_put_contents($notPdf, 'hallo');
        self::assertSame(422, $this->upload($boxId, '0316123456', $notPdf)->status);
        $sent = $this->json($this->upload($boxId, '+49 30 1234567', $pdf));
        self::assertSame('queued', $sent['job']['status']);
        self::assertSame('004930123456' . '7', $sent['job']['number']);
        $id = (int) $sent['job']['id'];
        self::assertFileExists($this->dir . '/spool/out/job-' . $id . '.tif');
        self::assertSame(200, $this->get('/app/fax/file?id=' . $id)->status);

        // Erster Versuch: besetzt, dann Wiederholung
        $service = $this->service();
        $now = time();
        self::assertSame(1, $service->run($now)['started']);
        $originate = end($this->engine->actions);
        self::assertSame("Local/{$id}-00493012345" . "67@cenx-faxdial-{$boxId}", $originate['channel']);
        self::assertSame('cenx-faxout-' . $boxId, $originate['context']);
        self::assertSame((string) $id, $originate['exten']);
        file_put_contents($this->dir . "/spool/out/dial-{$id}.txt", 'dialstatus=BUSY');
        self::assertSame(1, $service->run($now + 5)['retry']);
        $job = (new FaxJobs($this->pdo()))->find($id);
        self::assertSame('retry', $job['status']);
        self::assertSame('Besetzt.', $job['error']);
        self::assertSame(0, $service->run($now + 60)['started'], 'erst nach der Wartezeit');

        // Zweiter Versuch gelingt
        self::assertSame(1, $service->run($now + 11 * 60)['started']);
        file_put_contents(
            $this->dir . "/spool/out/job-{$id}.txt",
            "answered=1|status=SUCCESS|error=|pages=1|bitrate=9600|station=+49301234567|end=1",
        );
        self::assertSame(1, $service->run($now + 12 * 60)['sent']);
        $job = (new FaxJobs($this->pdo()))->find($id);
        self::assertSame('sent', $job['status']);
        self::assertSame(2, (int) $job['attempts']);
        self::assertSame('+49301234567', $job['remote_station']);
        self::assertFileDoesNotExist($this->dir . '/spool/out/job-' . $id . '.tif');

        // Ben sieht das Fax nicht
        $this->session = new ArraySession();
        $this->rebuildKernel();
        $this->webLogin('ben', 'geheim-456');
        self::assertSame(404, $this->get('/app/fax/file?id=' . $id)->status);
        self::assertSame(404, $this->post('/app/api/fax/action', ['id' => (string) $id, 'action' => 'retry'])->status);
    }

    public function testFailedSendingIsReportedAndCanBeRetriedFromTheJournal(): void
    {
        $boxId = $this->createBox();
        $this->pdo()->exec("INSERT INTO settings (name, value) VALUES ('fax_max_attempts', '1')"
            . " ON DUPLICATE KEY UPDATE value = '1'");
        $service = $this->service();
        $id = $service->queue($boxId, $this->annaId, '0316 12 34 56', [$this->pdf()], 'web', 'Angebot.pdf');
        $now = time();
        $service->run($now);
        file_put_contents($this->dir . "/spool/out/dial-{$id}.txt", 'dialstatus=');
        self::assertSame(1, $service->run($now + 5)['failed']);
        $job = (new FaxJobs($this->pdo()))->find($id);
        self::assertSame('failed', $job['status']);
        self::assertStringContainsString('Berechtigung', $job['error']);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM event_log WHERE event_code = 'CENX-7103'")->fetchColumn());

        $this->adminLogin();
        $journal = $this->get('/fax/journal');
        self::assertStringContainsString('Angebot.pdf', $journal->body);
        self::assertStringContainsString('fehlgeschlagen', $journal->body);
        self::assertSame(303, $this->post('/fax/action', ['id' => (string) $id, 'action' => 'retry'])->status);
        self::assertSame('queued', (new FaxJobs($this->pdo()))->find($id)['status']);
        self::assertSame(303, $this->post('/fax/action', ['id' => (string) $id, 'action' => 'cancel'])->status);
        self::assertSame('cancelled', (new FaxJobs($this->pdo()))->find($id)['status']);
        self::assertSame(200, $this->get('/fax/file?id=' . $id)->status);
    }

    public function testReceivedFaxIsImportedMailedAndShownAsUnread(): void
    {
        $boxId = $this->createBox(['email' => 'buchhaltung@example.at', 'notify_members' => 1]);
        $this->enableMail();
        $base = $this->dir . "/spool/in/fax-{$boxId}-1796470000.42";
        file_put_contents($base . '.tif', "II*\0fake");
        // Läuft noch (ohne end=1): nicht übernehmen
        file_put_contents($base . '.txt', "box={$boxId}|status=");
        $service = $this->service();
        self::assertSame(0, $service->run()['received']);
        file_put_contents(
            $base . '.txt',
            "box={$boxId}|status=SUCCESS|error=|pages=3|bitrate=14400|station=+43 316 777|number=+43316777|end=1",
        );
        self::assertSame(1, $service->run()['received']);
        self::assertFileDoesNotExist($base . '.tif');
        $job = $this->pdo()->query("SELECT * FROM fax_jobs WHERE direction = 'in'")->fetch();
        self::assertSame('received', $job['status']);
        self::assertSame('+43316777', $job['remote_number']);
        self::assertSame(3, (int) $job['pages']);
        self::assertSame(1, (int) $job['mailed']);
        self::assertFileExists($this->dir . '/archive/in-' . $job['id'] . '.pdf');
        $mails = glob($this->dir . '/mail/*.eml') ?: [];
        self::assertCount(1, $mails);
        $mail = (string) file_get_contents($mails[0]);
        self::assertStringContainsString('To: buchhaltung@example.at, anna@example.at', $mail);
        self::assertStringContainsString('application/pdf', $mail);
        // Zweiter Lauf: nichts doppelt
        file_put_contents($base . '.txt', "box={$boxId}|status=SUCCESS|end=1");
        self::assertSame(0, $service->run()['received']);

        // Abgebrochener Empfang
        file_put_contents($this->dir . "/spool/in/fax-{$boxId}-1796470001.1.txt", "box={$boxId}|status=|end=1");
        self::assertSame(1, $service->run()['failed']);

        $this->webLogin('anna', 'geheim-123');
        $team = $this->json($this->get('/app/api/team'));
        self::assertSame(1, $team['counters']['fax']);
        $list = $this->json($this->get('/app/api/fax'));
        self::assertSame(1, $list['unseen']);
        self::assertCount(2, $list['jobs']);
        $response = $this->get('/app/fax/file?id=' . $job['id']);
        self::assertSame('application/pdf', $response->header('Content-Type'));
        self::assertStringStartsWith('inline', (string) $response->header('Content-Disposition'));
        self::assertSame(0, $this->json($this->get('/app/api/fax'))['unseen']);
    }

    public function testMailToFaxNeedsMemberSenderAndSecret(): void
    {
        $boxId = $this->createBox();
        $settings = new SettingsRepository($this->pdo());
        $mail = new MailToFax($this->pdo(), $this->service());
        $pdf = base64_encode((string) file_get_contents($this->pdf()));
        $raw = static fn (string $from, string $subject): string => "From: Anna <{$from}>\r\n"
            . "To: 0316123456@fax.example.at\r\nSubject: {$subject}\r\nMIME-Version: 1.0\r\n"
            . "Content-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n--b1\r\nContent-Type: text/plain\r\n\r\nHallo\r\n"
            . "--b1\r\nContent-Type: application/pdf; name=\"Rechnung.pdf\"\r\nContent-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"Rechnung.pdf\"\r\n\r\n" . chunk_split($pdf) . "--b1--\r\n";

        $this->expectFaxError(fn () => $mail->handle($raw('anna@example.at', 'Rechnung')), 'ausgeschaltet');
        $settings->set('fax_mail_enabled', '1');
        $settings->set('fax_mail_secret', 'geheim42');
        $this->expectFaxError(fn () => $mail->handle($raw('anna@example.at', 'Rechnung')), 'Kennwort');
        $this->expectFaxError(fn () => $mail->handle($raw('ben@example.at', 'Rechnung geheim42')), 'keiner Faxbox');
        $this->expectFaxError(fn () => $mail->handle($raw('fremd@example.com', 'geheim42')), 'kein Benutzerkonto');

        $id = $mail->handle($raw('anna@example.at', 'Rechnung geheim42'));
        $job = (new FaxJobs($this->pdo()))->find($id);
        self::assertSame('mail', $job['source']);
        self::assertSame('0316123456', $job['remote_number']);
        self::assertSame('Rechnung.pdf', $job['original_name']);
        self::assertSame($boxId, (int) $job['box_id']);
        self::assertSame($this->annaId, (int) $job['user_id']);
    }

    // ----------------------------------------------------------------- Hilfen

    private function expectFaxError(callable $call, string $text): void
    {
        try {
            $call();
            self::fail('Fehler erwartet: ' . $text);
        } catch (\Cenx\Fax\FaxException $e) {
            self::assertStringContainsString($text, $e->getMessage());
        }
    }

    /**
     * @param array<string, int|string> $overrides
     */
    private function createBox(array $overrides = []): int
    {
        $values = $overrides + [
            'name' => 'Buchhaltung', 'station_id' => '+43 1 2345678', 'email' => '', 'notify_members' => 0,
            'permission' => 'national', 'may_send' => 1,
        ];
        $this->pdo()->prepare(
            'INSERT INTO fax_boxes (name, station_id, email, notify_members, permission, may_send) VALUES (?, ?, ?, ?, ?, ?)',
        )->execute([
            $values['name'], $values['station_id'], $values['email'], $values['notify_members'],
            $values['permission'], $values['may_send'],
        ]);
        $id = (int) $this->pdo()->lastInsertId();
        $this->pdo()->prepare('INSERT INTO fax_box_members (fax_box_id, extension_id) VALUES (?, ?)')
            ->execute([$id, $this->annaExt]);

        return $id;
    }

    private function enableMail(): void
    {
        $settings = new SettingsRepository($this->pdo());
        foreach (['mail_enabled' => '1', 'mail_host' => 'smtp.example.at', 'mail_from' => 'pbx@example.at'] as $k => $v) {
            $settings->set($k, $v);
        }
    }

    private function service(): FaxService
    {
        $settings = new SettingsRepository($this->pdo());

        return new FaxService(
            $this->pdo(),
            $settings,
            $this->converter,
            $this->engine,
            $this->dir . '/spool',
            $this->dir . '/archive',
            new EventLog($this->pdo()),
            new Mailer(MailSettings::fromSettings($settings->all()), new MailQueue($this->dir . '/mail')),
        );
    }

    private function pdf(): string
    {
        $path = $this->dir . '/dokument.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj << >> endobj\n%%EOF\n");

        return $path;
    }

    private function upload(int $boxId, string $number, string $pdf): Response
    {
        $token = (new Csrf($this->session))->token();

        return $this->kernel->handle(new Request(
            'POST',
            '/app/api/fax/send',
            [],
            ['box_id' => (string) $boxId, 'number' => $number],
            ['HTTP_HOST' => 'pbx.example.at', 'HTTP_X_CSRF_TOKEN' => $token],
            ['document' => ['name' => basename($pdf), 'tmp_name' => $pdf, 'size' => filesize($pdf), 'error' => 0]],
        ));
    }

    private function rebuildKernel(): void
    {
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => ['config_dir' => $this->dir . '/asterisk'],
                'fax' => ['spool_dir' => $this->dir . '/spool', 'archive_dir' => $this->dir . '/archive'],
                'fax_converter' => $this->converter,
                'tls_dir' => $this->dir,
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
