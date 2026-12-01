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
 * Einstellungen > Funktionscodes und Fußzeile.
 */
final class FeatureCodesWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;
    private string $asteriskDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'feature\\_code\\_%' OR name = 'asterisk_config_hash'");
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('technik', 'technik@example.at', 'Tom Technik', 'geheim-123', Role::TelephonyAdmin);

        $this->asteriskDir = sys_get_temp_dir() . '/cenx-fc-' . bin2hex(random_bytes(4));
        mkdir($this->asteriskDir, 0777, true);
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY, 'asterisk' => ['config_dir' => $this->asteriskDir]],
            $this->pdo(),
            $this->session,
            new FakeEngine(),
            new SystemMetrics(),
            system: new FakeSystemRunner(),
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->asteriskDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->asteriskDir);
        $this->pdo()->exec("DELETE FROM settings WHERE name LIKE 'feature\\_code\\_%'");
        parent::tearDown();
    }

    public function testPageListsDefaultCodesAndFooter(): void
    {
        $this->login();
        $response = $this->get('/settings/feature-codes');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Eigene Mailbox abhören', $response->body);
        self::assertStringContainsString('name="code_voicemail" value="*97"', $response->body);
        self::assertStringContainsString('name="code_prompt_record" value="*77"', $response->body);
        self::assertStringContainsString('href="/settings/feature-codes" aria-current="page"', $response->body);
        self::assertStringContainsString('Entwickelt von Qentra Solutions', $response->body);
    }

    public function testSavingChangesDialplanAndOtherPages(): void
    {
        $this->login();
        $response = $this->post('/settings/feature-codes', ['code_voicemail' => '*50', 'code_prompt_record' => '*66']);

        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/settings/feature-codes?saved=1', $response->header('Location'));
        $stmt = $this->pdo()->query("SELECT value FROM settings WHERE name = 'feature_code_voicemail'");
        self::assertSame('*50', $stmt->fetchColumn());
        $plan = (string) file_get_contents($this->asteriskDir . '/extensions.conf');
        self::assertStringContainsString('exten => *50,1,GotoIf', $plan);
        self::assertStringContainsString('exten => *66,1,Set(CENX_PROMPT_TARGET=0)', $plan);
        self::assertStringNotContainsString('exten => *97,', $plan);

        $page = $this->kernel->handle(
            new Request('GET', '/settings/feature-codes', ['saved' => '1'], [], ['REMOTE_ADDR' => '127.0.0.1']),
        );
        self::assertStringContainsString('name="code_voicemail" value="*50"', $page->body);
        self::assertStringContainsString('Gespeichert.', $page->body);
        self::assertStringContainsString('*66', $this->get('/prompts')->body);

        $audit = $this->pdo()->query("SELECT details FROM audit_log WHERE action = 'settings.feature_codes'")->fetchColumn();
        self::assertStringContainsString('*50', (string) $audit);

        $reset = $this->post('/settings/feature-codes', ['reset' => '1']);
        self::assertSame('/settings/feature-codes?saved=defaults', $reset->header('Location'));
        self::assertStringContainsString('exten => *97,', (string) file_get_contents($this->asteriskDir . '/extensions.conf'));
    }

    public function testConflictingCodesAreRejected(): void
    {
        $this->login();
        $response = $this->post('/settings/feature-codes', ['code_pickup' => '*7']);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('ist der Anfang von', $response->body);
        self::assertStringContainsString('name="code_pickup" value="*7"', $response->body);
        self::assertFalse(
            $this->pdo()->query("SELECT value FROM settings WHERE name = 'feature_code_pickup'")->fetchColumn(),
        );
    }

    public function testOnlySystemAdminsMaySave(): void
    {
        $this->login('technik');
        $page = $this->get('/settings/feature-codes');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('<fieldset disabled>', $page->body);

        self::assertSame(403, $this->post('/settings/feature-codes', ['code_voicemail' => '*50'])->status);
    }

    public function testYealinkGetsConfiguredPickupCodes(): void
    {
        $config = new \Cenx\Provisioning\PhoneConfig(
            '001565000001',
            'pbx',
            'udp',
            '100',
            'A',
            'u',
            's',
            [],
            'https://x/',
            'pbx',
            '*50',
            '#8',
            '#9',
        );
        self::assertStringContainsString('features.pickup.group_pickup_code = #8', $config->yealink());
        self::assertStringContainsString('features.pickup.direct_pickup_code = #9', $config->yealink());
    }

    public function testLoginPageHasFooter(): void
    {
        self::assertStringContainsString('Entwickelt von Qentra Solutions', $this->get('/login')->body);
    }

    private function login(string $user = 'admin'): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $user,
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path, [], [], ['REMOTE_ADDR' => '127.0.0.1']));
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
            $data + ['_csrf' => (new Csrf($this->session))->token()],
            ['REMOTE_ADDR' => '127.0.0.1'],
        ));
    }
}
