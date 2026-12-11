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
 * Benutzer-Webclient (Lastenheft 5.12) über die echte Kernel-Verdrahtung mit
 * Test-Datenbank und Asterisk-Ersatz.
 */
final class WebclientWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $dir = '';
    private int $annaId = 0;
    private int $benId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $this->annaId = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $this->benId = $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $this->pdo()->exec(
            "UPDATE users SET first_name = 'Anna', last_name = 'Berger', department = 'Vertrieb' WHERE id = {$this->annaId}",
        );
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insert->execute(['101', 'Anna Berger', $this->annaId, '101-abcdef', 'SecretAnna1234567', '1234']);
        $insert->execute(['102', 'Ben Huber', $this->benId, '102-ghijkl', 'SecretBen12345678', '1234']);
        $insert->execute(['103', 'Empfang', null, '103-mnopqr', 'SecretEmpf1234567', '1234']);

        $this->dir = sys_get_temp_dir() . '/tx9-wc-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var', 'voicemail/default/101/INBOX', 'voicemail/default/101/Old'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->engine = new FakeEngine();
        $this->session = new ArraySession();
        $this->kernel = $this->kernel();
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    private function kernel(): Kernel
    {
        return new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->dir . '/var',
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                    'voicemail_dir' => $this->dir . '/voicemail',
                ],
                'tls_dir' => $this->dir,
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
    }

    public function testUserRoleLogsInToWebclientButNotAdmin(): void
    {
        self::assertSame('/app/login', $this->get('/app')->header('Location'));

        // Ins Admin-Webinterface kommt die Rolle „Benutzer“ nicht …
        $this->get('/login');
        $denied = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => 'anna',
            'password' => 'geheim-123',
        ]));
        self::assertSame(401, $denied->status);

        // … in den Webclient schon, auch mit der Nebenstelle als Anmeldename (F-WC-01)
        $this->login('101', 'geheim-123');
        $page = $this->get('/app');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('data-view-root', $page->body);
        self::assertStringContainsString('sip-0.21.2.min.js', $page->body);
        self::assertStringContainsString("connect-src 'self' wss://pbx.example.at", (string) $page->header('Content-Security-Policy'));

        // Admin-Seiten leiten zurück, /login schickt in den Webclient
        self::assertSame('/login', $this->get('/')->header('Location'));
        self::assertSame('/app', $this->get('/login')->header('Location'));
    }

    public function testWrongPasswordAndUnknownExtensionAreRejected(): void
    {
        $this->get('/app/login');
        foreach ([['101', 'falsch'], ['199', 'geheim-123']] as [$login, $password]) {
            $response = $this->kernel->handle(new Request('POST', '/app/login', [], [
                '_csrf' => (new Csrf($this->session))->token(),
                'login' => $login,
                'password' => $password,
            ]));
            self::assertSame(401, $response->status);
        }
        self::assertSame(401, $this->get('/app/api/bootstrap')->status);
    }

    public function testBootstrapDeliversBrowserEndpointOfOwnExtensionOnly(): void
    {
        $this->login('anna', 'geheim-123');
        $boot = $this->json($this->get('/app/api/bootstrap'));

        self::assertSame('101', $boot['extension']['number']);
        self::assertSame('101-abcdef-web', $boot['sip']['username']);
        self::assertSame('SecretAnna1234567', $boot['sip']['password']);
        self::assertSame('sip:101-abcdef-web@pbx.example.at', $boot['sip']['uri']);
        self::assertSame('wss://pbx.example.at/ws', $boot['sip']['ws_url']);
        self::assertSame([], $boot['sip']['ice_servers']);
        self::assertStringNotContainsString('SecretBen', json_encode($boot, JSON_THROW_ON_ERROR));

        $this->pdo()->exec("UPDATE settings SET value = 'stun:stun.example.at:3478' WHERE name = 'webrtc_stun_server'");
        $boot = $this->json($this->get('/app/api/bootstrap'));
        self::assertSame([['urls' => 'stun:stun.example.at:3478']], $boot['sip']['ice_servers']);
    }

    public function testTeamShowsLivePresenceStatusAndFavorites(): void
    {
        $this->login('anna', 'geheim-123');
        $this->engine->extensionStates = ['101' => 'idle', '102' => 'inuse', '103' => 'unavailable'];

        $team = $this->json($this->get('/app/api/team'));
        $byNumber = array_column($team['members'], null, 'number');
        self::assertSame('Anna Berger', $byNumber['101']['name']);
        self::assertSame('Vertrieb', $byNumber['101']['department']);
        self::assertTrue($byNumber['101']['is_me']);
        self::assertSame('inuse', $byNumber['102']['live']);
        self::assertSame('Empfang', $byNumber['103']['name']);

        // Status „Nicht stören“ geht sofort in die Datenbank von Asterisk
        $response = $this->post('/app/api/presence', ['status' => 'dnd', 'message' => 'Termin', 'minutes' => '30']);
        self::assertSame('dnd', $this->json($response)['presence']['status']);
        self::assertSame('dnd', $this->engine->database['tx9-status/101'] ?? null);

        $this->post('/app/api/favorite', ['extension_id' => (string) $byNumber['102']['id'], 'favorite' => '1']);
        $team = $this->json($this->get('/app/api/team'));
        $byNumber = array_column($team['members'], null, 'number');
        self::assertTrue($byNumber['102']['favorite']);
        self::assertSame('dnd', $byNumber['101']['status']);
        self::assertSame('Termin', $byNumber['101']['message']);

        // Abgelaufener Status wird beim nächsten Abruf zurückgesetzt
        $this->pdo()->exec("UPDATE user_presence SET until_at = '2000-01-01 00:00:00' WHERE user_id = {$this->annaId}");
        $team = $this->json($this->get('/app/api/team'));
        self::assertSame('available', $team['presence']['status']);
        self::assertArrayNotHasKey('tx9-status/101', $this->engine->database);

        // Zurück auf verfügbar
        $this->post('/app/api/presence', ['status' => 'away']);
        $this->post('/app/api/presence', ['status' => 'available']);
        self::assertArrayNotHasKey('tx9-status/101', $this->engine->database);
        self::assertSame(422, $this->post('/app/api/presence', ['status' => 'urlaub'])->status);
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->login('anna', 'geheim-123');
        $response = $this->kernel->handle(new Request('POST', '/app/api/presence', [], ['status' => 'dnd']));
        self::assertSame(400, $response->status);
    }

    public function testCallHistoryGroupsCdrRowsAndCountsMissedCalls(): void
    {
        $cdr = $this->pdo()->prepare(
            'INSERT INTO cdr (calldate, clid, src, dst, channel, dstchannel, billsec, disposition, uniqueid, linkedid)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        // Ausgehend aus dem Browser, angenommen
        $cdr->execute(['2026-12-01 09:00:00', '"Anna" <101>', '101', '102', 'PJSIP/101-abcdef-web-0001',
            'PJSIP/102-ghijkl-web-0002', 42, 'ANSWERED', 'a.1', 'a.1']);
        // Eingehend von extern: Telefon und Browser klingeln, niemand hebt ab
        $cdr->execute(['2026-12-01 10:00:00', '"Kunde" <0664111>', '0664111', '101', 'PJSIP/tx9-trunk-1-0003',
            'PJSIP/101-abcdef-0004', 0, 'NO ANSWER', 'b.1', 'b.1']);
        $cdr->execute(['2026-12-01 10:00:00', '"Kunde" <0664111>', '0664111', '101', 'PJSIP/tx9-trunk-1-0003',
            'PJSIP/101-abcdef-web-0005', 0, 'NO ANSWER', 'b.1', 'b.1']);
        // Eingehend, am Tischtelefon angenommen
        $cdr->execute(['2026-12-01 11:00:00', '"Ben" <102>', '102', '101', 'PJSIP/102-ghijkl-0006',
            'PJSIP/101-abcdef-0007', 30, 'ANSWERED', 'c.1', 'c.1']);
        $cdr->execute(['2026-12-01 11:00:00', '"Ben" <102>', '102', '101', 'PJSIP/102-ghijkl-0006',
            'PJSIP/101-abcdef-web-0008', 0, 'NO ANSWER', 'c.1', 'c.1']);
        // Fremdes Gespräch
        $cdr->execute(['2026-12-01 12:00:00', '"Ben" <102>', '102', '103', 'PJSIP/102-ghijkl-0009',
            'PJSIP/103-mnopqr-0010', 10, 'ANSWERED', 'd.1', 'd.1']);

        $this->login('anna', 'geheim-123');
        $calls = $this->json($this->get('/app/api/calls'))['calls'];
        self::assertCount(3, $calls);
        self::assertSame(['c.1', 'b.1', 'a.1'], array_column($calls, 'id'));
        self::assertSame(['in', 'in', 'out'], array_column($calls, 'direction'));
        self::assertSame([false, true, false], array_column($calls, 'missed'));
        self::assertSame('Kunde', $calls[1]['name']);
        self::assertSame('0664111', $calls[1]['number']);
        self::assertSame(42, $calls[2]['duration']);

        self::assertSame(['b.1'], array_column($this->json($this->get('/app/api/calls?filter=missed'))['calls'], 'id'));
        self::assertSame(1, $this->json($this->get('/app/api/team'))['counters']['missed']);
        $this->post('/app/api/calls/seen', []);
        self::assertSame(0, $this->json($this->get('/app/api/team'))['counters']['missed']);
    }

    public function testPersonalContactsAreOwnedAndCompanyContactsReadOnlyWithoutPermission(): void
    {
        $this->pdo()->exec(
            "INSERT INTO contacts (first_name, last_name, company, phone_business) VALUES ('Max', 'Muster', 'Muster GmbH', '+4312345')",
        );
        $companyId = (int) $this->pdo()->lastInsertId();
        $this->login('anna', 'geheim-123');

        $saved = $this->post('/app/api/contacts/save', [
            'first_name' => 'Eva', 'last_name' => 'Privat', 'phone_mobile' => '0664 123 45 67',
        ]);
        self::assertSame(200, $saved->status, $saved->body);
        $id = $this->json($saved)['id'];

        $all = $this->json($this->get('/app/api/contacts'))['contacts'];
        self::assertSame(['Max Muster', 'Eva Privat'], array_column($all, 'name'));
        self::assertSame('06641234567', $all[1]['phone_mobile']);
        self::assertSame(['Eva Privat'], array_column($this->json($this->get('/app/api/contacts?book=personal'))['contacts'], 'name'));
        self::assertSame(['Max Muster'], array_column($this->json($this->get('/app/api/contacts?q=4312345'))['contacts'], 'name'));

        self::assertSame(422, $this->post('/app/api/contacts/save', ['first_name' => 'Ohne Nummer'])->status);
        self::assertSame(422, $this->post('/app/api/contacts/save', ['first_name' => 'X', 'phone_mobile' => 'abc'])->status);
        // Firmenkontakte und fremde Kontakte lassen sich nicht ändern
        self::assertSame(403, $this->post('/app/api/contacts/delete', ['id' => (string) $companyId])->status);
        self::assertSame(403, $this->post('/app/api/contacts/save', [
            'id' => (string) $companyId, 'first_name' => 'Gehackt', 'phone_business' => '123',
        ])->status);

        // Ben sieht Annas persönlichen Kontakt nicht
        $this->session = new ArraySession();
        $this->kernel = $this->kernel();
        $this->login('ben', 'geheim-456');
        self::assertSame(['Max Muster'], array_column($this->json($this->get('/app/api/contacts'))['contacts'], 'name'));
        self::assertSame(403, $this->post('/app/api/contacts/delete', ['id' => (string) $id])->status);
    }

    public function testCompanyPhonebookEditableOnlyWithPermission(): void
    {
        $this->pdo()->exec(
            "INSERT INTO contacts (first_name, last_name, phone_business) VALUES ('Max', 'Muster', '+4312345')",
        );
        $companyId = (int) $this->pdo()->lastInsertId();

        // Ohne Recht: Firmeneinträge nur lesen
        $this->login('ben', 'geheim-456');
        self::assertFalse($this->json($this->get('/app/api/bootstrap'))['user']['can_edit_phonebook']);
        self::assertFalse($this->json($this->get('/app/api/contacts'))['contacts'][0]['editable']);
        self::assertSame(403, $this->post('/app/api/contacts/save', [
            'book' => 'company', 'first_name' => 'Neu', 'phone_business' => '123',
        ])->status);
        self::assertSame(403, $this->post('/app/api/contacts/save', [
            'id' => (string) $companyId, 'first_name' => 'Gehackt', 'phone_business' => '123',
        ])->status);
        self::assertSame(403, $this->post('/app/api/contacts/delete', ['id' => (string) $companyId])->status);

        // Recht erteilt (Benutzerkonten > Firmentelefonbuch bearbeiten)
        $this->pdo()->exec("UPDATE users SET can_edit_phonebook = 1 WHERE id = {$this->annaId}");
        $this->session = new ArraySession();
        $this->kernel = $this->kernel();
        $this->login('anna', 'geheim-123');
        self::assertTrue($this->json($this->get('/app/api/bootstrap'))['user']['can_edit_phonebook']);
        self::assertTrue($this->json($this->get('/app/api/contacts'))['contacts'][0]['editable']);

        $created = $this->json($this->post('/app/api/contacts/save', [
            'book' => 'company', 'company' => 'Lieferant AG', 'phone_business' => '01 234 56',
        ]));
        $this->json($this->post('/app/api/contacts/save', [
            'id' => (string) $companyId, 'first_name' => 'Maximilian', 'last_name' => 'Muster',
            'phone_business' => '+4312345',
        ]));
        $company = $this->json($this->get('/app/api/contacts?book=company'))['contacts'];
        self::assertSame(['Lieferant AG', 'Maximilian Muster'], array_column($company, 'name'));
        self::assertNull($this->pdo()->query("SELECT owner_user_id FROM contacts WHERE id = {$created['id']}")->fetchColumn());

        $this->json($this->post('/app/api/contacts/delete', ['id' => (string) $created['id']]));
        self::assertSame(['Maximilian Muster'], array_column($this->json($this->get('/app/api/contacts?book=company'))['contacts'], 'name'));
        self::assertSame(
            ['webclient.phonebook.delete', 'webclient.phonebook.save', 'webclient.phonebook.save'],
            $this->pdo()->query(
                "SELECT action FROM audit_log WHERE action LIKE 'webclient.phonebook.%' ORDER BY id DESC",
            )->fetchAll(\PDO::FETCH_COLUMN),
        );
        // Persönliche Kontakte anderer bleiben auch mit Recht tabu
        $this->pdo()->exec(
            "INSERT INTO contacts (owner_user_id, first_name, phone_mobile) VALUES ({$this->benId}, 'Privat', '0664')",
        );
        $bens = (int) $this->pdo()->lastInsertId();
        self::assertSame(403, $this->post('/app/api/contacts/delete', ['id' => (string) $bens])->status);
    }

    public function testVoicemailListPlaybackAndDelete(): void
    {
        $inbox = $this->dir . '/voicemail/default/101/INBOX';
        file_put_contents($inbox . '/msg0000.txt', "[message]\ncallerid=\"Kunde; GmbH\" <0664111>\n"
            . "origtime=1796140000\nmsg_id=1796140000-00000001\nduration=12\n");
        file_put_contents($inbox . '/msg0000.wav', 'RIFFdemo');
        file_put_contents($inbox . '/msg0000.WAV', 'gsm');
        $this->login('anna', 'geheim-123');

        $list = $this->json($this->get('/app/api/voicemail'));
        self::assertTrue($list['available']);
        self::assertSame([[
            'id' => '1796140000-00000001',
            'folder' => 'INBOX',
            'file' => 'msg0000',
            'caller' => 'Kunde; GmbH',
            'number' => '0664111',
            'time' => 1796140000,
            'duration' => 12,
        ]], $list['messages']);
        self::assertSame(1, $this->json($this->get('/app/api/team'))['counters']['voicemail']);

        $audio = $this->get('/app/voicemail/audio?folder=INBOX&file=msg0000');
        self::assertSame(200, $audio->status);
        self::assertSame('audio/wav', $audio->header('Content-Type'));
        self::assertSame($inbox . '/msg0000.wav', $audio->file());
        self::assertSame(404, $this->get('/app/voicemail/audio?folder=INBOX&file=../../102/INBOX/msg0000')->status);
        self::assertSame(404, $this->get('/app/voicemail/audio?folder=tmp&file=msg0000')->status);

        $this->post('/app/api/voicemail/heard', ['id' => '1796140000-00000001']);
        $this->post('/app/api/voicemail/delete', ['id' => '1796140000-00000001']);
        self::assertSame([
            ['action' => 'VoicemailMove', 'mailbox' => '101', 'folder' => 'INBOX', 'id' => '1796140000-00000001', 'to' => 'Old'],
            ['action' => 'VoicemailRemove', 'mailbox' => '101', 'folder' => 'INBOX', 'id' => '1796140000-00000001'],
        ], $this->engine->actions);
        // Unbekannte Nachricht: nichts an Asterisk
        self::assertFalse($this->json($this->post('/app/api/voicemail/delete', ['id' => 'fremd']))['ok']);
        self::assertCount(2, $this->engine->actions);
    }

    public function testQueueLoginUsesAllDevicesOfTheExtension(): void
    {
        $this->pdo()->exec("INSERT INTO queues (name, number) VALUES ('Support', '600')");
        $queueId = (int) $this->pdo()->lastInsertId();
        $this->login('anna', 'geheim-123');

        $queues = $this->json($this->get('/app/api/queues'))['queues'];
        self::assertSame('Support', $queues[0]['name']);
        self::assertFalse($queues[0]['logged_in']);

        $this->post('/app/api/queues/login', ['queue_id' => (string) $queueId, 'login' => '1']);
        $this->post('/app/api/queues/login', ['queue_id' => (string) $queueId, 'login' => '0']);
        self::assertSame([
            ['action' => 'QueueAdd', 'queue' => "tx9-queue-{$queueId}", 'interface' => 'Local/101@tx9-agent/n',
                'member' => '101', 'state' => 'hint:101@tx9-local'],
            ['action' => 'QueueRemove', 'queue' => "tx9-queue-{$queueId}", 'interface' => 'Local/101@tx9-agent/n'],
        ], $this->engine->actions);
        self::assertSame(404, $this->post('/app/api/queues/login', ['queue_id' => '999', 'login' => '1'])->status);
    }

    public function testForwardingIsSavedAppliedAndAudited(): void
    {
        $this->login('anna', 'geheim-123');
        $response = $this->post('/app/api/forwarding', [
            'forward_always' => '',
            'forward_busy' => '102',
            'forward_no_answer' => '0664 / 123 45 67',
            'forward_unavailable' => '',
            'away_target' => '+43 664 7654321',
            'ring_timeout_seconds' => '25',
        ]);
        self::assertSame(200, $response->status, $response->body);
        $row = $this->pdo()->query("SELECT * FROM extensions WHERE number = '101'")->fetch();
        self::assertSame('102', $row['forward_busy']);
        self::assertSame('06641234567', $row['forward_no_answer']);
        self::assertNull($row['forward_always']);
        self::assertSame(25, (int) $row['ring_timeout_seconds']);
        self::assertSame('+436647654321', $this->engine->database['tx9-away/101'] ?? null);
        self::assertGreaterThan(0, $this->engine->reloads);
        self::assertStringContainsString(
            'Dial(Local/06641234567@tx9-forward-101/n,,T)',
            (string) file_get_contents($this->dir . '/asterisk/extensions.conf'),
        );
        self::assertSame(1, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'webclient.forwarding'",
        )->fetchColumn());

        self::assertSame(422, $this->post('/app/api/forwarding', ['forward_busy' => '101'])->status);
        self::assertSame(422, $this->post('/app/api/forwarding', ['forward_busy' => '12;Hangup'])->status);
    }

    public function testFollowMeIsSavedAppliedAndReenabled(): void
    {
        $this->login('anna', 'geheim-123');
        $this->engine->database['tx9/fmoff/101'] = '1';
        $response = $this->post('/app/api/followme', [
            'enabled' => '1',
            'strategy' => 'sequential',
            'confirm' => '1',
            'numbers' => ['102', '', '0664 123 45 67'],
            'seconds' => ['15', '', ''],
        ]);
        self::assertSame(200, $response->status, $response->body);
        $result = $this->json($response)['followme'];
        self::assertTrue($result['enabled']);
        self::assertFalse($result['paused'], 'Speichern schaltet es wieder ein');
        self::assertSame(
            [['number' => '102', 'ring_seconds' => 15], ['number' => '06641234567', 'ring_seconds' => 20]],
            $result['entries'],
        );
        self::assertArrayNotHasKey('tx9/fmoff/101', $this->engine->database);
        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString('Dial(PJSIP/102-ghijkl&PJSIP/102-ghijkl-web,15,t)', $dialplan);
        self::assertStringContainsString('Dial(Local/06641234567@tx9-followme-101/n,20,t)', $dialplan);
        self::assertSame(1, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'webclient.followme'",
        )->fetchColumn());

        $boot = $this->json($this->get('/app/api/bootstrap'));
        self::assertSame('*21', $boot['extension']['followme']['toggle_code']);
        self::assertCount(2, $boot['extension']['followme']['entries']);

        self::assertSame(422, $this->post('/app/api/followme', ['enabled' => '1', 'numbers' => ['']])->status);
        self::assertSame(422, $this->post('/app/api/followme', ['enabled' => '1', 'numbers' => ['101']])->status);
        self::assertSame(422, $this->post('/app/api/followme', ['numbers' => ['12;Hangup']])->status);
        self::assertSame(422, $this->post('/app/api/followme', ['strategy' => 'zufall'])->status);
    }

    public function testVoicemailByEmailIsSwitchedByTheUser(): void
    {
        $this->pdo()->exec("UPDATE extensions SET email = 'anna@example.at' WHERE number = '101'");
        $this->login('anna', 'geheim-123');

        // Ohne eingerichteten E-Mail-Versand gibt es nichts einzuschalten
        $boot = $this->json($this->get('/app/api/bootstrap'));
        self::assertFalse($boot['extension']['notifications']['voicemail_available']);
        self::assertSame('smtp', $boot['extension']['notifications']['reason']);

        foreach (['mail_enabled' => '1', 'mail_host' => 'smtp.example.at', 'mail_from' => 'pbx@example.at'] as $name => $value) {
            $this->pdo()->prepare('UPDATE settings SET value = ? WHERE name = ?')->execute([$value, $name]);
        }
        $n = $this->json($this->get('/app/api/bootstrap'))['extension']['notifications'];
        self::assertTrue($n['voicemail_available']);
        self::assertSame('', $n['reason']);
        self::assertTrue($n['voicemail_email'], 'Bestehende Nebenstellen bleiben eingeschaltet');
        self::assertFalse($n['voicemail_email_delete']);
        self::assertSame('anna@example.at', $n['email']);

        $response = $this->post('/app/api/notifications', [
            'voicemail_email' => '1',
            'voicemail_email_delete' => '1',
            'missed_call_email' => '1',
        ]);
        self::assertSame(200, $response->status, $response->body);
        $n = $this->json($response)['notifications'];
        self::assertTrue($n['voicemail_email_delete']);
        self::assertTrue($n['missed_call_email']);
        $row = $this->pdo()->query("SELECT * FROM extensions WHERE number = '101'")->fetch();
        self::assertSame([1, 1, 1], [
            (int) $row['voicemail_email'],
            (int) $row['voicemail_email_delete'],
            (int) $row['missed_call_email'],
        ]);
        self::assertGreaterThan(0, $this->engine->reloads);
        self::assertSame(1, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'webclient.notifications'",
        )->fetchColumn());

        // Ausschalten nimmt „Löschen nach dem Versand“ mit, sonst ginge die Nachricht verloren
        $n = $this->json($this->post('/app/api/notifications', ['voicemail_email_delete' => '1']))['notifications'];
        self::assertFalse($n['voicemail_email']);
        self::assertFalse($n['voicemail_email_delete']);
        self::assertFalse($n['missed_call_email']);
        // Bens Nebenstelle bleibt unberührt
        self::assertSame(1, (int) $this->pdo()->query(
            "SELECT voicemail_email FROM extensions WHERE number = '102'",
        )->fetchColumn());
    }

    public function testOnlyPermittedSupervisorsSeeListenInAction(): void
    {
        $this->pdo()->exec("UPDATE extensions SET spy_mode = 'whisper' WHERE number = '101'");
        $ben = (int) $this->pdo()->query("SELECT id FROM extensions WHERE number = '102'")->fetchColumn();
        $anna = (int) $this->pdo()->query("SELECT id FROM extensions WHERE number = '101'")->fetchColumn();
        $this->pdo()->exec("INSERT INTO extension_spy_targets (supervisor_id, extension_id) VALUES ({$anna}, {$ben})");

        $this->login('anna', 'geheim-123');
        $boot = $this->json($this->get('/app/api/bootstrap'));
        self::assertSame(['listen' => '*90', 'whisper' => '*91'], $boot['extension']['supervision']['codes']);
        $spy = array_column($this->json($this->get('/app/api/team'))['members'], 'can_spy', 'number');
        self::assertSame(['101' => false, '102' => true, '103' => false], $spy);

        // Geschützte Nebenstelle: auch mit Freigabe nicht
        $this->pdo()->exec("UPDATE extensions SET spy_protected = 1 WHERE number = '102'");
        $spy = array_column($this->json($this->get('/app/api/team'))['members'], 'can_spy', 'number');
        self::assertFalse($spy['102']);

        // Ohne Stufe kein Mithören, auch nicht für ben
        $this->post('/app/logout', []);
        $this->login('ben', 'geheim-456');
        $boot = $this->json($this->get('/app/api/bootstrap'));
        self::assertSame([], $boot['extension']['supervision']['codes']);
        self::assertNotContains(true, array_column($this->json($this->get('/app/api/team'))['members'], 'can_spy'));
    }

    public function testDialViaDeskPhoneOriginatesFromOwnPhone(): void
    {
        $this->login('anna', 'geheim-123');
        self::assertSame(200, $this->post('/app/api/dial', ['number' => '102'])->status);
        self::assertSame(422, $this->post('/app/api/dial', ['number' => '102,Hangup'])->status);
        self::assertSame([[
            'action' => 'Originate',
            'channel' => 'PJSIP/101-abcdef',
            'context' => 'tx9-internal',
            'exten' => '102',
            'callerid' => '"102" <102>',
        ]], $this->engine->actions);
    }

    public function testAccountWithoutExtensionStillWorks(): void
    {
        $users = new UserRepository($this->pdo());
        $users->create('clara', 'clara@example.at', 'Clara', 'geheim-789', Role::Reception);
        $this->login('clara', 'geheim-789');
        $boot = $this->json($this->get('/app/api/bootstrap'));
        self::assertNull($boot['extension']);
        self::assertNull($boot['sip']);
        self::assertSame([], $this->json($this->get('/app/api/calls'))['calls']);
        self::assertSame(422, $this->post('/app/api/forwarding', [])->status);
        self::assertSame(422, $this->post('/app/api/notifications', [])->status);
        self::assertCount(3, $this->json($this->get('/app/api/team'))['members']);
    }

    public function testManifestIsPublic(): void
    {
        $response = $this->get('/app/manifest.webmanifest');
        self::assertSame(200, $response->status);
        $manifest = json_decode($response->body, true);
        self::assertSame('/app', $manifest['start_url']);
        // Smartphones (Android, iOS) brauchen PNG-Icons in 192 und 512 px
        $sizes = array_column(array_filter($manifest['icons'], fn ($i) => $i['type'] === 'image/png'), 'sizes');
        self::assertContains('192x192', $sizes);
        self::assertContains('512x512', $sizes);
        foreach ($manifest['icons'] as $icon) {
            self::assertFileExists(dirname(__DIR__, 2) . '/public' . $icon['src']);
        }
    }

    private function login(string $login, string $password): void
    {
        $this->get('/app/login');
        $response = $this->kernel->handle(new Request('POST', '/app/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $login,
            'password' => $password,
        ]));
        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/app', $response->header('Location'));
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
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }

        return $this->kernel->handle(new Request('GET', $path, $query, [], ['HTTP_HOST' => 'pbx.example.at']));
    }
}
