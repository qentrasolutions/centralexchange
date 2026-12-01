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
use Cenx\Navigation\AdminNavigation;

/**
 * Zentrale Anrufbeschränkungen und Sperrliste über das Webinterface,
 * mit erzeugtem Wählplan.
 */
final class CallRestrictionsWebTest extends DatabaseTestCase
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

        $this->dir = sys_get_temp_dir() . '/cenx-tel-' . bin2hex(random_bytes(4));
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

    public function testPresetsCountriesAndExceptionsReachTheDialplan(): void
    {
        $this->login();
        foreach (['/call-restrictions', '/call-restrictions/presets', '/call-restrictions/edit'] as $path) {
            self::assertSame(200, $this->get($path)->status, $path);
        }
        self::assertStringContainsString('Kuba', $this->get('/call-restrictions/presets')->body);

        $response = $this->post('/call-restrictions/presets', [
            'preset' => ['premium-at', 'satellite', 'gibt-es-nicht'],
            'country' => ['53', '1876,1658'],
        ]);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame(4, (int) $this->pdo()->query('SELECT COUNT(*) FROM call_restrictions')->fetchColumn());
        // Zweimal hinzufügen legt nichts doppelt an
        $this->post('/call-restrictions/presets', ['preset' => ['premium-at']]);
        self::assertSame(4, (int) $this->pdo()->query('SELECT COUNT(*) FROM call_restrictions')->fetchColumn());

        $plan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString('REGEX("^(0900|0901|0930|0931|0939)" ${EXTEN})', $plan);
        self::assertStringContainsString('REGEX("^(001876|001658)" ${EXTEN})', $plan);
        self::assertStringContainsString('; Land: Kuba', $plan);

        // Eigener Eintrag mit Ausnahme für eine Nebenstelle und eine Gruppe
        $this->pdo()->exec(
            "INSERT INTO extensions (id, number, display_name, sip_username, sip_secret, voicemail_pin, outbound_permission)"
            . " VALUES (50, '150', 'Chefin', 'cx150', 'GeheimGeheimGeheim1234', '1234', 'premium'),"
            . " (51, '151', 'Technik', 'cx151', 'GeheimGeheimGeheim1234', '1234', 'international')",
        );
        $this->pdo()->exec("INSERT INTO extension_groups (id, name) VALUES (7, 'Technik')");
        $this->pdo()->exec('INSERT INTO extension_group_members (group_id, extension_id) VALUES (7, 51)');
        $response = $this->post('/call-restrictions/save', [
            'name' => 'Auslandsverbot',
            'direction' => 'outbound',
            'prefixes' => "00\n+49 30",
            'enabled' => '1',
            'exempt_extensions_on' => ['50'],
            'exempt_groups' => ['7', '999'],
        ]);
        self::assertSame(303, $response->status, $response->body);
        $row = $this->pdo()->query("SELECT * FROM call_restrictions WHERE name = 'Auslandsverbot'")->fetch();
        self::assertSame('00,004930', $row['prefixes']);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM call_restriction_groups')->fetchColumn());
        $id = (int) $row['id'];

        $pjsip = (string) file_get_contents($this->dir . '/asterisk/pjsip.conf');
        self::assertStringContainsString('set_var=CENX_EXEMPT=-' . $id . '-', $pjsip);
        self::assertSame(4, substr_count($pjsip, 'set_var=CENX_EXEMPT=-' . $id . '-'), '150 und 151, je Telefon und Browser');

        $edit = $this->get('/call-restrictions/edit?id=' . $id)->body;
        self::assertStringContainsString("00\n004930", $edit);
        self::assertMatchesRegularExpression('/name="exempt_groups\[\]" value="7"\s+checked/', $edit);
        self::assertStringContainsString('1 Nebenstellen, 1 Gruppen', $this->get('/call-restrictions')->body);

        $invalid = $this->post('/call-restrictions/save', ['name' => 'Kaputt', 'direction' => 'outbound', 'prefixes' => '09*']);
        self::assertSame(422, $invalid->status);
    }

    public function testBlockListImportExportAndDirections(): void
    {
        $this->login();
        $response = $this->post('/blocked-numbers/save', [
            'number' => '+43 664 1234567', 'direction' => 'outbound', 'description' => 'Kostenfalle',
        ]);
        self::assertSame(303, $response->status, $response->body);
        $this->post('/blocked-numbers/save', ['number' => 'anonym', 'direction' => 'outbound']);
        self::assertSame(
            'inbound',
            $this->pdo()->query("SELECT direction FROM blocked_numbers WHERE number = 'anonymous'")->fetchColumn(),
        );

        self::assertSame(200, $this->get('/blocked-numbers/import')->status);
        $response = $this->post('/blocked-numbers/import', [
            'numbers' => "# Liste\n0900 666 666; Abzocke\n+436641234567\n0049301111111\tinbound\nunsinn\n",
            'direction' => 'both',
        ]);
        self::assertSame(422, $response->status, 'eine Zeile ist ungültig');
        self::assertStringContainsString('2 Nummern neu gesperrt, 0 geändert, 1 schon vorhanden.', $response->body);
        self::assertStringContainsString('Zeile 5', $response->body);
        self::assertSame(
            'outbound',
            $this->pdo()->query("SELECT direction FROM blocked_numbers WHERE number = '+436641234567'")->fetchColumn(),
            'ohne Überschreiben bleibt die Richtung',
        );

        $file = tempnam(sys_get_temp_dir(), 'cenx-block');
        file_put_contents($file, "number;direction;description\n+436641234567;both;Neu\n");
        $response = $this->kernel->handle(new Request(
            'POST',
            '/blocked-numbers/import',
            [],
            ['_csrf' => $this->token(), 'update' => '1'],
            [],
            ['file' => ['name' => 'liste.csv', 'tmp_name' => $file, 'size' => filesize($file), 'error' => UPLOAD_ERR_OK]],
        ));
        unlink($file);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame(
            'both',
            $this->pdo()->query("SELECT direction FROM blocked_numbers WHERE number = '+436641234567'")->fetchColumn(),
        );

        $plan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("[cenx-blocked-out]\n", $plan);
        self::assertStringContainsString("exten => 0900666666,1,Return()\n", $plan);
        self::assertStringContainsString("exten => 06641234567,1,Return()\n", $plan);
        self::assertStringNotContainsString('exten => 0049301111111,1,Return()', $plan, 'nur eingehend');
        self::assertStringContainsString("exten => 0049301111111,1,Hangup(21)\n", $plan);

        $export = $this->get('/blocked-numbers/export');
        self::assertSame(200, $export->status);
        self::assertStringContainsString('number;direction;description;created_at', $export->body);
        self::assertStringContainsString('0900666666;both;Abzocke', $export->body);
        self::assertStringContainsString('anonymous;inbound;', $export->body);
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
