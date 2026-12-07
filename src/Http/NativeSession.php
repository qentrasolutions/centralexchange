<?php

declare(strict_types=1);

namespace Tx9\Http;

final class NativeSession implements Session
{
    public function __construct(bool $secureCookie, int $idleTimeoutSeconds = 1800)
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name('TX9SESSID'); // früher CXSESSID: nach dem Update einmal neu anmelden
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) $idleTimeoutSeconds);
        session_start();

        $now = time();
        $last = $_SESSION['_last_activity'] ?? $now;
        if (is_int($last) && $now - $last > $idleTimeoutSeconds) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_last_activity'] = $now;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function release(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
