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
use Cenx\Tests\Unit\Import\ThreeCxFixture;

/**
 * Backup > Aus 3CX übernehmen: Hochladen, Vorschau, Auswahl, Übernahme, Bericht.
 */
final class ThreeCxImportWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("UPDATE settings SET value = '3' WHERE name = 'extension_length'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('technik', 'technik@example.at', 'Tom Technik', 'geheim-123', Role::TelephonyAdmin);

        $this->root = sys_get_temp_dir() . '/cenx-3cx-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/asterisk', 0777, true);
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->root . '/var',
                'asterisk' => ['config_dir' => $this->root . '/asterisk'],
            ],
            $this->pdo(),
            $this->session,
            new FakeEngine(),
            new SystemMetrics(),
            system: new FakeSystemRunner(),
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
        $this->pdo()->exec("UPDATE settings SET value = '3' WHERE name = 'extension_length'");
        parent::tearDown();
    }

    public function testOnlySystemAdminsMayImport(): void
    {
        $this->login('technik');

        self::assertSame(403, $this->get('/backup/import-3cx')->status);
        self::assertSame(403, $this->upload()->status);
    }

    public function testUploadShowsPreviewWithStatusAndReport(): void
    {
        $this->login('admin');
        self::assertStringContainsString('3CX-Sicherung hochladen', $this->get('/backup/import-3cx')->body);
        self::assertStringContainsString('href="/backup/import-3cx"', $this->get('/backup')->body);

        $response = $this->upload();
        self::assertSame(303, $response->status, $response->body);
        $page = $this->get('/backup/import-3cx')->body;

        self::assertStringContainsString('3CX-Version', $page);
        self::assertStringContainsString('von 3 auf 4 gestellt', $page);
        self::assertStringContainsString('value="extension:2001"', $page);
        self::assertStringContainsString('value="ring_group:650"', $page);
        self::assertStringContainsString('value="ivr:HOL"', $page);
        self::assertStringNotContainsString('value="ivr:7777"', $page, 'internes 3CX-Menü ist nicht auswählbar');
        self::assertStringContainsString('Internes 3CX-Menü', $page);
        self::assertStringNotContainsString('value="outbound:EM_No_Rettung"', $page);
        self::assertStringContainsString('Notrufe wählt CENX immer selbst', $page);
        self::assertStringContainsString('value="inbound:+43123456703"', $page, 'Rufnummer ohne eigene Regel aus „Alle Anrufe“');
        self::assertStringNotContainsString('*99', $page);
        self::assertStringContainsString('Mailbox-PIN wird neu erzeugt.', $page, 'PIN 12 ist zu kurz');
        self::assertStringContainsString('dieses Telefon bitte von Hand einrichten', $page);
        self::assertStringContainsString('Fax-Nebenstelle 888', $page);
        self::assertStringContainsString('3 Gespräche aus der 3CX-Anrufliste', $page);
        // Zugangsdaten erscheinen nie auf der Seite
        self::assertStringNotContainsString('Trunk-Geheim-42', $page);
        self::assertStringNotContainsString('Alt-Passwort', $page);

        $report = $this->get('/backup/import-3cx/report');
        self::assertSame(200, $report->status);
        self::assertStringContainsString('attachment', (string) $report->header('Content-Disposition'));
        self::assertStringContainsString('[nicht übertragbar] EM_No_Rettung', $report->body);
        self::assertStringNotContainsString('Trunk-Geheim-42', $report->body);
    }

    public function testApplyCreatesSelectedEntries(): void
    {
        $this->login('admin');
        $this->upload();
        $keys = [
            'extension:2001', 'extension:2002', 'extension:2003', 'group:3CX-Standardgruppe',
            'ring_group:600', 'ring_group:650', 'queue:660', 'ivr:HOL', 'ivr:800', 'greeting:2001',
            'trunk:TESTPROVIDER', 'inbound:+43123456701', 'inbound:+43123456702', 'inbound:+43123456703',
            'inbound:+4312345670', 'outbound:Alle', 'outbound:Ausland', 'phone:805ec0000001', 'contact:0',
            'outbound:EM_No_Rettung', // nicht übertragbar, wird ignoriert
        ];
        $response = $this->post('/backup/import-3cx/apply', ['items' => $keys]);
        self::assertSame(303, $response->status, $response->body);

        $pdo = $this->pdo();
        $one = static fn (string $sql) => $pdo->query($sql)->fetch();
        self::assertSame('4', $pdo->query("SELECT value FROM settings WHERE name = 'extension_length'")->fetchColumn());

        $anna = $one("SELECT * FROM extensions WHERE number = '2001'");
        self::assertSame('Anna Beispiel', $anna['display_name']);
        self::assertSame('anna@example.at', $anna['email']);
        self::assertSame('1234', $anna['voicemail_pin']);
        self::assertNotSame('Alt-Passwort-2001', $anna['sip_secret'], 'neue Zugangsdaten (NF-SEC-02)');
        self::assertSame('2002', $anna['forward_busy']);
        self::assertSame('006641234567', $anna['forward_unavailable'], 'extern mit Amtsholung');
        self::assertNull($anna['forward_no_answer'], 'Mailbox ist ohnehin Standard');
        self::assertSame('+43123456701', $anna['outbound_caller_id']);
        self::assertSame(25, (int) $anna['ring_timeout_seconds']);
        self::assertNotSame('12', $one("SELECT voicemail_pin FROM extensions WHERE number = '2002'")['voicemail_pin']);
        self::assertSame('Empfang', $one("SELECT display_name FROM extensions WHERE number = '2003'")['display_name']);

        self::assertSame(2, (int) $pdo->query("SELECT COUNT(*) FROM extension_group_members m JOIN extension_groups g ON g.id = m.group_id WHERE g.name = '3CX-Standardgruppe'")->fetchColumn());

        $rg = $one("SELECT * FROM ring_groups WHERE number = '600'");
        self::assertSame('hunt', $rg['strategy']);
        self::assertSame('voicemail', $rg['fallback_type']);
        self::assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM ring_group_members WHERE ring_group_id = ' . (int) $rg['id'])->fetchColumn());
        self::assertSame('Lager-Durchsage', $one("SELECT name FROM paging_groups WHERE number = '650'")['name']);
        $queue = $one("SELECT * FROM queues WHERE number = '660'");
        self::assertSame('leastrecent', $queue['strategy']);
        self::assertSame(12, (int) $queue['agent_ring_seconds']);

        $menu = $one("SELECT * FROM ivrs WHERE number = '800'");
        self::assertNotNull($menu['prompt_id']);
        self::assertSame('extension', $menu['timeout_type']);
        $options = $pdo->query('SELECT digit, target_type FROM ivr_options WHERE ivr_id = ' . (int) $menu['id'] . ' ORDER BY digit')
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(['1' => 'extension', '2' => 'ring_group', '9' => 'hangup'], $options);
        self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM prompts WHERE name = '3CX: Out of office IVR'")->fetchColumn());
        self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM prompts WHERE name = 'Mailbox-Begrüßung 2001 (3CX)'")->fetchColumn());

        $trunk = $one("SELECT * FROM trunks WHERE name = 'TESTPROVIDER'");
        self::assertSame('sip.example.net', $trunk['host']);
        self::assertSame('proxy.example.net', $trunk['outbound_proxy']);
        self::assertSame(5060, (int) $trunk['port']);
        self::assertSame('register', $trunk['auth_mode']);
        self::assertSame('Trunk-Geheim-42', $trunk['secret']);
        self::assertSame('alaw,g722', $trunk['codecs']);
        self::assertSame(4, (int) $trunk['max_channels']);
        self::assertSame(1, (int) $trunk['is_emergency_trunk']);

        $dids = $pdo->query('SELECT number, destination_type, closed_type, schedule_id FROM dids ORDER BY number')->fetchAll(\PDO::FETCH_UNIQUE);
        self::assertSame(['+4312345670', '+43123456701', '+43123456702', '+43123456703'], array_keys($dids));
        self::assertSame('extension', $dids['+43123456701']['destination_type']);
        self::assertSame('voicemail', $dids['+43123456701']['closed_type']);
        self::assertNotNull($dids['+43123456701']['schedule_id']);
        self::assertSame('ivr', $dids['+43123456702']['destination_type']);
        self::assertNull($dids['+43123456702']['schedule_id']);
        self::assertSame('ring_group', $dids['+43123456703']['destination_type']);

        $rules = $pdo->query('SELECT name, prefixes, min_length, max_length, strip_digits, trunk1_id, trunk2_id FROM outbound_rules ORDER BY position')
            ->fetchAll(\PDO::FETCH_UNIQUE);
        self::assertSame(['Alle', 'Ausland'], array_keys($rules));
        self::assertSame('', $rules['Alle']['prefixes'], '0 … 9 heißt jede Nummer');
        self::assertNull($rules['Alle']['trunk2_id']);
        self::assertSame('00', $rules['Ausland']['prefixes']);
        self::assertSame([8, 15, 2], [(int) $rules['Ausland']['min_length'], (int) $rules['Ausland']['max_length'], (int) $rules['Ausland']['strip_digits']]);

        $phone = $one("SELECT * FROM phones WHERE mac = '805ec0000001'");
        self::assertSame(['yealink', 'T46'], [$phone['vendor'], $phone['model']]);
        self::assertSame((int) $anna['id'], (int) $phone['extension_id']);
        self::assertNotSame('', $phone['prov_secret']);
        self::assertSame('Beispiel GmbH', $one('SELECT company FROM contacts WHERE owner_user_id IS NULL')['company']);

        // Ergebnis, Bericht und erzeugte Asterisk-Konfiguration
        $page = $this->get('/backup/import-3cx')->body;
        self::assertStringContainsString('Ergebnis der Übernahme', $page);
        self::assertStringContainsString('Mitglieder 2999 fehlen in CENX', $page);
        self::assertStringContainsString('Ziel Fax 888 gibt es in CENX nicht', $page);
        self::assertStringContainsString('3CX-Sicherung hochladen', $page, 'danach ist ein neuer Upload möglich');
        self::assertSame([], glob($this->root . '/var/import-3cx/audio/*') ?: [], 'Ansagen und Schnappschuss sind gelöscht');
        self::assertFileDoesNotExist($this->root . '/var/import-3cx/snapshot.json');
        $report = $this->get('/backup/import-3cx/report')->body;
        self::assertStringContainsString('3CX-Import: Ergebnis', $report);
        self::assertStringContainsString('Nebenstellen: 2001 Anna Beispiel', $report);
        self::assertStringContainsString('[cenx-ext-2001]', (string) file_get_contents($this->root . '/asterisk/extensions.conf'));
        self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'import.3cx_apply'")->fetchColumn());
    }

    public function testExistingEntriesStayUntouched(): void
    {
        $this->pdo()->exec("UPDATE settings SET value = '4' WHERE name = 'extension_length'");
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('2001', 'Schon da', '2001-abc', 'x')");
        $this->login('admin');
        $this->upload();

        $page = $this->get('/backup/import-3cx')->body;
        self::assertStringNotContainsString('value="extension:2001"', $page);
        self::assertStringContainsString('schon vorhanden', $page);
        self::assertStringNotContainsString('gestellt', $page, 'Länge passt schon');

        $this->post('/backup/import-3cx/apply', ['items' => ['extension:2001', 'extension:2002']]);
        self::assertSame('Schon da', $this->pdo()->query("SELECT display_name FROM extensions WHERE number = '2001'")->fetchColumn());
        self::assertSame(2, (int) $this->pdo()->query('SELECT COUNT(*) FROM extensions')->fetchColumn());
    }

    public function testRejectsInvalidUploadAndCanDiscard(): void
    {
        $this->login('admin');
        $file = $this->root . '/kein.zip';
        file_put_contents($file, 'nichts');
        $response = $this->post('/backup/import-3cx/upload', [], [
            'archive' => ['name' => 'kein.zip', 'tmp_name' => $file, 'size' => 6, 'error' => UPLOAD_ERR_OK],
        ]);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('kein ZIP-Archiv', $response->body);

        $this->upload();
        self::assertStringContainsString('Vorschau', $this->get('/backup/import-3cx')->body);
        self::assertSame(303, $this->post('/backup/import-3cx/discard')->status);
        self::assertStringContainsString('3CX-Sicherung hochladen', $this->get('/backup/import-3cx')->body);
        self::assertFileDoesNotExist($this->root . '/var/import-3cx/snapshot.json');
    }

    private function upload(): Response
    {
        $file = ThreeCxFixture::zip($this->root . '/3CXScheduledBackup.zip');

        return $this->post('/backup/import-3cx/upload', [], [
            'archive' => ['name' => '3CXScheduledBackup.zip', 'tmp_name' => $file, 'size' => filesize($file), 'error' => UPLOAD_ERR_OK],
        ]);
    }

    private function login(string $username): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $username,
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path));
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $files
     */
    private function post(string $path, array $data = [], array $files = []): Response
    {
        $data['_csrf'] = (new Csrf($this->session))->token();

        return $this->kernel->handle(new Request('POST', $path, [], $data, [], $files));
    }
}
