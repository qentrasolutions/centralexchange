<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Integration;

use CentralExchange\Auth\Role;
use CentralExchange\Auth\UserRepository;
use CentralExchange\Dashboard\SystemMetrics;
use CentralExchange\Http\ArraySession;
use CentralExchange\Http\Csrf;
use CentralExchange\Http\Request;
use CentralExchange\Http\Response;
use CentralExchange\Kernel;
use CentralExchange\Security\Totp;

/**
 * Zwei-Faktor-Anmeldung von außen betrachtet: Einrichten, Anmelden,
 * Wiederherstellungscode, Abschalten, globaler Schalter.
 */
final class TwoFactorWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('tech', 'tech@example.at', 'Tom Technik', 'geheim-456', Role::TelephonyAdmin);
        $this->newBrowser();
    }

    public function testRequiredModeForcesEnrollmentBeforeAnythingElse(): void
    {
        $this->passwordLogin('admin', 'geheim-123');

        $dashboard = $this->get('/');
        self::assertSame(303, $dashboard->status);
        self::assertSame('/account', $dashboard->header('Location'));

        $account = $this->get('/account');
        self::assertSame(200, $account->status);
        self::assertStringContainsString('<svg', $account->body, 'QR-Code eingebettet');
        self::assertStringContainsString('vorgeschrieben', $account->body);
    }

    public function testEnrollThenLoginWithCodeAndRecoveryCode(): void
    {
        $this->passwordLogin('admin', 'geheim-123');
        $recoveryCodes = $this->enroll();
        self::assertCount(10, $recoveryCodes);
        self::assertSame(200, $this->get('/')->status, 'nach Einrichtung freigeschaltet');

        // Abmelden, neu anmelden: jetzt mit zweitem Schritt
        $this->post('/logout');
        $this->newBrowser();
        $step1 = $this->passwordLogin('admin', 'geheim-123');
        self::assertSame('/login/two-factor', $step1->header('Location'));
        self::assertSame(303, $this->get('/')->status, 'ohne Code nicht angemeldet');

        self::assertSame(401, $this->post('/login/two-factor', ['code' => '000000'])->status);

        $ok = $this->post('/login/two-factor', ['code' => $this->currentCode('admin', next: true)]);
        self::assertSame('/', $ok->header('Location'));
        self::assertSame(200, $this->get('/')->status);

        // Wiederherstellungscode funktioniert genau einmal
        $this->newBrowser();
        $this->passwordLogin('admin', 'geheim-123');
        $recovery = $this->post('/login/two-factor', ['code' => strtoupper($recoveryCodes[0])]);
        self::assertSame('/', $recovery->header('Location'));
        $this->newBrowser();
        $this->passwordLogin('admin', 'geheim-123');
        self::assertSame(401, $this->post('/login/two-factor', ['code' => $recoveryCodes[0]])->status);

        $actions = $this->pdo()->query('SELECT action FROM audit_log')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertContains('two_factor.enabled', $actions);
        self::assertContains('login.success_2fa', $actions);
        self::assertContains('login.success_recovery_code', $actions);
        self::assertContains('login.2fa_failed', $actions);
    }

    public function testSecondStepExpiresWithoutPasswordStep(): void
    {
        $this->get('/login');
        self::assertSame(303, $this->get('/login/two-factor')->status);
        self::assertSame(401, $this->post('/login/two-factor', ['code' => '123456'])->status);
    }

    public function testAdminCannotDisableWhileRequiredButCanInOptionalMode(): void
    {
        $this->passwordLogin('admin', 'geheim-123');
        $this->enroll();

        self::assertSame(403, $this->post('/account/two-factor/disable', ['password' => 'geheim-123'])->status);

        $this->setMode('optional');
        self::assertSame(422, $this->post('/account/two-factor/disable', ['password' => 'falsch'])->status);
        self::assertSame(303, $this->post('/account/two-factor/disable', ['password' => 'geheim-123'])->status);
        self::assertSame(
            0,
            (int) $this->pdo()->query("SELECT totp_enabled FROM users WHERE username = 'admin'")->fetchColumn(),
        );
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM user_recovery_codes')->fetchColumn());
    }

    public function testGlobalSwitchOffSkipsSecondStep(): void
    {
        $this->passwordLogin('admin', 'geheim-123');
        $this->enroll();
        $this->post('/settings/security', ['two_factor_mode' => 'disabled']);
        self::assertSame('disabled', $this->mode());

        $this->newBrowser();
        $response = $this->passwordLogin('admin', 'geheim-123');
        self::assertSame('/', $response->header('Location'), 'kein zweiter Schritt, wenn global aus');
    }

    public function testOnlySystemAdminMayChangeMode(): void
    {
        $this->setMode('optional');
        $this->passwordLogin('tech', 'geheim-456');

        self::assertSame(403, $this->post('/settings/security', ['two_factor_mode' => 'disabled'])->status);
        self::assertSame('optional', $this->mode());
        self::assertStringContainsString('Nur Systemadministratoren', $this->get('/settings')->body);
    }

    public function testTotpSecretIsStoredEncrypted(): void
    {
        $this->passwordLogin('admin', 'geheim-123');
        $secret = (string) $this->session->get('totp_enrollment_secret', '');
        if ($secret === '') {
            $this->get('/account');
            $secret = (string) $this->session->get('totp_enrollment_secret');
        }
        $this->enroll();

        $stored = (string) $this->pdo()->query("SELECT totp_secret FROM users WHERE username = 'admin'")->fetchColumn();
        self::assertStringNotContainsString($secret, $stored);
    }

    /**
     * @return list<string>
     */
    private function enroll(): array
    {
        $this->get('/account');
        $secret = (string) $this->session->get('totp_enrollment_secret');
        self::assertNotSame('', $secret);

        $response = $this->post('/account/two-factor/enable', ['code' => Totp::code($secret, Totp::timestep(time()))]);
        self::assertSame(303, $response->status, $response->body);

        $page = $this->get('/account')->body;
        preg_match_all('/<code>([a-z2-7]{4}-[a-z2-7]{4})<\/code>/', $page, $m);

        return $m[1];
    }

    /** Nächster gültiger Code; der aktuelle wurde beim Einrichten schon verbraucht. */
    private function currentCode(string $username, bool $next = false): string
    {
        $stmt = $this->pdo()->prepare('SELECT totp_secret FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $box = new \CentralExchange\Security\SecretBox(self::APP_KEY);
        $secret = $box->decrypt((string) $stmt->fetchColumn());

        return Totp::code($secret, Totp::timestep(time()) + ($next ? 1 : 0));
    }

    private function passwordLogin(string $login, string $password): Response
    {
        $this->get('/login');
        $response = $this->post('/login', ['login' => $login, 'password' => $password]);
        self::assertSame(303, $response->status, $response->body);

        return $response;
    }

    private function newBrowser(): void
    {
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            ['app_key' => self::APP_KEY],
            $this->pdo(),
            $this->session,
            metrics: new SystemMetrics(),
        );
    }

    private function setMode(string $mode): void
    {
        $this->pdo()->prepare("UPDATE settings SET value = ? WHERE name = 'two_factor_mode'")->execute([$mode]);
    }

    private function mode(): string
    {
        return (string) $this->pdo()->query("SELECT value FROM settings WHERE name = 'two_factor_mode'")->fetchColumn();
    }

    private function get(string $path): Response
    {
        return $this->kernel->handle(new Request('GET', $path));
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data = []): Response
    {
        $data['_csrf'] = (new Csrf($this->session))->token();

        return $this->kernel->handle(new Request('POST', $path, [], $data));
    }
}
