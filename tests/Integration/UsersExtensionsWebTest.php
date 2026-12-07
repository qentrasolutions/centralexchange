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
 * Benutzer und Nebenstellen in einer Ansicht: Reiter, Web-Zugang anlegen und
 * ändern, Rechte der Telefonie-Admins, Telefone, Smartphones, Durchwahlen
 * und QR-Code aus der Verwaltung.
 */
final class UsersExtensionsWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private string $dir = '';
    private int $adminId = 0;

    /** @var array<string, string> Pflichtfelder einer Nebenstelle */
    private const EXTENSION = [
        'enabled' => '1', 'outbound_permission' => 'mobile', 'max_contacts' => '3', 'ring_timeout_seconds' => '20',
        'voicemail_enabled' => '1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec("INSERT INTO settings (name, value) VALUES ('fqdn', 'pbx.example.at')"
            . ' ON DUPLICATE KEY UPDATE value = VALUES(value)');
        $users = new UserRepository($this->pdo());
        $this->adminId = $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('tel', 'tel@example.at', 'Tele Admin', 'geheim-789', Role::TelephonyAdmin);

        $this->dir = sys_get_temp_dir() . '/tx9-ue-' . bin2hex(random_bytes(4));
        foreach (['asterisk', 'sounds', 'recordings', 'var'] as $sub) {
            mkdir($this->dir . '/' . $sub, 0777, true);
        }
        $this->session = new ArraySession();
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
            new FakeEngine(),
            new SystemMetrics(),
        );
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testCreatesExtensionWithNewAccountInOneForm(): void
    {
        $this->login('admin', 'geheim-123');
        $form = $this->get('/extensions/edit')->body;
        foreach (['Allgemein', 'Mailbox', 'Weiterleitung', 'Telefone', 'Optionen', 'Rechte'] as $tab) {
            self::assertStringContainsString('>' . $tab . '</a>', $form);
        }
        self::assertStringContainsString('data-form-tabs=', $form);
        self::assertStringContainsString('– neues Konto anlegen –', $form);

        $response = $this->post('/extensions/save', self::EXTENSION + [
            'number' => '120', 'display_name' => 'Gerald Muster', 'email' => 'gerald@example.at',
            'account' => 'new', 'username' => '', 'password' => 'sehr-geheim-1', 'account_active' => '1',
            'role' => 'user', 'department' => 'Technik', 'phone_mobile' => '+43 664 1234567',
        ]);
        self::assertSame(303, $response->status, $response->body);

        $ext = $this->pdo()->query("SELECT * FROM extensions WHERE number = '120'")->fetch();
        self::assertNotNull($ext['user_id']);
        $user = $this->pdo()->query('SELECT * FROM users WHERE id = ' . (int) $ext['user_id'])->fetch();
        self::assertSame('120', $user['username'], 'Benutzername leer = Nummer');
        self::assertSame('gerald@example.at', $user['email']);
        self::assertSame('Gerald Muster', $user['display_name']);
        self::assertSame(['Gerald', 'Muster'], [$user['first_name'], $user['last_name']]);
        self::assertSame('Technik', $user['department']);
        self::assertSame('+43 664 1234567', $user['phone_mobile']);
        self::assertNotNull((new UserRepository($this->pdo()))->findActiveByLogin('120'));
        self::assertTrue(password_verify('sehr-geheim-1', (string) $user['password_hash']));

        // Bearbeiten: Kopf mit Nummer und Name, Kontodaten im Formular, Passwort leer = unverändert
        $edit = $this->get('/extensions/edit?id=' . (int) $ext['id'])->body;
        self::assertStringContainsString('120 Gerald Muster', $edit);
        self::assertStringContainsString('value="Technik"', $edit);
        self::assertStringNotContainsString('sehr-geheim-1', $edit);

        $response = $this->post('/extensions/save', self::EXTENSION + [
            'id' => (string) $ext['id'], 'number' => '120', 'display_name' => 'Gerald Muster-Neu',
            'email' => 'gerald@example.at', 'account' => (string) $ext['user_id'], 'username' => 'gerald',
            'password' => '', 'account_active' => '1', 'role' => 'supervisor', 'can_edit_phonebook' => '1',
            'department' => 'Vertrieb',
        ]);
        self::assertSame(303, $response->status, $response->body);
        $user = $this->pdo()->query('SELECT * FROM users WHERE id = ' . (int) $ext['user_id'])->fetch();
        self::assertSame('gerald', $user['username']);
        self::assertSame('supervisor', $user['role']);
        self::assertSame(1, (int) $user['can_edit_phonebook']);
        self::assertSame('Gerald Muster-Neu', $user['display_name']);
        self::assertSame('Vertrieb', $user['department']);
        self::assertTrue(password_verify('sehr-geheim-1', (string) $user['password_hash']));

        // Liste zeigt den Web-Zugang, Anmeldekonten verweisen zurück
        self::assertStringContainsString('gerald', $this->get('/extensions')->body);
        self::assertStringContainsString('/extensions/edit?id=' . (int) $ext['id'], $this->get('/users')->body);

        // Web-Zugang lösen: Nebenstelle bleibt, Konto bleibt unter Anmeldekonten
        $response = $this->post('/extensions/save', self::EXTENSION + [
            'id' => (string) $ext['id'], 'number' => '120', 'display_name' => 'Gerald Muster-Neu', 'account' => '',
        ]);
        self::assertSame(303, $response->status, $response->body);
        self::assertNull($this->pdo()->query('SELECT user_id FROM extensions WHERE id = ' . (int) $ext['id'])->fetchColumn());
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM users WHERE username = 'gerald'")->fetchColumn());
    }

    public function testAccountValidation(): void
    {
        $this->login('admin', 'geheim-123');
        $base = self::EXTENSION + ['number' => '121', 'display_name' => 'Test', 'account' => 'new', 'role' => 'user'];

        $noMail = $this->post('/extensions/save', $base + ['password' => 'sehr-geheim-1']);
        self::assertSame(422, $noMail->status);
        self::assertStringContainsString('E-Mail-Adresse nötig', $noMail->body);

        $weak = $this->post('/extensions/save', $base + ['email' => 't@example.at', 'password' => 'kurz']);
        self::assertSame(422, $weak->status);

        $taken = $this->post('/extensions/save', $base + ['email' => 'admin@example.at', 'password' => 'sehr-geheim-1']);
        self::assertSame(422, $taken->status);
        self::assertStringContainsString('gehört schon zu einem anderen Konto', $taken->body);

        $name = $this->post('/extensions/save', $base + [
            'email' => 't@example.at', 'password' => 'sehr-geheim-1', 'username' => 'admin',
        ]);
        self::assertSame(422, $name->status);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM extensions WHERE number = '121'")->fetchColumn());

        // Eigenes Konto nicht herabstufen, auch nicht über die Nebenstelle
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret)"
            . " VALUES ('100', 'Anna Admin', {$this->adminId}, '100-x', 's')");
        $ext = (int) $this->pdo()->lastInsertId();
        $self = $this->post('/extensions/save', self::EXTENSION + [
            'id' => (string) $ext, 'number' => '100', 'display_name' => 'Anna Admin', 'email' => 'admin@example.at',
            'account' => (string) $this->adminId, 'account_active' => '1', 'role' => 'user',
        ]);
        self::assertSame(422, $self->status);
        self::assertSame('system_admin', $this->pdo()->query("SELECT role FROM users WHERE id = {$this->adminId}")->fetchColumn());
    }

    public function testTelephonyAdminSeesAccountButCannotChangeIt(): void
    {
        $users = new UserRepository($this->pdo());
        $maria = $users->create('maria', 'maria@example.at', 'Maria', 'geheim-321', Role::User);
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret)"
            . " VALUES ('130', 'Maria', {$maria}, '130-x', 's')");
        $ext = (int) $this->pdo()->lastInsertId();

        $this->login('tel', 'geheim-789');
        $form = $this->get('/extensions/edit?id=' . $ext)->body;
        self::assertStringContainsString('Konten ändern nur Systemadministratoren.', $form);
        self::assertStringContainsString('<fieldset class="form-section" disabled>', $form);

        // Gesperrte Abschnitte werden nicht abgeschickt; selbst wenn doch, bleibt das Konto unverändert
        $response = $this->post('/extensions/save', self::EXTENSION + [
            'id' => (string) $ext, 'number' => '130', 'display_name' => 'Maria Neu', 'email' => 'maria@example.at',
            'account' => '', 'role' => 'system_admin', 'username' => 'boss', 'password' => 'sehr-geheim-1',
        ]);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame($maria, (int) $this->pdo()->query("SELECT user_id FROM extensions WHERE id = {$ext}")->fetchColumn());
        $user = $this->pdo()->query("SELECT username, role FROM users WHERE id = {$maria}")->fetch();
        self::assertSame(['username' => 'maria', 'role' => 'user'], $user);
        self::assertSame('Maria Neu', $this->pdo()->query("SELECT display_name FROM extensions WHERE id = {$ext}")->fetchColumn());

        $new = $this->post('/extensions/save', self::EXTENSION + [
            'number' => '131', 'display_name' => 'Neu', 'email' => 'neu@example.at', 'account' => 'new',
            'password' => 'sehr-geheim-1',
        ]);
        self::assertSame(422, $new->status);
    }

    public function testShowsPhonesSmartphonesAndDirectNumbers(): void
    {
        $users = new UserRepository($this->pdo());
        $maria = $users->create('maria', 'maria@example.at', 'Maria', 'geheim-321', Role::User);
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret)"
            . " VALUES ('130', 'Maria', {$maria}, '130-x', 's')");
        $ext = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO phones (mac, vendor, model, label, extension_id, last_provisioned_at, last_provisioned_ip)"
            . " VALUES ('805ec0112233', 'yealink', 'T54W', 'Empfang', {$ext}, '2026-12-01 08:00:00', '192.0.2.10')");
        $this->pdo()->exec("INSERT INTO mobile_devices (user_id, extension_id, label, sip_secret, enrolled_at, user_agent)"
            . " VALUES ({$maria}, {$ext}, 'Pixel 8', 's', '2026-12-02 09:00:00', 'Linphone/5.2')");
        $this->pdo()->exec("INSERT INTO trunks (name, host) VALUES ('Provider', 'sip.example.at')");
        $trunk = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO dids (number, trunk_id, destination_type, destination_id, description)"
            . " VALUES ('+4312345130', {$trunk}, 'extension', {$ext}, 'Maria direkt')");
        $this->pdo()->exec("INSERT INTO dids (number, block_digits, trunk_id, destination_type)"
            . " VALUES ('+43987654', 3, {$trunk}, 'hangup')");

        $this->login('admin', 'geheim-123');
        $form = $this->get('/extensions/edit?id=' . $ext)->body;
        self::assertStringContainsString('80:5E:C0:11:22:33', strtoupper($form));
        self::assertStringContainsString('T54W', $form);
        self::assertStringContainsString('192.0.2.10', $form);
        self::assertStringContainsString('Pixel 8', $form);
        self::assertStringContainsString('Linphone/5.2', $form);
        self::assertStringContainsString('+4312345130', $form);
        self::assertStringContainsString('+43987654130', $form, 'Durchwahlblock: Stammnummer + Nebenstelle');
        self::assertStringContainsString('/phones/edit?extension_id=' . $ext, $form);

        $list = $this->get('/extensions')->body;
        self::assertStringContainsString('1 Tischtelefon(e), 1 Smartphone(s)', $list);

        // Telefon hinzufügen: Nebenstelle vorausgewählt
        $phoneForm = $this->get('/phones/edit?extension_id=' . $ext)->body;
        self::assertMatchesRegularExpression('/<option value="' . $ext . '" selected>/', $phoneForm);
    }

    public function testAdminCreatesQrCodeForUsersSmartphone(): void
    {
        $users = new UserRepository($this->pdo());
        $maria = $users->create('maria', 'maria@example.at', 'Maria', 'geheim-321', Role::User);
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret)"
            . " VALUES ('130', 'Maria', {$maria}, '130-x', 's')");
        $ext = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, sip_username, sip_secret)"
            . " VALUES ('131', 'Lager', '131-x', 's')");
        $lager = (int) $this->pdo()->lastInsertId();

        $this->login('tel', 'geheim-789');
        self::assertStringContainsString('data-mobile-qr-create="' . $ext . '"', $this->get('/extensions/edit?id=' . $ext)->body);
        $response = $this->post('/extensions/mobile-qr', ['id' => (string) $ext, 'label' => 'iPhone Maria']);
        self::assertSame(200, $response->status, $response->body);
        $data = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('<svg', $data['qr_svg']);
        $device = $this->pdo()->query("SELECT user_id, extension_id, label FROM mobile_devices")->fetch();
        self::assertSame([$maria, $ext, 'iPhone Maria'], [(int) $device['user_id'], (int) $device['extension_id'], $device['label']]);

        self::assertSame(422, $this->post('/extensions/mobile-qr', ['id' => (string) $lager])->status, 'ohne Web-Zugang');
    }

    private function login(string $login, string $password): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $login,
            'password' => $password,
        ]));
        self::assertSame(303, $response->status, $response->body);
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
            ['_csrf' => (new Csrf($this->session))->token()] + $data,
            ['HTTP_HOST' => 'pbx.example.at'],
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
