<?php

declare(strict_types=1);

namespace Cenx\Auth;

use Cenx\Audit\AuditLogger;
use Cenx\Http\Session;

final class AuthService
{
    private const SESSION_USER = 'user_id';
    private const SESSION_PENDING = 'pending_2fa';

    /** So lange ist nach richtigem Passwort Zeit für den zweiten Faktor. */
    private const PENDING_TTL = 300;

    private ?User $current = null;

    public function __construct(
        private readonly UserRepository $users,
        private readonly LoginThrottle $throttle,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly TwoFactorService $twoFactor,
    ) {
    }

    /**
     * Erster Schritt: Benutzername/E-Mail und Passwort.
     *
     * Für den Benutzer-Webclient ($webclient = true) gilt jede Rolle, und
     * statt Benutzername oder E-Mail darf auch die Nebenstelle angegeben
     * werden (F-WC-01). Ins Admin-Webinterface kommen trotzdem nur Admin-Rollen,
     * das prüft der Zugriffsschutz jeder Admin-Seite.
     */
    public function attempt(
        string $login,
        string $password,
        string $ip,
        ?int $now = null,
        bool $webclient = false,
    ): LoginResult {
        $now ??= time();
        $login = trim($login);
        $this->session->remove(self::SESSION_PENDING);

        if ($login === '' || $password === '') {
            return LoginResult::InvalidCredentials;
        }

        if ($this->throttle->isLocked($login, $ip, $now)) {
            $this->audit->log(null, $login, 'login.locked', ip: $ip);

            return LoginResult::Locked;
        }

        $row = $this->users->findActiveByLogin($login);
        if ($row === null && $webclient && preg_match('/^[0-9]{2,10}$/', $login) === 1) {
            $row = $this->users->findActiveByExtension($login);
        }
        $valid = password_verify($password, $row === null ? self::dummyHash() : (string) $row['password_hash']);

        if ($row === null || !$valid) {
            $this->throttle->record($login, $ip, false, $now);
            $this->audit->log(null, $login, 'login.failed', ip: $ip);

            return LoginResult::InvalidCredentials;
        }

        $user = User::fromRow($row);
        if (!$webclient && !$user->role->canAccessAdmin()) {
            $this->throttle->record($login, $ip, false, $now);
            $this->audit->log($user->id, $user->username, 'login.denied_role', ip: $ip);

            return LoginResult::NotAllowed;
        }

        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user->id, password_hash($password, PASSWORD_DEFAULT));
        }

        if ($this->twoFactor->isRequiredAtLogin($user->id)) {
            // Noch nicht angemeldet: erst nach gültigem Code.
            $this->session->regenerate();
            $this->session->set(self::SESSION_PENDING, ['id' => $user->id, 'login' => $login, 'at' => $now]);

            return LoginResult::TwoFactorRequired;
        }

        $this->complete($user, $login, $ip, $now, 'login.success');

        return LoginResult::Success;
    }

    /**
     * Zweiter Schritt: Code aus der Authenticator-App oder Wiederherstellungscode.
     */
    public function attemptSecondFactor(string $code, string $ip, ?int $now = null): LoginResult
    {
        $now ??= time();
        $pending = $this->pendingSecondFactor($now);
        if ($pending === null) {
            return LoginResult::Expired;
        }

        if ($this->throttle->isLocked($pending['login'], $ip, $now)) {
            $this->session->remove(self::SESSION_PENDING);
            $this->audit->log($pending['id'], $pending['login'], 'login.locked', ip: $ip);

            return LoginResult::Locked;
        }

        $user = $this->users->findActiveById($pending['id']);
        $check = $user === null ? TwoFactorCheck::Invalid : $this->twoFactor->verify($user->id, $code, $now);

        if ($user === null || $check === TwoFactorCheck::Invalid) {
            $this->throttle->record($pending['login'], $ip, false, $now);
            $this->audit->log($pending['id'], $pending['login'], 'login.2fa_failed', ip: $ip);

            return LoginResult::InvalidCode;
        }

        $this->session->remove(self::SESSION_PENDING);
        $this->complete(
            $user,
            $pending['login'],
            $ip,
            $now,
            $check === TwoFactorCheck::RecoveryCode ? 'login.success_recovery_code' : 'login.success_2fa',
        );

        return LoginResult::Success;
    }

    public function hasPendingSecondFactor(?int $now = null): bool
    {
        return $this->pendingSecondFactor($now ?? time()) !== null;
    }

    /**
     * Prüft das Passwort des angemeldeten Kontos erneut, z. B. vor dem
     * Abschalten des zweiten Faktors.
     */
    public function confirmPassword(User $user, string $password): bool
    {
        $row = $this->users->findActiveByLogin($user->username);

        return $row !== null && password_verify($password, (string) $row['password_hash']);
    }

    public function user(): ?User
    {
        if ($this->current !== null) {
            return $this->current;
        }

        $id = $this->session->get(self::SESSION_USER);
        if (!is_int($id)) {
            return null;
        }

        // Bei jeder Anfrage neu laden, damit deaktivierte Konten sofort rausfliegen.
        $this->current = $this->users->findActiveById($id);
        if ($this->current === null) {
            $this->session->remove(self::SESSION_USER);
        }

        return $this->current;
    }

    public function logout(string $ip): void
    {
        $user = $this->user();
        if ($user !== null) {
            $this->audit->log($user->id, $user->username, 'logout', ip: $ip);
        }
        $this->current = null;
        $this->session->destroy();
    }

    private function complete(User $user, string $login, string $ip, int $now, string $action): void
    {
        $this->throttle->record($login, $ip, true, $now);
        $this->users->touchLastLogin($user->id, gmdate('Y-m-d H:i:s', $now));
        $this->session->regenerate();
        $this->session->set(self::SESSION_USER, $user->id);
        $this->current = $user;
        $this->audit->log($user->id, $user->username, $action, ip: $ip);
    }

    /**
     * @return array{id: int, login: string, at: int}|null
     */
    private function pendingSecondFactor(int $now): ?array
    {
        $pending = $this->session->get(self::SESSION_PENDING);
        if (!is_array($pending) || !is_int($pending['id'] ?? null) || !is_int($pending['at'] ?? null)) {
            return null;
        }
        if ($now - $pending['at'] > self::PENDING_TTL) {
            $this->session->remove(self::SESSION_PENDING);

            return null;
        }

        return ['id' => $pending['id'], 'login' => (string) ($pending['login'] ?? ''), 'at' => $pending['at']];
    }

    /**
     * Hash für Benutzer, die es nicht gibt: gleiche Rechenzeit wie bei echten
     * Konten, damit sich gültige Benutzernamen nicht über die Antwortzeit erraten lassen.
     */
    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    }
}
