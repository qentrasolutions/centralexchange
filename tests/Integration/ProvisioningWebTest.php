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
use Tx9\Provisioning\Provisioning;
use Tx9\Tests\Unit\Backup\RecordingHttpClient;

/**
 * Auto-Provisioning: eigener Zugang je Telefon, Erstzugang, unbekannte
 * Telefone, Neu laden per SIP NOTIFY, Passwort der Telefone, Hersteller-Dienst.
 */
final class ProvisioningWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private FakeEngine $engine;
    private RecordingHttpClient $http;
    private string $dir = '';
    private int $extension = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        $this->pdo()->exec("INSERT INTO settings (name, value) VALUES ('fqdn', 'pbx.example.at')"
            . " ON DUPLICATE KEY UPDATE value = VALUES(value)");
        $this->pdo()->exec("UPDATE settings SET value = 'prov' WHERE name = 'provisioning_username'");
        $this->pdo()->exec("UPDATE settings SET value = 'pw-123' WHERE name = 'provisioning_password'");
        (new UserRepository($this->pdo()))
            ->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('103', 'Lager', 'e103', 'sip-geheim')",
        );
        $this->extension = (int) $this->pdo()->lastInsertId();

        $this->dir = sys_get_temp_dir() . '/tx9-prov-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->session = new ArraySession();
        $this->engine = new FakeEngine();
        $this->http = new RecordingHttpClient([]);
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testSharedAccessOnlyEnrollsNewPhonesWhileOpen(): void
    {
        $this->addPhone('001565aabbcc');
        $shared = ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('prov:pw-123')];

        // Erstzugang geschlossen: nichts
        self::assertSame(401, $this->get('/provision/001565aabbcc.cfg', $shared)->status);

        $this->login();
        self::assertSame(303, $this->post('/phones/enrollment', ['action' => 'open'])->status);

        $config = $this->get('/provision/001565aabbcc.cfg', $shared);
        self::assertSame(200, $config->status, $config->body);
        self::assertStringContainsString('sip-geheim', $config->body);
        // Die Konfiguration bringt den eigenen Zugang mit
        $secret = (string) $this->pdo()->query("SELECT prov_secret FROM phones WHERE mac = '001565aabbcc'")->fetchColumn();
        self::assertSame(20, strlen($secret));
        self::assertStringContainsString('static.auto_provision.server.username = 001565aabbcc', $config->body);
        self::assertStringContainsString('static.auto_provision.server.password = ' . $secret, $config->body);
        // Telefonbücher mit Schlüssel im Pfad (Yealink V81 nutzt user:pass@ in der URL nicht)
        $pbToken = Provisioning::phonebookToken('001565aabbcc', $secret);
        $pbBase = '/provision/t/001565aabbcc/' . $pbToken . '/';
        self::assertStringContainsString('https://pbx.example.at' . $pbBase . 'phonebook-yealink.xml', $config->body);
        self::assertStringNotContainsString(':' . $secret . '@', $config->body);
        // Telefonbücher erscheinen unter der Taste „Verzeichnis“
        self::assertStringContainsString('directory_setting.remote_phone_book.enable = 1', $config->body);
        self::assertStringContainsString('directory_setting.url = https://pbx.example.at/provision/favorite_setting.xml', $config->body);
        self::assertStringContainsString('super_search.url = https://pbx.example.at/provision/super_search.xml', $config->body);
        // Die Vorlagen enthalten nichts Geheimes und kommen ohne Zugang
        $favorites = $this->get('/provision/favorite_setting.xml');
        self::assertSame(200, $favorites->status);
        self::assertStringContainsString('id_name="remotedirectory" display_name="Externes Telefonbuch" priority="1" enable="1"', $favorites->body);
        $search = $this->get('/provision/super_search.xml');
        self::assertSame(200, $search->status);
        self::assertStringContainsString('id_name="remote_directory_search"', $search->body);
        // Telefonbücher gibt es über den Erstzugang nicht
        self::assertSame(403, $this->get('/provision/phonebook-yealink.xml', $shared)->status);

        // Erster Abruf mit eigenem Zugang: ab jetzt kein Erstzugang mehr für dieses Telefon
        $own = ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('001565aabbcc:' . $secret)];
        self::assertSame(200, $this->get('/provision/001565aabbcc.cfg', $own)->status);
        self::assertNotNull($this->pdo()->query("SELECT enrolled_at FROM phones WHERE mac = '001565aabbcc'")->fetchColumn());
        self::assertSame(403, $this->get('/provision/001565aabbcc.cfg', $shared)->status);
        self::assertSame(200, $this->get('/provision/phonebook-yealink.xml', $own)->status);
        // Schlüssel im Pfad: Telefonbücher ja, Konfiguration und fremde Telefonbücher nein
        self::assertSame(200, $this->get($pbBase . 'phonebook-yealink.xml')->status);
        self::assertSame(200, $this->get($pbBase . 'phonebook-yealink-001565aabbcc.xml')->status);
        self::assertSame(403, $this->get($pbBase . '001565aabbcc.cfg')->status);
        self::assertSame(403, $this->get($pbBase . 'phonebook-yealink-001565ccddee.xml')->status);
        self::assertSame(403, $this->get('/provision/t/001565aabbcc/' . str_repeat('0', 32) . '/phonebook-yealink.xml')->status);

        // Mit dem Zugang eines Telefons gibt es keine fremde Konfiguration
        $this->addPhone('001565ccddee');
        self::assertSame(403, $this->get('/provision/001565ccddee.cfg', $own)->status);
        self::assertSame(401, $this->get('/provision/001565aabbcc.cfg', [
            'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('001565aabbcc:falsch'),
        ])->status);

        // Schließen wirkt sofort
        $this->post('/phones/enrollment', ['action' => 'close']);
        self::assertSame(401, $this->get('/provision/001565ccddee.cfg', $shared)->status);
    }

    public function testUnknownPhonesAreListedAndCanBeAdded(): void
    {
        $this->get('/provision/805ec0123456.cfg', ['HTTP_USER_AGENT' => 'Yealink SIP-T54W 96.86.0.70 80:5e:c0:12:34:56']);
        $this->get('/provision/snom000413aabbcc.xml', ['HTTP_USER_AGENT' => 'Mozilla/4.0 (compatible; snomD785-SIP 10.1)']);

        $this->login();
        $page = $this->get('/phones');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Neue Telefone (2)', $page->body);
        self::assertStringContainsString('80:5E:C0:12:34:56', $page->body);
        self::assertStringContainsString('Yealink T54W', $page->body);
        self::assertStringContainsString('Snom D785', $page->body);

        $form = $this->get('/phones/edit?mac=805ec0123456&vendor=yealink&model=T54W');
        self::assertStringContainsString('value="80:5E:C0:12:34:56"', $form->body);

        $saved = $this->post('/phones/save', [
            'mac' => '80:5E:C0:12:34:56',
            'vendor' => 'yealink',
            'model' => 'T54W',
            'label' => 'Empfang',
            'extension_id' => (string) $this->extension,
            'transport' => 'udp',
            'blf_keys' => '',
            'serial_number' => '',
        ]);
        self::assertSame(303, $saved->status, $saved->body);
        self::assertStringNotContainsString('80:5E:C0:12:34:56</code>', $this->get('/phones')->body);

        $this->post('/phones/discoveries/dismiss', ['mac' => '000413aabbcc']);
        self::assertStringNotContainsString('Neue Telefone (', $this->get('/phones')->body);

        // Das Provisionierungs-Passwort landet nicht im Protokoll
        $audit = (string) $this->pdo()->query("SELECT GROUP_CONCAT(details) FROM audit_log")->fetchColumn();
        self::assertStringNotContainsString('prov_secret', $audit);
    }

    public function testDiscoveredPhoneGetsConfigOnlyAfterAssignment(): void
    {
        $shared = ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('prov:pw-123'), 'HTTP_USER_AGENT' => 'Yealink SIP-T54W 96.86.0.70'];

        // Unbekannt: nichts, auch mit Erstzugang, aber es erscheint im Backend
        $unknown = $this->get('/provision/805ec0aabbcc.cfg', $shared);
        self::assertSame(401, $unknown->status);
        self::assertStringNotContainsString('sip-geheim', $unknown->body);
        $this->get('/provision/805ec0ddeeff.cfg');
        $access = $this->pdo()->query('SELECT mac, access FROM phone_discoveries ORDER BY mac')->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(['805ec0aabbcc' => 'shared', '805ec0ddeeff' => 'none'], $access);
        $events = (string) $this->pdo()->query("SELECT GROUP_CONCAT(message) FROM event_log WHERE event_code = 'TX9-5012'")->fetchColumn();
        self::assertStringContainsString('Neues Telefon gefunden: Yealink T54W 80:5E:C0:AA:BB:CC', $events);

        $this->login();
        $page = $this->get('/phones');
        self::assertStringContainsString('Neue Telefone (2)', $page->body);
        self::assertStringContainsString('Zuweisen', $page->body);
        self::assertStringContainsString('ohne Erstzugang', $page->body);
        // Telefon ohne Erstzugang: Wert für DHCP-Option 66 gleich dabei
        $option66 = 'https://prov:pw-123@pbx.example.at/provision/';
        self::assertStringContainsString('value="' . $option66 . '"', $page->body);
        self::assertStringContainsString('data-copy-text="' . $option66 . '"', $page->body);
        $settings = $this->get('/phones/provisioning')->body;
        self::assertStringContainsString('DHCP-Option 66', $settings);
        self::assertStringContainsString('option tftp-server-name "' . $option66 . '";', $settings);
        self::assertStringContainsString('dhcp-option=66,"' . $option66 . '"', $settings);
        self::assertStringContainsString('value="' . $option66 . '"', $this->get('/phones/edit')->body);

        // Zuweisen direkt aus der Liste, Erstzugang ist allgemein geschlossen
        $saved = $this->post('/phones/save', [
            '_next' => '/phones',
            'mac' => '80:5E:C0:AA:BB:CC',
            'vendor' => 'yealink',
            'model' => 'T54W',
            'label' => '',
            'extension_id' => (string) $this->extension,
            'transport' => 'udp',
            'blf_keys' => '',
            'serial_number' => '',
        ]);
        self::assertSame(303, $saved->status, $saved->body);
        self::assertStringContainsString('Neue Telefone (1)', $this->get('/phones')->body);

        // Ohne Zugang weiterhin nichts, mit Erstzugang die Konfiguration samt eigenem Zugang
        self::assertSame(401, $this->get('/provision/805ec0aabbcc.cfg')->status);
        $config = $this->get('/provision/805ec0aabbcc.cfg', $shared);
        self::assertSame(200, $config->status, $config->body);
        self::assertStringContainsString('sip-geheim', $config->body);
        self::assertStringContainsString('static.auto_provision.server.username = 805ec0aabbcc', $config->body);

        // Ein von Hand angelegtes, nie gesehenes Telefon bekommt den Erstzugang nicht ohne Öffnen
        $this->post('/phones/save', [
            'mac' => '00:15:65:12:34:56',
            'vendor' => 'yealink',
            'model' => 'T46U',
            'label' => 'Lager',
            'extension_id' => (string) $this->extension,
            'transport' => 'udp',
            'blf_keys' => '',
            'serial_number' => '',
        ]);
        self::assertNull($this->pdo()->query("SELECT enroll_until FROM phones WHERE mac = '001565123456'")->fetchColumn());
        self::assertSame(401, $this->get('/provision/001565123456.cfg', $shared)->status);
    }

    public function testPhoneIpOpensPhoneWebInterface(): void
    {
        $this->addPhone('805ec0123456');
        $this->addPhone('001565aabbcc', null);
        $this->pdo()->exec("UPDATE phones SET last_provisioned_ip = '192.168.1.80' WHERE mac = '001565aabbcc'");
        $this->engine->contacts = [[
            'endpoint' => 'e103',
            'uri' => 'sip:e103@192.168.1.57:5060',
            'address' => '192.168.1.57:5060',
            'user_agent' => 'Yealink SIP-T54W 96.86.0.70 80:5e:c0:12:34:56',
            'status' => 'Reachable',
            'rtt_ms' => 12,
        ]];
        $this->login();
        $body = $this->get('/phones')->body;
        // Angemeldet: Adresse aus der SIP-Anmeldung, sonst die des letzten Abrufs; neuer Tab
        self::assertStringContainsString('href="http://192.168.1.57/" target="_blank" rel="noopener noreferrer"', $body);
        self::assertStringContainsString('href="http://192.168.1.80/" target="_blank"', $body);
        self::assertSame('', \Tx9\Admin\Modules\PhonesModule::hostOf('pbx.example.at'));
        self::assertSame('http://[fe80::1]/', \Tx9\Admin\Modules\PhonesModule::webUrl(
            \Tx9\Admin\Modules\PhonesModule::hostOf('[fe80::1]:5060'),
        ));
    }

    public function testReloadAndRestartSendSipNotify(): void
    {
        $id = $this->addPhone('001565aabbcc');
        $this->addPhone('001565ccddee', null);
        $this->login();

        self::assertSame(303, $this->post('/phones/resync', ['id' => (string) $id])->status);
        self::assertSame(
            ['action' => 'PJSIPNotify', 'endpoint' => 'e103', 'event' => 'check-sync;reboot=false'],
            $this->engine->actions[0],
        );
        $this->post('/phones/resync', ['id' => (string) $id, 'reboot' => '1']);
        self::assertSame('check-sync;reboot=true', $this->engine->actions[1]['event']);

        $this->post('/phones/resync', ['all' => '1']);
        self::assertCount(3, $this->engine->actions);
        self::assertStringContainsString('1 Telefon(e)', $this->get('/phones')->body);

        $page = $this->get('/phones/config?id=' . $id);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Konfiguration neu laden', $page->body);
        self::assertStringContainsString('https://001565aabbcc:', $page->body);
    }

    public function testBulkActionsForMarkedPhones(): void
    {
        $a = $this->addPhone('001565aabbcc');
        $b = $this->addPhone('001565ccddee');
        $c = $this->addPhone('000413aabbcc', null, 'snom');
        $this->login();

        $page = $this->get('/phones')->body;
        self::assertStringContainsString('data-bulk-table="bulk-phones"', $page);
        self::assertStringContainsString('form="bulk-phones"', $page);
        // Kategorien zum Markieren: Hersteller, Nebenstelle, Status …
        self::assertStringContainsString('&quot;Hersteller&quot;:&quot;Snom&quot;', $page);
        self::assertStringContainsString('&quot;Nebenstelle&quot;:&quot;ohne&quot;', $page);

        // Neu laden: je Nebenstelle nur einmal
        $this->post('/phones/bulk', ['action' => 'resync', 'ids' => [(string) $a, (string) $b]]);
        self::assertCount(1, $this->engine->actions);

        // Sperren: keine Konfiguration mehr, auch nicht über den Erstzugang
        $this->post('/phones/bulk', ['action' => 'block', 'ids' => [(string) $a, (string) $c]]);
        self::assertSame(2, (int) $this->pdo()->query('SELECT COUNT(*) FROM phones WHERE blocked_at IS NOT NULL')
            ->fetchColumn());
        self::assertStringContainsString('2 Telefon(e) gesperrt', $this->get('/phones')->body);
        $this->post('/phones/enrollment', ['action' => 'open']);
        $shared = ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('prov:pw-123')];
        self::assertSame(403, $this->get('/provision/001565aabbcc.cfg', $shared)->status);
        self::assertSame(200, $this->get('/provision/001565ccddee.cfg', $shared)->status);
        $secret = (string) $this->pdo()->query("SELECT prov_secret FROM phones WHERE mac = '001565aabbcc'")
            ->fetchColumn();
        if ($secret !== '') {
            $own = ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('001565aabbcc:' . $secret)];
            self::assertSame(403, $this->get('/provision/001565aabbcc.cfg', $own)->status);
        }
        // Gesperrte Telefone bekommen auch kein Neuladen
        $this->post('/phones/bulk', ['action' => 'resync', 'ids' => [(string) $a]]);
        self::assertCount(1, $this->engine->actions);

        $this->post('/phones/bulk', ['action' => 'unblock', 'ids' => [(string) $a]]);
        self::assertSame(200, $this->get('/provision/001565aabbcc.cfg', $shared)->status);

        // Unbekannte Aktion, nichts markiert, fremde Ids
        $this->post('/phones/bulk', ['action' => 'drop', 'ids' => [(string) $a]]);
        $this->post('/phones/bulk', ['action' => 'delete', 'ids' => ['99999']]);
        self::assertSame(3, (int) $this->pdo()->query('SELECT COUNT(*) FROM phones')->fetchColumn());

        $this->post('/phones/bulk', ['action' => 'delete', 'ids' => [(string) $b, (string) $c]]);
        self::assertSame([$a], array_map('intval', $this->pdo()->query('SELECT id FROM phones')
            ->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertSame(1, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'phone.bulk_delete'",
        )->fetchColumn());
    }

    public function testAdminPasswordGoesIntoEveryConfiguration(): void
    {
        $this->addPhone('001565aabbcc');
        $this->addPhone('000413aabbcc', $this->extension, 'snom');
        $this->addPhone('000b82aabbcc', $this->extension, 'grandstream');
        $this->login();
        self::assertSame(200, $this->get('/phones/provisioning')->status);
        self::assertSame(422, $this->post('/phones/provisioning', ['admin_password' => 'a b'])->status);
        self::assertSame(303, $this->post('/phones/provisioning', ['admin_password' => 'Tel-Admin.42'])->status);

        $this->pdo()->exec("UPDATE phones SET prov_secret = CONCAT('pw-', mac)");
        $fetch = fn (string $mac, string $file): string => $this->get('/provision/' . $file, [
            'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode("{$mac}:pw-{$mac}"),
        ])->body;
        self::assertStringContainsString('static.security.user_password = admin:Tel-Admin.42', $fetch('001565aabbcc', '001565aabbcc.cfg'));
        $snom = $fetch('000413aabbcc', 'snom000413aabbcc.xml');
        self::assertStringContainsString('<admin_mode_password perm="">Tel-Admin.42</admin_mode_password>', $snom);
        self::assertStringContainsString('https://000413aabbcc:pw-000413aabbcc@pbx.example.at/provision/snom000413aabbcc.xml', $snom);
        $gs = $fetch('000b82aabbcc', 'cfg000b82aabbcc.xml');
        self::assertStringContainsString('<P2>Tel-Admin.42</P2>', $gs);
        self::assertStringContainsString('<P1360>000b82aabbcc</P1360>', $gs);
        self::assertStringContainsString('<P1361>pw-000b82aabbcc</P1361>', $gs);
    }

    public function testNewPhonesAreRegisteredWithTheVendorService(): void
    {
        $this->login();
        self::assertSame(303, $this->post('/phones/provisioning', [
            'admin_password' => '',
            'yealink_region' => 'https://eu-api.ymcs.yealink.com',
            'yealink_client_id' => 'cid',
            'yealink_secret' => 'csecret',
        ])->status);
        $settings = $this->get('/phones/provisioning')->body;
        self::assertStringNotContainsString('csecret', $settings);
        self::assertStringNotContainsString('csecret', (string) $this->pdo()
            ->query("SELECT value FROM settings WHERE name = 'redirect_yealink_secret'")->fetchColumn());

        $this->http = new RecordingHttpClient([
            ['status' => 200, 'body' => '{"access_token":"tok"}'],
            ['status' => 200, 'body' => '{}'],
            ['status' => 200, 'body' => '{"successCount":1,"failureCount":0}'],
        ]);
        $saved = $this->post('/phones/save', [
            'mac' => '001565aabbcc',
            'vendor' => 'yealink',
            'model' => '',
            'label' => '',
            'extension_id' => (string) $this->extension,
            'transport' => 'udp',
            'blf_keys' => '',
            'serial_number' => '',
        ]);
        self::assertSame(303, $saved->status, $saved->body);
        self::assertCount(3, $this->http->requests);
        $device = json_decode((string) $this->http->requests[2]['body'], true)[0];
        $secret = (string) $this->pdo()->query("SELECT prov_secret FROM phones")->fetchColumn();
        self::assertSame('https://pbx.example.at/provision/', $device['uniqueServerUrl']);
        self::assertSame($secret, $device['password']);
        self::assertSame('ok', $this->pdo()->query('SELECT redirect_status FROM phones')->fetchColumn());

        // Fehler des Dienstes stehen am Telefon
        $this->http = new RecordingHttpClient([['status' => 401, 'body' => '']]);
        $id = (int) $this->pdo()->query('SELECT id FROM phones')->fetchColumn();
        $this->post('/phones/redirect', ['id' => (string) $id]);
        self::assertSame('error', $this->pdo()->query('SELECT redirect_status FROM phones')->fetchColumn());
        self::assertStringContainsString('Client-ID und Secret', $this->get('/phones/config?id=' . $id)->body);
    }

    public function testGenericPhonesShowManualSetupInsteadOfAConfiguration(): void
    {
        $this->login();
        $form = $this->get('/phones/edit')->body;
        self::assertStringContainsString('value="generic"', $form);
        self::assertStringContainsString('Generisch / andere Marke', $form);

        $saved = $this->post('/phones/save', [
            'mac' => '00:04:F2:11:22:33',
            'vendor' => 'generic',
            'model' => 'VVX 450',
            'label' => 'Lager Poly',
            'extension_id' => (string) $this->extension,
            'transport' => 'udp',
            'blf_keys' => '',
            'serial_number' => '',
        ]);
        self::assertSame(303, $saved->status, $saved->body);
        $id = (int) $this->pdo()->query("SELECT id FROM phones WHERE vendor = 'generic'")->fetchColumn();
        self::assertGreaterThan(0, $id);

        $list = $this->get('/phones')->body;
        self::assertStringContainsString('&quot;Modell&quot;:&quot;VVX 450&quot;', $list);
        self::assertStringContainsString('von Hand', $list);
        self::assertStringContainsString('Einrichtung', $list);

        $page = $this->get('/phones/config?id=' . $id);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('SIP-Konto im Telefon eintragen', $page->body);
        self::assertStringContainsString('<code>pbx.example.at</code>', $page->body);
        self::assertStringContainsString('<code>5060</code>', $page->body);
        self::assertStringContainsString('<code>e103</code>', $page->body);
        self::assertStringContainsString('<code>sip-geheim</code>', $page->body);
        self::assertStringNotContainsString('Erzeugte Konfiguration', $page->body);

        // TX9 liefert keine Datei aus, auch nicht unter einer Hersteller-Adresse
        $this->post('/phones/enrollment', ['action' => 'open']);
        $shared = ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('prov:pw-123')];
        self::assertNotSame(200, $this->get('/provision/0004f2112233.cfg', $shared)->status);
        // Neu laden per NOTIFY gilt nur für provisionierte Telefone
        $this->post('/phones/bulk', ['action' => 'resync', 'ids' => [(string) $id]]);
        self::assertSame([], $this->engine->actions);
    }

    public function testSwitchMarkedOrAllPhonesToTls(): void
    {
        $a = $this->addPhone('001565aabbcc');
        $b = $this->addPhone('000413aabbcc', null, 'snom');
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('104', 'Hof', 'e104', 'x')",
        );
        $g = $this->addPhone('0004f2112233', (int) $this->pdo()->lastInsertId(), 'generic');
        $this->engine->contacts = [['endpoint' => 'e103', 'status' => 'Reachable', 'uri' => '', 'address' => '',
            'user_agent' => '', 'rtt_ms' => 3]];
        $this->login();

        // Ohne Zertifikat kein TLS
        $this->post('/phones/bulk', ['action' => 'transport_tls', 'ids' => [(string) $a]]);
        self::assertStringContainsString('Ohne Zertifikat bietet TX9 kein SIP über TLS an', $this->get('/phones')->body);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM phones WHERE transport = 'tls'")
            ->fetchColumn());
        $edit = $this->post('/phones/save', [
            'id' => (string) $a, 'mac' => '00:15:65:AA:BB:CC', 'vendor' => 'yealink', 'model' => '', 'label' => '',
            'extension_id' => (string) $this->extension, 'transport' => 'tls', 'blf_keys' => '', 'serial_number' => '',
        ]);
        self::assertStringContainsString('Ohne Zertifikat', $edit->body);

        file_put_contents($this->dir . '/fullchain.pem', 'cert');
        file_put_contents($this->dir . '/privkey.pem', 'key');
        $page = $this->get('/phones')->body;
        self::assertStringContainsString('Verschlüsselung (TLS)', $page);
        self::assertStringContainsString('Auf TLS umstellen (verschlüsselt)', $page);
        self::assertStringContainsString('<strong data-tls-desk>0</strong>', $page);

        // Auswahl: das Telefon der Nebenstelle 103 lädt neu, SRTP wird Pflicht
        $this->post('/phones/bulk', ['action' => 'transport_tls', 'ids' => [(string) $a]]);
        self::assertSame('tls', $this->pdo()->query("SELECT transport FROM phones WHERE id = {$a}")->fetchColumn());
        self::assertSame('udp', $this->pdo()->query("SELECT transport FROM phones WHERE id = {$b}")->fetchColumn());
        self::assertSame(
            [['action' => 'PJSIPNotify', 'endpoint' => 'e103', 'event' => 'check-sync;reboot=false']],
            $this->engine->actions,
        );
        $page = $this->get('/phones')->body;
        self::assertStringContainsString('1 Telefon(e) auf TLS (verschlüsselt) umgestellt.', $page);
        self::assertStringContainsString('<strong data-tls-desk>1</strong>', $page);
        $pjsip = (string) file_get_contents($this->dir . '/asterisk/pjsip.conf');
        self::assertMatchesRegularExpression('/\[e103\][^\[]*media_encryption=sdes/s', $pjsip);
        self::assertStringContainsString('transport_type = 2', $this->get('/phones/config?id=' . $a)->body);

        // Alle: auch das generische Telefon, mit Hinweis zum Umstellen von Hand
        $this->post('/phones/transport', ['transport' => 'tls']);
        self::assertSame(3, (int) $this->pdo()->query("SELECT COUNT(*) FROM phones WHERE transport = 'tls'")
            ->fetchColumn());
        $page = $this->get('/phones')->body;
        self::assertStringContainsString('2 Telefon(e) auf TLS (verschlüsselt) umgestellt.', $page);
        self::assertStringContainsString('1 generische(s) Telefon(e) bitte von Hand umstellen', $page);
        self::assertStringContainsString('<code>5061</code>', $this->get('/phones/config?id=' . $g)->body);

        // Und zurück
        $this->post('/phones/transport', ['transport' => 'udp']);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM phones WHERE transport = 'tls'")
            ->fetchColumn());
        $pjsip = (string) file_get_contents($this->dir . '/asterisk/pjsip.conf');
        self::assertDoesNotMatchRegularExpression('/\[e103\][^\[]*media_encryption=sdes/s', $pjsip);
        self::assertSame(2, (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'phone.transport_all'",
        )->fetchColumn());
    }

    private function addPhone(string $mac, ?int $extension = -1, string $vendor = 'yealink'): int
    {
        $stmt = $this->pdo()->prepare('INSERT INTO phones (mac, vendor, extension_id) VALUES (?, ?, ?)');
        $stmt->execute([$mac, $vendor, $extension === -1 ? $this->extension : $extension]);

        return (int) $this->pdo()->lastInsertId();
    }

    private function kernel(): Kernel
    {
        return new Kernel(
            [
                'app_key' => self::APP_KEY,
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                ],
                'tls_dir' => $this->dir,
                'provisioning_http' => $this->http,
            ],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
    }

    private function login(): void
    {
        $this->get('/login');
        $response = $this->kernel()->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => 'admin',
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data): Response
    {
        return $this->kernel()->handle(
            new Request('POST', $path, [], $data + ['_csrf' => (new Csrf($this->session))->token()]),
        );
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

        return $this->kernel()->handle(new Request('GET', $path, $query, [], $server));
    }
}
