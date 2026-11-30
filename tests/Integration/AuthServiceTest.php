<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Integration;

use CentralExchange\Audit\AuditLogger;
use CentralExchange\Auth\AuthService;
use CentralExchange\Auth\LoginResult;
use CentralExchange\Auth\LoginThrottle;
use CentralExchange\Auth\Role;
use CentralExchange\Auth\TwoFactorService;
use CentralExchange\Auth\UserRepository;
use CentralExchange\Http\ArraySession;
use CentralExchange\Security\SecretBox;
use CentralExchange\Settings\SettingsRepository;

final class AuthServiceTest extends DatabaseTestCase
{
    private ArraySession $session;
    private AuthService $auth;
    private UserRepository $users;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = new ArraySession();
        $this->users = new UserRepository($this->pdo());
        $this->auth = new AuthService(
            $this->users,
            new LoginThrottle($this->pdo()),
            new AuditLogger($this->pdo()),
            $this->session,
            $this->twoFactor(),
        );
        $this->users->create('admin', 'admin@example.at', 'Admin', 'richtig-geheim', Role::SystemAdmin);
    }

    private function twoFactor(): TwoFactorService
    {
        return new TwoFactorService(
            $this->pdo(),
            new SecretBox(self::APP_KEY),
            new SettingsRepository($this->pdo()),
        );
    }

    public function testSuccessfulLoginByUsernameAndEmail(): void
    {
        self::assertSame(LoginResult::Success, $this->auth->attempt('admin', 'richtig-geheim', '10.0.0.1'));
        self::assertSame(1, $this->session->regenerated);
        self::assertSame('admin', $this->auth->user()?->username);

        $this->auth->logout('10.0.0.1');
        self::assertNull($this->auth->user());
        self::assertSame(LoginResult::Success, $this->auth->attempt('admin@example.at', 'richtig-geheim', '10.0.0.1'));
    }

    public function testWrongPasswordAndUnknownUserLookTheSame(): void
    {
        self::assertSame(LoginResult::InvalidCredentials, $this->auth->attempt('admin', 'falsch', '10.0.0.1'));
        self::assertSame(LoginResult::InvalidCredentials, $this->auth->attempt('niemand', 'falsch', '10.0.0.1'));
        self::assertNull($this->auth->user());
    }

    public function testLocksAfterFiveFailuresEvenWithCorrectPassword(): void
    {
        $now = 1_800_000_000;
        for ($i = 0; $i < 5; $i++) {
            $this->auth->attempt('admin', 'falsch', '10.0.0.1', $now + $i);
        }

        self::assertSame(LoginResult::Locked, $this->auth->attempt('admin', 'richtig-geheim', '10.0.0.2', $now + 10));
        // Nach Ablauf des Fensters (15 Minuten) wieder möglich
        self::assertSame(LoginResult::Success, $this->auth->attempt('admin', 'richtig-geheim', '10.0.0.2', $now + 901));
    }

    public function testPlainUsersCannotOpenAdminInterface(): void
    {
        $this->users->create('maria', 'maria@example.at', 'Maria', 'auch-geheim', Role::User);

        self::assertSame(LoginResult::NotAllowed, $this->auth->attempt('maria', 'auch-geheim', '10.0.0.1'));
        self::assertNull($this->auth->user());
    }

    public function testDeactivatedAccountLosesSession(): void
    {
        $this->auth->attempt('admin', 'richtig-geheim', '10.0.0.1');
        $this->pdo()->exec("UPDATE users SET is_active = 0 WHERE username = 'admin'");

        $fresh = new AuthService(
            $this->users,
            new LoginThrottle($this->pdo()),
            new AuditLogger($this->pdo()),
            $this->session,
            $this->twoFactor(),
        );
        self::assertNull($fresh->user());
    }

    public function testLoginsAreAudited(): void
    {
        $this->auth->attempt('admin', 'falsch', '10.0.0.9');
        $this->auth->attempt('admin', 'richtig-geheim', '10.0.0.9');

        $actions = $this->pdo()->query('SELECT action FROM audit_log ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['login.failed', 'login.success'], $actions);
    }
}
