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
use Tx9\Navigation\AdminNavigation;

/**
 * Verwaltung der Telefonanlage über das Webinterface: jede Seite des Menüs,
 * Anlegen mit erzeugter Asterisk-Konfiguration, Provisionierung und Logo.
 */
final class TelephonyWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private FakeEngine $engine;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        (new UserRepository($this->pdo()))
            ->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);

        $this->dir = sys_get_temp_dir() . '/tx9-tel-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings'] as $sub) {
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

    public function testEveryMenuItemIsAWorkingPage(): void
    {
        $this->login();
        $paths = array_column(AdminNavigation::items(), 'path');
        $paths = array_merge($paths, ['/schedules', '/blocked-numbers', '/prompts', '/call-restrictions']);

        foreach ($paths as $path) {
            $response = $this->get($path);
            self::assertSame(200, $response->status, $path . ': ' . substr($response->body, 0, 300));
            self::assertStringNotContainsString('in Arbeit', $response->body, $path);
        }
        foreach (['/extensions/edit', '/ring-groups/edit', '/inbound-rules/edit', '/ivr/edit', '/queues/edit'] as $path) {
            self::assertSame(200, $this->get($path)->status, $path);
        }
    }

    public function testQuickSearchFindsPagesAndEntries(): void
    {
        self::assertSame(401, $this->get('/api/search?q=neben', ['HTTP_ACCEPT' => 'application/json'])->status);

        $this->login();
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('214', 'Buchhaltung', 'e214', 'x')",
        );
        $id = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO ring_groups (name, number) VALUES ('Buchhaltung Team', '602')");

        // Suchfeld steht oben im Menü
        $page = $this->get('/');
        self::assertMatchesRegularExpression('/data-quicksearch-input.*data-quicksearch-menu/s', $page->body);

        $response = $this->get('/api/search?q=buchh', ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(200, $response->status, $response->body);
        $results = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR)['results'];
        $urls = array_column($results, 'url');
        self::assertContains('/extensions/edit?id=' . $id, $urls);
        self::assertSame('214', $results[array_search('/extensions/edit?id=' . $id, $urls, true)]['label']);
        self::assertCount(2, $results);

        $results = json_decode($this->get('/api/search?q=zertifikat')->body, true)['results'];
        self::assertSame('/settings/certificate', $results[0]['url']);
    }

    public function testPagesRequireLogin(): void
    {
        self::assertSame('/login', $this->get('/extensions')->header('Location'));
        self::assertSame('/login', $this->get('/call-log')->header('Location'));
    }

    public function testCreateExtensionAndRingGroupWritesDialplan(): void
    {
        $this->login();

        $response = $this->post('/extensions/save', [
            'number' => '101',
            'display_name' => 'Empfang',
            'enabled' => '1',
            'outbound_permission' => 'mobile',
            'max_contacts' => '3',
            'ring_timeout_seconds' => '20',
            'voicemail_enabled' => '1',
        ]);
        self::assertSame(303, $response->status, $response->body);
        $id = (int) $this->pdo()->query("SELECT id FROM extensions WHERE number = '101'")->fetchColumn();
        self::assertGreaterThan(0, $id);
        self::assertStringContainsString('Empfang', $this->get('/extensions')->body);

        // Doppelte Nummer wird abgelehnt
        $duplicate = $this->post('/ring-groups/save', [
            'name' => 'Zentrale', 'number' => '101', 'strategy' => 'ringall', 'ring_seconds' => '20',
            'fallback' => 'hangup:',
        ]);
        self::assertSame(422, $duplicate->status);

        $response = $this->post('/ring-groups/save', [
            'name' => 'Zentrale', 'number' => '600', 'strategy' => 'ringall', 'ring_seconds' => '20',
            'members_on' => [(string) $id], 'members_pos' => [(string) $id => '1'],
            'fallback' => 'voicemail:' . $id,
        ]);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame(
            1,
            (int) $this->pdo()->query('SELECT COUNT(*) FROM ring_group_members')->fetchColumn(),
        );

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString('tx9-rg', $dialplan);
        self::assertStringContainsString('600', $dialplan);
        self::assertGreaterThan(0, $this->engine->reloads);

        self::assertSame(
            1,
            (int) $this->pdo()->query("SELECT COUNT(*) FROM audit_log WHERE action = 'ring_group.create'")->fetchColumn(),
        );
    }

    public function testExtensionWithSupervisionAndFollowMe(): void
    {
        $this->login();
        $base = [
            'enabled' => '1', 'outbound_permission' => 'mobile', 'max_contacts' => '3',
            'ring_timeout_seconds' => '20', 'voicemail_enabled' => '1',
            'followme_strategy' => 'sequential', 'spy_mode' => 'none',
        ];
        self::assertSame(303, $this->post('/extensions/save', $base + ['number' => '101', 'display_name' => 'Anna'])->status);
        self::assertSame(303, $this->post('/extensions/save', $base + ['number' => '102', 'display_name' => 'Ben'])->status);
        $ben = (int) $this->pdo()->query("SELECT id FROM extensions WHERE number = '102'")->fetchColumn();
        $this->pdo()->exec("INSERT INTO extension_groups (name) VALUES ('Vertrieb')");
        $group = (int) $this->pdo()->lastInsertId();

        $lead = [
            'number' => '110', 'display_name' => 'Teamleitung',
            'spy_mode' => 'barge', 'spy_targets_on' => [(string) $ben], 'spy_groups' => [(string) $group, '9999'],
            'followme_enabled' => '1', 'followme_strategy' => 'simultaneous', 'followme_confirm' => '1',
            'followme_number' => ['101', '+43 664 1234567', ''], 'followme_seconds' => ['', '30', ''],
        ] + $base;
        $response = $this->post('/extensions/save', $lead);
        self::assertSame(303, $response->status, $response->body);
        $id = (int) $this->pdo()->query("SELECT id FROM extensions WHERE number = '110'")->fetchColumn();
        self::assertSame([$ben], array_map('intval', $this->pdo()->query(
            "SELECT extension_id FROM extension_spy_targets WHERE supervisor_id = {$id}",
        )->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertSame([$group], array_map('intval', $this->pdo()->query(
            "SELECT group_id FROM extension_spy_groups WHERE supervisor_id = {$id}",
        )->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertSame(2, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM extension_followme WHERE extension_id = {$id}",
        )->fetchColumn());

        $form = $this->get('/extensions/edit?id=' . $id)->body;
        self::assertStringContainsString('value="+436641234567"', $form);
        self::assertStringContainsString('Mithören, Flüstern, Aufschalten', $form);

        self::assertSame('barge', $this->pdo()->query("SELECT spy_mode FROM extensions WHERE id = {$id}")->fetchColumn());
        $pjsip = (string) file_get_contents($this->dir . '/asterisk/pjsip.conf');
        self::assertStringContainsString('set_var=TX9_SPY=3', $pjsip);
        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("[tx9-spy-acl-110]\nexten => 102,1,Return()\n", $dialplan);
        self::assertStringContainsString('Local/000436641234567@tx9-followme-110/n,30,t)', $dialplan);

        // Ungültiges Ziel: nichts wird gespeichert
        $bad = $this->post('/extensions/save', ['id' => (string) $id, 'followme_number' => ['abc']] + $lead);
        self::assertSame(422, $bad->status);
        self::assertSame(2, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM extension_followme WHERE extension_id = {$id}",
        )->fetchColumn());
    }

    public function testTrunkWithFormatAndDidBlockRouteDirectDials(): void
    {
        $this->login();
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret, outbound_permission)"
                . " VALUES ('120', 'Vertrieb', 'ext120', 'GeheimGeheimGeheim1234', 'mobile')",
        );

        self::assertStringContainsString('siptrunk.a1.net', $this->get('/trunks/edit')->body);
        $udpSrtp = $this->post('/trunks/save', [
            'name' => 'A1', 'host' => 'siptrunk.a1.net', 'port' => '5060', 'transport' => 'udp', 'srtp' => '1',
            'codecs' => 'alaw', 'auth_mode' => 'ip', 'priority' => '10', 'max_channels' => '0',
            'dial_format' => 'e164', 'enabled' => '1',
        ]);
        self::assertSame(422, $udpSrtp->status);

        $response = $this->post('/trunks/save', [
            'name' => 'A1', 'provider' => 'A1 Telekom Austria', 'host' => 'siptrunk.a1.net', 'port' => '5060',
            'transport' => 'udp', 'codecs' => 'alaw', 'auth_mode' => 'register', 'username' => '+431234567',
            'secret' => 'trunkpass', 'from_user' => '+431234567', 'from_domain' => 'siptrunk.a1.net',
            'priority' => '10', 'max_channels' => '0', 'dial_format' => 'e164', 'enabled' => '1',
        ]);
        self::assertSame(303, $response->status, $response->body);
        $trunkId = (int) $this->pdo()->query("SELECT id FROM trunks WHERE name = 'A1'")->fetchColumn();

        $response = $this->post('/inbound-rules/save', [
            'number' => '01 234567', 'block_digits' => '2', 'block_prefix' => '1', 'block_unknown' => 'reject',
            'block_caller_id' => '1', 'trunk_id' => (string) $trunkId, 'description' => 'Firma', 'enabled' => '1',
            'destination' => 'hangup:', 'closed' => 'hangup:',
        ]);
        self::assertSame(303, $response->status, $response->body);
        $row = $this->pdo()->query("SELECT * FROM dids WHERE number = '+431234567'")->fetch();
        self::assertSame(2, (int) $row['block_digits']);
        self::assertSame('1', $row['block_prefix']);
        self::assertSame('reject', $row['block_unknown']);
        self::assertStringContainsString('+431234567-XX', $this->get('/inbound-rules')->body);

        $bad = $this->post('/inbound-rules/save', [
            'number' => '01 7654321', 'block_digits' => '2', 'block_prefix' => '1a', 'block_unknown' => 'reject',
            'trunk_id' => (string) $trunkId, 'enabled' => '1', 'destination' => 'hangup:', 'closed' => 'hangup:',
        ]);
        self::assertSame(422, $bad->status);

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString('exten => _+431234567XX,1,NoOp(Durchwahlblock Firma)', $dialplan);
        self::assertStringContainsString("[tx9-did-ext]\nexten => 120,1,Gosub(tx9-ext-120,s,1)", $dialplan);
        self::assertStringContainsString('Set(TX9_NUM=+43${TX9_NUM:1})', $dialplan);
        $pjsip = (string) file_get_contents($this->dir . '/asterisk/pjsip.conf');
        self::assertStringContainsString('set_var=TX9_OUTBOUND_CID=+43123456720', $pjsip);
        self::assertStringContainsString('client_uri=sip:+431234567@siptrunk.a1.net', $pjsip);
    }

    public function testTrunkForwardsUnmatchedCallsBySchedule(): void
    {
        $this->login();
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret, outbound_permission)"
                . " VALUES ('8000', 'Office', 'ext8000', 'GeheimGeheimGeheim1234', 'mobile')",
        );
        $ext = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO schedules (name, hours, closed_dates) VALUES ('Büro', '{}', '')");
        $schedule = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO prompts (name, kind, audio, audio_hash) VALUES ('Feiertag', 'prompt', '', '')");
        $prompt = (int) $this->pdo()->lastInsertId();
        $form = [
            'name' => 'Provider', 'host' => 'sip.example.at', 'port' => '5060', 'transport' => 'udp',
            'codecs' => 'alaw', 'auth_mode' => 'ip', 'priority' => '10', 'max_channels' => '0',
            'dial_format' => 'national', 'enabled' => '1', 'main_number' => '0043 720 343333',
            'inbound' => 'extension:' . $ext, 'inbound_closed' => 'voicemail:' . $ext,
            'inbound_schedule_id' => '', 'holiday_prompt_id' => (string) $prompt,
        ];

        // Feiertagsansage ohne Zeitplan geht nicht
        self::assertSame(422, $this->post('/trunks/save', $form)->status);

        $form['inbound_schedule_id'] = (string) $schedule;
        $response = $this->post('/trunks/save', $form);
        self::assertSame(303, $response->status, $response->body);
        $row = $this->pdo()->query("SELECT * FROM trunks WHERE name = 'Provider'")->fetch();
        self::assertSame('+43720343333', $row['main_number']);
        self::assertSame('extension', $row['inbound_type']);
        self::assertSame($ext, (int) $row['inbound_id']);
        self::assertSame('voicemail', $row['inbound_closed_type']);
        self::assertSame($schedule, (int) $row['inbound_schedule_id']);
        self::assertStringContainsString('8000 Office', $this->get('/trunks')->body);
        self::assertStringContainsString('Weiterleiten an', $this->get('/trunks/edit?id=' . $row['id'])->body);

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString(
            "exten => +43720343333,1,NoOp(Stammnummer Provider)\n same => n,Goto(tx9-trunk-in,trunk{$row['id']},1)",
            $dialplan,
        );
        self::assertStringContainsString("exten => trunk{$row['id']},1,NoOp(Trunk Provider)", $dialplan);

        // Zeitplan und Ziel sind belegt
        $this->post('/schedules/delete', ['id' => (string) $schedule]);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM schedules')->fetchColumn());
        $this->post('/extensions/delete', ['id' => (string) $ext]);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM extensions')->fetchColumn());
    }

    public function testExtensionInUseCannotBeDeleted(): void
    {
        $this->login();
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('102', 'Büro', 'e102', 'x')",
        );
        $id = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO ring_groups (name, number) VALUES ('Team', '601')");
        $group = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO ring_group_members (ring_group_id, extension_id, position) VALUES ({$group}, {$id}, 1)");
        $this->pdo()->exec("UPDATE ring_groups SET fallback_type = 'extension', fallback_id = {$id} WHERE id = {$group}");

        $this->post('/extensions/delete', ['id' => (string) $id]);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM extensions')->fetchColumn());
        self::assertStringContainsString('alert--error', $this->get('/extensions')->body);
    }

    public function testDayNightSwitchUsesAstDb(): void
    {
        $this->login();
        $this->pdo()->exec("INSERT INTO schedules (name, hours, closed_dates) VALUES ('Büro', '{}', '')");
        $id = (int) $this->pdo()->lastInsertId();

        self::assertSame(303, $this->post('/schedules/mode', ['id' => (string) $id, 'mode' => 'night'])->status);
        self::assertSame('night', $this->engine->database["tx9/sched{$id}"] ?? null);

        $this->post('/schedules/mode', ['id' => (string) $id, 'mode' => 'auto']);
        self::assertArrayNotHasKey("tx9/sched{$id}", $this->engine->database);
    }

    public function testBusinessHoursWithBreaksAndHolidays(): void
    {
        $this->login();
        $this->pdo()->exec("INSERT INTO prompts (name, kind, audio, audio_hash) VALUES ('Weihnachten', 'prompt', '', '')");
        $prompt = (int) $this->pdo()->lastInsertId();
        $form = [
            'name' => 'Zentrale',
            'hours' => ['1' => '08:00-17:00', '5' => '08:00-14:00'],
            'breaks' => ['1' => '12:00-13:00'],
            'austrian_holidays' => '1',
            'holidays' => [
                ['name' => 'Heiliger Abend', 'date_from' => '2026-12-24', 'date_to' => '', 'time_from' => '12:00',
                    'time_to' => '', 'yearly' => '1', 'prompt_id' => (string) $prompt],
                ['name' => 'Betriebsurlaub', 'date_from' => '2026-08-03', 'date_to' => '2026-08-14',
                    'time_from' => '', 'time_to' => '', 'yearly' => '0', 'prompt_id' => ''],
            ],
        ];
        $response = $this->post('/schedules/save', $form);
        self::assertSame(303, $response->status, $response->body);
        $id = (int) $this->pdo()->query("SELECT id FROM schedules WHERE name = 'Zentrale'")->fetchColumn();
        self::assertSame(
            '{"1":[["12:00","13:00"]],"2":[],"3":[],"4":[],"5":[],"6":[],"7":[]}',
            $this->pdo()->query("SELECT breaks FROM schedules WHERE id = {$id}")->fetchColumn(),
        );
        $rows = $this->pdo()->query('SELECT * FROM schedule_holidays ORDER BY date_from')->fetchAll();
        self::assertCount(2, $rows);
        self::assertSame('2026-08-14', $rows[0]['date_to']);
        self::assertSame('12:00', $rows[1]['time_from']);
        self::assertSame($prompt, (int) $rows[1]['prompt_id']);

        $page = $this->get('/schedules/edit?id=' . $id)->body;
        self::assertStringContainsString('Öffnungszeiten am Montag', $page);
        self::assertStringContainsString('value="12:00-13:00"', $page);
        self::assertStringContainsString('Heiliger Abend', $page);
        self::assertStringContainsString('03.08.2026 – 14.08.2026', $page);
        $list = $this->get('/schedules')->body;
        self::assertStringContainsString('Geschäftszeiten', $list);
        self::assertStringContainsString('gesetzliche + 2 eigene', $list);

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString('GotoIfTime(12:00-13:00,mon,*,*?closed)', $dialplan);
        self::assertStringContainsString('"2026-12-24 12:00"', $dialplan);

        // Ansage in Gebrauch
        $this->post('/prompts/delete', ['id' => (string) $prompt]);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM prompts')->fetchColumn());

        // Ungültiger Feiertag: nichts geändert
        $form['holidays'][] = ['name' => 'Kaputt', 'date_from' => '2026-12-24', 'date_to' => '2026-12-20'];
        $form['id'] = (string) $id;
        self::assertSame(422, $this->post('/schedules/save', $form)->status);
        self::assertSame(2, (int) $this->pdo()->query('SELECT COUNT(*) FROM schedule_holidays')->fetchColumn());
    }

    public function testCallLogAndCsvExport(): void
    {
        $this->pdo()->exec(
            "INSERT INTO cdr (calldate, clid, src, dst, dcontext, channel, dstchannel, lastapp, duration, billsec,"
            . " disposition, amaflags, uniqueid)"
            . " VALUES (NOW(), '\"Kunde\" <06641234567>', '06641234567', '101', 'tx9-inbound', 'PJSIP/t-1',"
            . " 'PJSIP/101-1', 'Dial', 70, 65, 'ANSWERED', 3, 'u1')",
        );
        $this->login();

        $page = $this->get('/call-log');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('06641234567', $page->body);
        self::assertStringContainsString('1:05', $page->body);

        $this->pdo()->exec("UPDATE settings SET value = '1' WHERE name = 'report_mask_numbers'");
        self::assertStringNotContainsString('06641234567', $this->get('/call-log')->body);

        $csv = $this->get('/call-log/export');
        self::assertSame(200, $csv->status);
        self::assertStringContainsString('text/csv', (string) $csv->header('Content-Type'));

        self::assertSame(200, $this->get('/reports')->status);
    }

    public function testProvisioningNeedsCredentials(): void
    {
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('103', 'Lager', 'e103', 'geheim')",
        );
        $ext = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec(
            "INSERT INTO phones (mac, vendor, model, extension_id) VALUES ('001565aabbcc', 'yealink', 'T54W', {$ext})",
        );
        $this->pdo()->exec("UPDATE phones SET prov_secret = 'eigenes-pw-1' WHERE mac = '001565aabbcc'");

        self::assertSame(401, $this->get('/provision/001565aabbcc.cfg')->status);

        // Eigener Zugang des Telefons: Benutzername ist die MAC-Adresse
        $auth = ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('001565aabbcc:eigenes-pw-1')];
        $config = $this->get('/provision/001565aabbcc.cfg', $auth);
        self::assertSame(200, $config->status, $config->body);
        self::assertStringContainsString('e103', $config->body);
        // Fremde Dateien gibt es mit dem eigenen Zugang nicht
        self::assertSame(403, $this->get('/provision/001565000000.cfg', $auth)->status);
    }

    public function testPhonesGetCompanyAndPersonalPhonebook(): void
    {
        $owner = (new \Tx9\Auth\UserRepository($this->pdo()))
            ->create('eva', 'eva@example.at', 'Eva Lager', 'geheim-12345', \Tx9\Auth\Role::User);
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret)"
            . " VALUES ('103', 'Lager', {$owner}, 'e103', 'geheim')",
        );
        $ext = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec(
            "INSERT INTO phones (mac, vendor, model, extension_id) VALUES"
            . " ('001565aabbcc', 'yealink', 'T54W', {$ext}), ('000413aabbcc', 'snom', 'D785', {$ext}),"
            . " ('000b82aabbcc', 'grandstream', 'GRP2614', {$ext})",
        );
        $this->pdo()->exec(
            "INSERT INTO contacts (owner_user_id, first_name, last_name, company, phone_business, phone_mobile) VALUES"
            . " (NULL, 'Max', 'Muster', 'Muster GmbH', '+4312345', ''),"
            . " ({$owner}, 'Oma', '', '', '', '06641234567')",
        );
        $this->pdo()->exec("UPDATE phones SET prov_secret = CONCAT('pw-', mac)");
        $as = static fn (string $mac): array => ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode("{$mac}:pw-{$mac}")];
        $auth = $as('001565aabbcc');

        // Die Konfiguration verweist auf die Telefonbücher dieses Telefons
        self::assertStringContainsString('phonebook-yealink-001565aabbcc.xml', $this->get('/provision/001565aabbcc.cfg', $auth)->body);
        self::assertStringContainsString('phonebook-snom-000413aabbcc.xml', $this->get('/provision/snom000413aabbcc.xml', $as('000413aabbcc'))->body);
        $gsToken = \Tx9\Provisioning\Provisioning::phonebookToken('000b82aabbcc', 'pw-000b82aabbcc');
        self::assertStringContainsString('/provision/t/000b82aabbcc/' . $gsToken . '/pb-000b82aabbcc<', $this->get('/provision/cfg000b82aabbcc.xml', $as('000b82aabbcc'))->body);

        $gsBook = $this->get('/provision/t/000b82aabbcc/' . $gsToken . '/pb-000b82aabbcc/phonebook.xml');
        self::assertSame(200, $gsBook->status);
        self::assertStringContainsString('Oma', $gsBook->body);

        $company = $this->get('/provision/phonebook-yealink.xml', $auth)->body;
        self::assertStringContainsString('Max Muster (Muster GmbH)', $company);
        self::assertStringNotContainsString('Oma', $company);

        $personal = $this->get('/provision/phonebook-yealink-001565aabbcc.xml', $auth);
        self::assertSame(200, $personal->status);
        self::assertStringContainsString('<Name>Oma</Name><Telephone>06641234567</Telephone>', $personal->body);
        self::assertStringNotContainsString('Muster', $personal->body);

        foreach (['000413aabbcc' => '/provision/phonebook-snom-000413aabbcc.xml', '000b82aabbcc' => '/provision/pb-000b82aabbcc/phonebook.xml'] as $mac => $path) {
            $both = $this->get($path, $as($mac))->body;
            self::assertStringContainsString('Max Muster', $both, $path);
            self::assertStringContainsString('Oma', $both, $path);
            self::assertStringContainsString('Lager', $both, $path);
        }
        // Persönliches Telefonbuch eines anderen Telefons: verweigert
        self::assertSame(403, $this->get('/provision/phonebook-snom-000413aabbcc.xml', $auth)->status);
        self::assertSame(401, $this->get('/provision/phonebook-yealink-001565aabbcc.xml')->status);
    }

    public function testLogoUploadBecomesFavicon(): void
    {
        $this->login();
        // Ohne eigenes Bild: mitgeliefertes TX9-Logo und -Symbol
        $default = $this->get('/settings/branding')->body;
        self::assertStringContainsString('/branding/icon?v=' . \Tx9\Branding\Branding::DEFAULT_VERSION, $default);
        self::assertStringContainsString('brand-logo--alt', $default);
        self::assertSame('image/png', $this->get('/branding/logo')->header('Content-Type'));

        $png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        );
        $file = tempnam($this->dir, 'logo');
        file_put_contents($file, $png);
        $response = $this->kernel->handle(new Request('POST', '/settings/logo', [], ['_csrf' => $this->token()], [], [
            'logo' => ['name' => 'logo.png', 'tmp_name' => $file, 'size' => strlen($png), 'error' => UPLOAD_ERR_OK],
        ]));
        self::assertSame(303, $response->status, $response->body);

        // Neuer Kernel je Anfrage wie im Betrieb (Logo-Version wird beim Start gelesen)
        $this->setUp2();
        $page = $this->get('/settings');
        self::assertMatchesRegularExpression('#<link rel="icon" href="/branding/icon\?v=[0-9a-f]{12}">#', $page->body);
        self::assertStringContainsString('class="brand-logo"', $page->body);
        self::assertSame($png, $this->get('/branding/icon')->body);
        self::assertSame($png, $this->get('/branding/logo-light')->body);

        $logo = $this->get('/branding/logo');
        self::assertSame('image/png', $logo->header('Content-Type'));
        self::assertSame($png, $logo->body);
        $anonymous = new Kernel(['app_key' => self::APP_KEY], $this->pdo(), new ArraySession(), $this->engine);
        self::assertStringContainsString('brand-logo', $anonymous->handle(new Request('GET', '/login'))->body);

        // Bilder mit Skript werden abgelehnt
        file_put_contents($file, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $bad = $this->kernel->handle(new Request('POST', '/settings/logo', [], ['_csrf' => $this->token()], [], [
            'logo' => ['name' => 'x.svg', 'tmp_name' => $file, 'size' => 80, 'error' => UPLOAD_ERR_OK],
        ]));
        self::assertSame(422, $bad->status);

        self::assertSame(303, $this->post('/settings/logo/delete', [])->status);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM branding_assets')->fetchColumn());
    }

    private function setUp2(): void
    {
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY, 'asterisk' => ['config_dir' => $this->dir . '/asterisk']],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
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

    /**
     * @param array<string, string> $server
     */
    private function get(string $path, array $server = []): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }

        return $this->kernel->handle(new Request('GET', $path, $query, [], $server));
    }
}
