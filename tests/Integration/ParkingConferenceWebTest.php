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

/**
 * Parkplätze und Konferenzräume: Verwaltung mit Nummernprüfung und erzeugter
 * Asterisk-Konfiguration, Anzeige und Steuerung im Webclient.
 */
final class ParkingConferenceWebTest extends DatabaseTestCase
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
        $ben = $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-456', Role::User);
        $insert = $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insert->execute(['101', 'Anna Berger', $anna, '101-abcdef', 'SecretAnna1234567', '1234']);
        $this->annaExt = (int) $this->pdo()->lastInsertId();
        $insert->execute(['102', 'Ben Huber', $ben, '102-ghijkl', 'SecretBen12345678', '1234']);

        $this->dir = sys_get_temp_dir() . '/cenx-pc-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var'] as $sub) {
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

    public function testParkingLotIsCheckedAndWritesConfiguration(): void
    {
        $this->adminLogin();
        self::assertSame(200, $this->get('/parking')->status);
        self::assertSame(200, $this->get('/parking/edit')->status);
        $lot = [
            'name' => 'Empfang', 'number' => '700', 'slot_start' => '701', 'slot_count' => '10',
            'timeout_seconds' => '90', 'return_to_parker' => '1', 'return_ring_seconds' => '20',
            'fallback' => 'extension:' . $this->annaExt,
        ];

        // Positionen dürfen keine Nebenstelle überdecken, die Parknummer nicht dazwischen liegen
        self::assertSame(422, $this->post('/parking/save', ['slot_start' => '100'] + $lot)->status);
        self::assertSame(422, $this->post('/parking/save', ['number' => '705'] + $lot)->status);
        self::assertSame(422, $this->post('/parking/save', ['slot_start' => '995'] + $lot)->status);
        $response = $this->post('/parking/save', $lot);
        self::assertSame(303, $response->status, $response->body);

        // Nummern in den Positionen sind jetzt vergeben, auch für Konferenzräume und Nebenstellen
        self::assertSame(422, $this->post('/conferences/save', [
            'name' => 'Team', 'number' => '703', 'max_members' => '10',
        ])->status);
        self::assertSame(422, $this->post('/parking/save', $lot + [])->status, 'zweiter Parkplatz mit gleicher Nummer');
        self::assertSame(422, $this->post('/parking/save', [
            'name' => 'Lager', 'number' => '720', 'slot_start' => '708',
        ] + $lot)->status, 'Positionen überschneiden sich');

        $parking = (string) file_get_contents($this->dir . '/asterisk/res_parking.conf');
        self::assertStringContainsString("parkext => 700\n", $parking);
        self::assertStringContainsString("parkpos => 701-710\n", $parking);
        self::assertStringContainsString("parkingtime => 90\n", $parking);
        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertMatchesRegularExpression('/include => cenx-park-\d+/', $dialplan);
        self::assertMatchesRegularExpression('/exten => \*0,1,Park\(cenx-lot-\d+\)/', $dialplan);
        self::assertStringContainsString('exten => PJSIP_101-abcdef,1,', $dialplan);
        self::assertStringContainsString('exten => PJSIP_101-abcdef-web,1,Goto(PJSIP_101-abcdef,1)', $dialplan);
        self::assertStringContainsString('Gosub(cenx-ext-101,s,1)', $dialplan);
    }

    public function testConferenceRoomPinsModeratorsAndDestination(): void
    {
        $this->adminLogin();
        $room = [
            'name' => 'Team', 'number' => '800', 'max_members' => '10', 'announce_count' => '1',
            'pin' => '4711', 'moderator_pin' => '9999',
            'members_on' => [(string) $this->annaExt], 'members_pos' => [(string) $this->annaExt => '1'],
        ];
        self::assertSame(422, $this->post('/conferences/save', ['pin' => '12a'] + $room)->status);
        self::assertSame(422, $this->post('/conferences/save', ['moderator_pin' => '4711'] + $room)->status);
        self::assertSame(422, $this->post('/conferences/save', ['number' => '101'] + $room)->status);
        $response = $this->post('/conferences/save', $room);
        self::assertSame(303, $response->status, $response->body);
        $id = (int) $this->pdo()->query('SELECT id FROM conference_rooms')->fetchColumn();
        self::assertSame(200, $this->get('/conferences')->status);

        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("exten => 800,1,Goto(cenx-conf-{$id},s,1)", $dialplan);
        self::assertStringContainsString('GotoIf($["${CENX_EXTENSION}" = "101"]?moderator)', $dialplan);
        self::assertStringContainsString('GotoIf($["${CENX_PIN}" = "9999"]?moderator)', $dialplan);
        self::assertStringContainsString('GotoIf($["${CENX_PIN}" = "4711"]?user)', $dialplan);
        $bridge = (string) file_get_contents($this->dir . '/asterisk/confbridge.conf');
        self::assertStringContainsString("[cenx-moderator-{$id}]\ntype=user\nadmin=yes\nmarked=yes\n", $bridge);
        self::assertStringContainsString("max_members=10\n", $bridge);

        // PINs stehen nicht im Revisionsprotokoll
        $details = (string) $this->pdo()->query(
            "SELECT details FROM audit_log WHERE action = 'conference_room.create'",
        )->fetchColumn();
        self::assertStringNotContainsString('4711', $details);

        // Als Ziel einer eingehenden Regel; dann nicht löschbar
        $this->pdo()->exec("INSERT INTO trunks (id, name, host) VALUES (9, 'Provider', '192.0.2.9')");
        $this->pdo()->exec(
            "INSERT INTO dids (number, description, trunk_id, destination_type, destination_id) VALUES"
            . " ('+4312345678', 'Konferenz', 9, 'conference', {$id})",
        );
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        $this->post('/conferences/save?id=' . $id, $room);
        $dialplan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("Goto(cenx-conf-{$id},s,1)", $dialplan);
        $this->post('/conferences/delete', ['id' => (string) $id]);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM conference_rooms')->fetchColumn());
    }

    public function testWebclientShowsParkedCallsAndConferences(): void
    {
        $this->pdo()->exec(
            "INSERT INTO parking_lots (id, name, number, slot_start, slot_count) VALUES (5, 'Empfang', '700', '701', 5)",
        );
        $this->pdo()->exec("INSERT INTO conference_rooms (id, name, number, pin) VALUES (6, 'Team', '800', '4711')");
        $this->pdo()->exec(
            "INSERT INTO conference_moderators (room_id, extension_id, position) VALUES (6, {$this->annaExt}, 1)",
        );
        $this->engine->parked = [
            ['lot' => 'cenx-lot-5', 'space' => '701', 'number' => '06641234567', 'name' => 'Kunde',
                'duration' => 12, 'timeout' => 108],
            ['lot' => 'fremd', 'space' => '9', 'number' => '1', 'name' => '', 'duration' => 1, 'timeout' => 1],
        ];
        $this->engine->conferences = ['cenx-room-6' => ['locked' => false, 'participants' => [
            ['channel' => 'PJSIP/102-ghijkl-00000001', 'number' => '102', 'name' => 'Ben Huber',
                'moderator' => false, 'muted' => false, 'duration' => 30],
        ]]];

        $this->webLogin('anna', 'geheim-123');
        $boot = $this->json($this->get('/app/api/bootstrap'));
        self::assertSame('*0', $boot['extension']['park_code']);
        self::assertTrue($boot['extension']['can_park']);
        $parked = $this->json($this->get('/app/api/team'))['parked'];
        self::assertCount(1, $parked);
        self::assertSame(['space' => '701', 'lot' => 'Empfang', 'number' => '06641234567', 'name' => 'Kunde',
            'duration' => 12, 'timeout' => 108], $parked[0]);

        // Anna ist Moderatorin: sieht Teilnehmer, schaltet stumm, lädt ein
        $rooms = $this->json($this->get('/app/api/conferences'))['rooms'];
        self::assertTrue($rooms[0]['moderator']);
        self::assertSame(1, $rooms[0]['count']);
        self::assertSame('102', $rooms[0]['participants'][0]['number']);
        $this->json($this->post('/app/api/conferences/action', [
            'room_id' => '6', 'action' => 'mute', 'channel' => 'PJSIP/102-ghijkl-00000001',
        ]));
        self::assertSame(404, $this->post('/app/api/conferences/action', [
            'room_id' => '6', 'action' => 'kick', 'channel' => 'PJSIP/fremd',
        ])->status);
        self::assertSame(422, $this->post('/app/api/conferences/action', ['room_id' => '6', 'action' => 'boom'])->status);
        $this->json($this->post('/app/api/conferences/invite', ['room_id' => '6', 'number' => '0664 765 4321']));
        self::assertSame(422, $this->post('/app/api/conferences/invite', ['room_id' => '6', 'number' => '1;x'])->status);
        self::assertSame([
            ['action' => 'Confbridge', 'room' => 'cenx-room-6', 'do' => 'mute', 'channel' => 'PJSIP/102-ghijkl-00000001'],
            ['action' => 'Originate', 'channel' => 'Local/06647654321@cenx-forward-101/n', 'context' => 'cenx-conf-6',
                'exten' => 'invited', 'callerid' => '"Team" <800>'],
        ], $this->engine->actions);

        // Ben ist kein Moderator: sieht nur die Anzahl, darf nicht steuern
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY, 'var_dir' => $this->dir . '/var',
                'asterisk' => ['config_dir' => $this->dir . '/asterisk']],
            $this->pdo(),
            $this->session,
            $this->engine,
            new SystemMetrics(),
        );
        $this->webLogin('ben', 'geheim-456');
        $rooms = $this->json($this->get('/app/api/conferences'))['rooms'];
        self::assertFalse($rooms[0]['moderator']);
        self::assertSame(1, $rooms[0]['count']);
        self::assertSame([], $rooms[0]['participants']);
        self::assertSame(403, $this->post('/app/api/conferences/action', ['room_id' => '6', 'action' => 'lock'])->status);
        self::assertSame(403, $this->post('/app/api/conferences/invite', ['room_id' => '6', 'number' => '101'])->status);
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
