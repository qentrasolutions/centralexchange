<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

use CentralExchange\Audit\AuditLogger;
use CentralExchange\Http\Session;

final class AuthService
{
    private const SESSION_USER = 'user_id';

    private ?User $current = null;

    public function __construct(
        private readonly UserRepository $users,
        private readonly LoginThrottle $throttle,
        private readonly AuditLogger $audit,
        private readonly Session $session,
    ) {
    }

    public function attempt(string $login, string $password, string $ip, ?int $now = null): LoginResult
    {
        $now ??= time();
        $login = trim($login);

        if ($login === '' || $password === '') {
            return LoginResult::InvalidCredentials;
        }

        if ($this->throttle->isLocked($login, $ip, $now)) {
            $this->audit->log(null, $login, 'login.locked', ip: $ip);

            return LoginResult::Locked;
        }

        $row = $this->users->findActiveByLogin($login);
        $valid = password_verify($password, $row === null ? self::dummyHash() : (string) $row['password_hash']);

        if ($row === null || !$valid) {
            $this->throttle->record($login, $ip, false, $now);
            $this->audit->log(null, $login, 'login.failed', ip: $ip);

            return LoginResult::InvalidCredentials;
        }

        $user = User::fromRow($row);
        if (!$user->role->canAccessAdmin()) {
            $this->throttle->record($login, $ip, false, $now);
            $this->audit->log($user->id, $user->username, 'login.denied_role', ip: $ip);

            return LoginResult::NotAllowed;
        }

        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user->id, password_hash($password, PASSWORD_DEFAULT));
        }

        $this->throttle->record($login, $ip, true, $now);
        $this->users->touchLastLogin($user->id, gmdate('Y-m-d H:i:s', $now));
        $this->session->regenerate();
        $this->session->set(self::SESSION_USER, $user->id);
        $this->current = $user;
        $this->audit->log($user->id, $user->username, 'login.success', ip: $ip);

        return LoginResult::Success;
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
}
