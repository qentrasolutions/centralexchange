<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

use PDO;

/**
 * Sperrt Anmeldungen nach zu vielen Fehlversuchen je Benutzername und je
 * IP-Adresse (NF-SEC-03). Die SIP-Seite schützt später fail2ban.
 */
final class LoginThrottle
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $maxFailuresPerUser = 5,
        private readonly int $maxFailuresPerIp = 20,
        private readonly int $windowSeconds = 900,
    ) {
    }

    public function isLocked(string $username, string $ip, int $now): bool
    {
        $since = gmdate('Y-m-d H:i:s', $now - $this->windowSeconds);

        return $this->failuresSince('username', $username, $since, true) >= $this->maxFailuresPerUser
            || $this->failuresSince('ip_address', $ip, $since, false) >= $this->maxFailuresPerIp;
    }

    public function record(string $username, string $ip, bool $success, int $now): void
    {
        $this->pdo->prepare(
            'INSERT INTO login_attempts (username, ip_address, success, attempted_at) VALUES (?, ?, ?, ?)',
        )->execute([mb_substr($username, 0, 64), $ip, $success ? 1 : 0, gmdate('Y-m-d H:i:s', $now)]);
    }

    private function failuresSince(string $column, string $value, string $since, bool $resetOnSuccess): int
    {
        // $column stammt ausschließlich aus dieser Klasse, nie aus Benutzereingaben.
        $sql = "SELECT COUNT(*) FROM login_attempts WHERE {$column} = :v AND success = 0 AND attempted_at >= :since";
        $params = ['v' => $value, 'since' => $since];

        // Beim Benutzernamen zählt nur, was nach der letzten erfolgreichen Anmeldung kam.
        // Bei der IP nicht, sonst könnte ein gültiges Konto die Sperre für andere aufheben.
        if ($resetOnSuccess) {
            $sql .= " AND attempted_at > COALESCE((SELECT MAX(attempted_at) FROM login_attempts"
                . " WHERE {$column} = :v2 AND success = 1), '1970-01-01 00:00:00')";
            $params['v2'] = $value;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
}
