<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserProfile;
use Cenx\Auth\UserRepository;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;

/**
 * Ansagen-Bibliothek (Aufnahme im Browser und per Telefon, Verwendung in
 * Regeln, Klingelgruppen und Warteschlangen) und Benutzerkonten mit Profil.
 */
final class PromptsAndUsersWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private string $dir = '';
    private int $adminId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("DELETE FROM settings WHERE name = 'asterisk_config_hash'");
        $this->adminId = (new UserRepository($this->pdo()))
            ->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);

        $this->dir = sys_get_temp_dir() . '/cenx-pu-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'inbox'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'asterisk' => [
                    'config_dir' => $this->dir . '/asterisk',
                    'sounds_dir' => $this->dir . '/sounds',
                    'recordings_dir' => $this->dir . '/recordings',
                    'prompt_inbox_dir' => $this->dir . '/inbox',
                ],
                'tls_dir' => $this->dir,
            ],
            $this->pdo(),
            $this->session,
            new FakeEngine(),
            new SystemMetrics(),
        );
        $this->login();
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    /** WAV, 8 kHz, 16 bit, mono, wie Asterisk und der Browser sie schreiben */
    private static function wav(float $seconds = 1.0): string
    {
        $samples = (int) (8000 * $seconds);
        $data = '';
        for ($i = 0; $i < $samples; $i++) {
            $data .= pack('v', (int) (sin($i / 8) * 8000) & 0xFFFF);
        }

        return 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVE'
            . 'fmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('V', strlen($data)) . $data;
    }

    private function upload(string $field, string $name, string $content): array
    {
        $tmp = $this->dir . '/upload-' . bin2hex(random_bytes(4));
        file_put_contents($tmp, $content);

        return [$field => ['name' => $name, 'tmp_name' => $tmp, 'size' => strlen($content), 'error' => UPLOAD_ERR_OK]];
    }

    private function createPrompt(string $name): int
    {
        $response = $this->post('/prompts/save', [
            'name' => $name, 'kind' => 'prompt', 'description' => 'Test', 'recorded' => 'browser',
        ], $this->upload('audio', 'aufnahme.wav', self::wav()));
        self::assertSame(303, $response->status, $response->body);
        $stmt = $this->pdo()->prepare('SELECT id FROM prompts WHERE name = ?');
        $stmt->execute([$name]);

        return (int) $stmt->fetchColumn();
    }

    public function testBrowserRecordingIsStoredAndExplained(): void
    {
        $id = $this->createPrompt('Begrüßung');
        $row = $this->pdo()->query("SELECT source, sample_rate, description FROM prompts WHERE id = {$id}")->fetch();
        self::assertSame(['source' => 'browser', 'sample_rate' => 8000, 'description' => 'Test'], [
            'source' => $row['source'], 'sample_rate' => (int) $row['sample_rate'], 'description' => $row['description'],
        ]);
        self::assertFileExists($this->dir . "/sounds/prompt-{$id}.wav");

        $list = $this->get('/prompts')->body;
        self::assertStringContainsString('Browser-Aufnahme', $list);
        self::assertStringContainsString('*77', $list);
        self::assertStringContainsString('data-recorder', $this->get('/prompts/edit')->body);
    }

    public function testPhoneRecordingCreatesAndReplacesPrompts(): void
    {
        $id = $this->createPrompt('Nachtansage');
        $before = $this->pdo()->query("SELECT audio_hash FROM prompts WHERE id = {$id}")->fetchColumn();

        file_put_contents($this->dir . '/inbox/0-101-1764600000.wav', self::wav(2));
        file_put_contents($this->dir . "/inbox/{$id}-101-1764600100.wav", self::wav(3));
        file_put_contents($this->dir . '/inbox/0-101-1764600200.part.wav', self::wav());  // läuft noch

        self::assertStringContainsString('Neue Telefonaufnahmen', $this->get('/prompts')->body);
        $response = $this->post('/prompts/import', []);
        self::assertSame(303, $response->status, $response->body);

        $new = $this->pdo()->query("SELECT name, source, duration_ms FROM prompts WHERE source = 'phone' AND id <> {$id}")
            ->fetch();
        self::assertStringStartsWith('Telefonaufnahme 101', $new['name']);
        self::assertSame(2000, (int) $new['duration_ms']);
        $replaced = $this->pdo()->query("SELECT audio_hash, source, duration_ms FROM prompts WHERE id = {$id}")->fetch();
        self::assertNotSame($before, $replaced['audio_hash']);
        self::assertSame('phone', $replaced['source']);
        self::assertSame(3000, (int) $replaced['duration_ms']);

        self::assertSame(['0-101-1764600200.part.wav'], array_values(array_diff(scandir($this->dir . '/inbox'), ['.', '..'])));
        self::assertGreaterThan(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM audit_log WHERE action = 'prompt.phone_import'")
            ->fetchColumn());
    }

    public function testPromptsCanBeUsedEverywhereAndAreProtectedFromDeletion(): void
    {
        $greeting = $this->createPrompt('Begrüßung');
        $night = $this->createPrompt('Geschlossen');
        $this->pdo()->exec("INSERT INTO trunks (name, host) VALUES ('Provider', 'sip.example.at')");
        $trunk = (int) $this->pdo()->lastInsertId();
        $this->post('/extensions/save', [
            'number' => '101', 'display_name' => 'Empfang', 'enabled' => '1', 'outbound_permission' => 'mobile',
            'max_contacts' => '3', 'ring_timeout_seconds' => '20', 'may_record_prompts' => '1',
        ]);
        $ext = (int) $this->pdo()->query("SELECT id FROM extensions WHERE number = '101'")->fetchColumn();
        self::assertSame(1, (int) $this->pdo()->query("SELECT may_record_prompts FROM extensions WHERE id = {$ext}")->fetchColumn());

        $response = $this->post('/inbound-rules/save', [
            'number' => '+4312345678', 'trunk_id' => (string) $trunk, 'enabled' => '1',
            'greeting_prompt_id' => (string) $greeting, 'destination' => 'extension:' . $ext,
            'closed_prompt_id' => (string) $night, 'closed' => 'prompt:' . $night,
        ]);
        self::assertSame(303, $response->status, $response->body);
        $response = $this->post('/ring-groups/save', [
            'name' => 'Zentrale', 'number' => '600', 'strategy' => 'ringall', 'ring_seconds' => '20',
            'announce_prompt_id' => (string) $greeting,
            'members_on' => [(string) $ext], 'members_pos' => [(string) $ext => '1'], 'fallback' => 'hangup:',
        ]);
        self::assertSame(303, $response->status, $response->body);
        $response = $this->post('/queues/save', [
            'name' => 'Support', 'number' => '700', 'strategy' => 'rrmemory', 'agent_ring_seconds' => '15',
            'wrapup_seconds' => '10', 'join_prompt_id' => (string) $greeting, 'periodic_prompt_id' => (string) $night,
            'periodic_seconds' => '45', 'announce_frequency' => '60', 'max_wait_seconds' => '300',
            'fallback' => 'prompt:' . $night,
        ]);
        self::assertSame(303, $response->status, $response->body);

        $plan = (string) file_get_contents($this->dir . '/asterisk/extensions.conf');
        self::assertStringContainsString("Playback({$this->dir}/sounds/prompt-{$greeting})", $plan);
        self::assertStringContainsString("Playback({$this->dir}/sounds/prompt-{$night})", $plan);
        self::assertStringContainsString('[cenx-promptrec]', $plan);
        self::assertStringContainsString('set_var=CENX_PROMPTREC=1', (string) file_get_contents($this->dir . '/asterisk/pjsip.conf'));
        self::assertStringContainsString("periodic-announce={$this->dir}/sounds/prompt-{$night}", (string) file_get_contents($this->dir . '/asterisk/queues.conf'));

        $this->post('/prompts/delete', ['id' => (string) $night]);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM prompts WHERE id = {$night}")->fetchColumn());
        self::assertStringContainsString('Wird noch verwendet', $this->get('/prompts')->body);
    }

    public function testDefaultHoldMusicIsUsedForPhonesAndQueuesAndProtected(): void
    {
        $response = $this->post('/prompts/save', [
            'name' => 'Firmenmusik', 'kind' => 'moh', 'description' => 'Test',
        ], $this->upload('audio', 'musik.wav', self::wav()));
        self::assertSame(303, $response->status, $response->body);
        $moh = (int) $this->pdo()->query("SELECT id FROM prompts WHERE name = 'Firmenmusik'")->fetchColumn();
        $this->post('/extensions/save', [
            'number' => '101', 'display_name' => 'Empfang', 'enabled' => '1', 'outbound_permission' => 'mobile',
            'max_contacts' => '3', 'ring_timeout_seconds' => '20',
        ]);
        self::assertStringContainsString('Standard-Wartemusik', $this->get('/prompts')->body);

        $response = $this->post('/prompts/default-moh', ['default_moh' => (string) $moh]);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame(
            (string) $moh,
            $this->pdo()->query("SELECT value FROM settings WHERE name = 'default_moh_id'")->fetchColumn(),
        );
        self::assertStringContainsString(
            "moh_suggest=cenx-moh-{$moh}",
            (string) file_get_contents($this->dir . '/asterisk/pjsip.conf'),
        );

        $this->post('/prompts/delete', ['id' => (string) $moh]);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM prompts WHERE id = {$moh}")->fetchColumn());

        // Unbekannte Werte setzen auf die mitgelieferte Musik zurück
        $this->post('/prompts/default-moh', ['default_moh' => '999999']);
        self::assertSame('', $this->pdo()->query("SELECT value FROM settings WHERE name = 'default_moh_id'")->fetchColumn());
        self::assertStringNotContainsString(
            'moh_suggest',
            (string) file_get_contents($this->dir . '/asterisk/pjsip.conf'),
        );
    }

    public function testUserWithProfilePictureCompanyDataAndExtension(): void
    {
        $this->post('/extensions/save', [
            'number' => '102', 'display_name' => 'Max', 'enabled' => '1', 'outbound_permission' => 'mobile',
            'max_contacts' => '3', 'ring_timeout_seconds' => '20',
        ]);
        $ext = (int) $this->pdo()->query("SELECT id FROM extensions WHERE number = '102'")->fetchColumn();

        $image = imagecreatetruecolor(400, 300);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        $response = $this->post('/users/save', [
            'username' => 'max.muster', 'display_name' => 'Max', 'email' => 'max@example.at', 'role' => 'user',
            'password' => 'sehr-geheim-1', 'extension_id' => (string) $ext, 'is_active' => '1',
            'first_name' => 'Max', 'last_name' => 'Muster', 'company' => 'Muster GmbH', 'department' => 'Vertrieb',
            'position' => 'Teamleitung', 'location' => 'Wien', 'phone_business' => '+43 1 2345678-102',
            'phone_mobile' => '0664 1234567',
        ], $this->upload('avatar', 'foto.png', $png));
        self::assertSame(303, $response->status, $response->body);

        $id = (int) $this->pdo()->query("SELECT id FROM users WHERE username = 'max.muster'")->fetchColumn();
        $profile = UserProfile::find($this->pdo(), $id);
        self::assertNotNull($profile);
        self::assertSame('Max Muster', $profile->name());
        self::assertSame('Vertrieb', $profile->fields['department']);
        self::assertSame('102', $profile->extension);
        self::assertNotNull($profile->avatarUrl());
        self::assertArrayNotHasKey('password_hash', $profile->toArray());

        $avatar = $this->get('/users/avatar?id=' . $id);
        self::assertSame(200, $avatar->status);
        self::assertSame('image/jpeg', $avatar->header('Content-Type'));
        $size = getimagesizefromstring($avatar->body);
        self::assertSame([256, 256], [$size[0], $size[1]]);

        $list = $this->get('/users')->body;
        self::assertStringContainsString('Max Muster', $list);
        self::assertStringContainsString('Vertrieb', $list);
        self::assertStringContainsString('/users/avatar?id=' . $id, $this->get('/users/edit?id=' . $id)->body);

        // Neues Konto kann sich mit dem Passwort anmelden (Rolle user: nicht ins Admin-Webinterface)
        self::assertNotNull((new UserRepository($this->pdo()))->findActiveByLogin('max.muster'));
        $audit = (string) $this->pdo()->query("SELECT details FROM audit_log WHERE action = 'user.create'")->fetchColumn();
        self::assertStringNotContainsString('password', $audit);

        // Bild entfernen, Passwort leer = unverändert, Nebenstelle lösen
        $hash = $this->pdo()->query("SELECT password_hash FROM users WHERE id = {$id}")->fetchColumn();
        $response = $this->post('/users/save', [
            'id' => (string) $id, 'username' => 'max.muster', 'email' => 'max@example.at', 'role' => 'user',
            'password' => '', 'extension_id' => '', 'is_active' => '1', 'avatar_remove' => '1',
        ]);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame($hash, $this->pdo()->query("SELECT password_hash FROM users WHERE id = {$id}")->fetchColumn());
        self::assertNull($this->pdo()->query("SELECT avatar FROM users WHERE id = {$id}")->fetchColumn());
        self::assertNull($this->pdo()->query("SELECT user_id FROM extensions WHERE id = {$ext}")->fetchColumn());
    }

    public function testUserValidationAndLastAdminProtection(): void
    {
        $weak = $this->post('/users/save', [
            'username' => 'kurz', 'email' => 'k@example.at', 'role' => 'user', 'password' => 'abc', 'is_active' => '1',
        ]);
        self::assertSame(422, $weak->status);

        $svg = $this->post('/users/save', [
            'username' => 'bild', 'email' => 'b@example.at', 'role' => 'user', 'password' => 'lang-genug-123',
            'is_active' => '1',
        ], $this->upload('avatar', 'x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));
        self::assertSame(422, $svg->status);

        $self = $this->post('/users/save', [
            'id' => (string) $this->adminId, 'username' => 'admin', 'email' => 'admin@example.at', 'role' => 'user',
            'is_active' => '1',
        ]);
        self::assertSame(422, $self->status);
        $this->post('/users/delete', ['id' => (string) $this->adminId]);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM users WHERE id = {$this->adminId}")->fetchColumn());
    }

    public function testTelephonyAdminMayViewButNotChangeUsers(): void
    {
        (new UserRepository($this->pdo()))
            ->create('tel', 'tel@example.at', 'Tel', 'geheim-456', Role::TelephonyAdmin);
        $this->session = new ArraySession();
        $kernel = new Kernel(['app_key' => self::APP_KEY], $this->pdo(), $this->session, new FakeEngine(), new SystemMetrics());
        $kernel->handle(new Request('GET', '/login'));
        $kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(), 'login' => 'tel', 'password' => 'geheim-456',
        ]));
        self::assertSame(200, $kernel->handle(new Request('GET', '/users'))->status);
        $response = $kernel->handle(new Request('POST', '/users/save', [], [
            '_csrf' => (new Csrf($this->session))->token(), 'username' => 'neu', 'email' => 'neu@example.at',
            'role' => 'system_admin', 'password' => 'lang-genug-123', 'is_active' => '1',
        ]));
        self::assertSame(403, $response->status);
    }

    private function login(): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => 'admin',
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $files
     */
    private function post(string $path, array $data, array $files = []): Response
    {
        return $this->kernel->handle(
            new Request('POST', $path, [], $data + ['_csrf' => (new Csrf($this->session))->token()], [], $files),
        );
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
