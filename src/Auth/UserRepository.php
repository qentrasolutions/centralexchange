<?php

declare(strict_types=1);

namespace Cenx\Auth;

use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Sucht per Benutzername oder E-Mail-Adresse (F-WC-01).
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByLogin(string $login): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, username, email, display_name, password_hash, role'
            . ' FROM users WHERE is_active = 1 AND (username = :username OR email = :email) LIMIT 1',
        );
        $stmt->execute(['username' => $login, 'email' => $login]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Sucht das Konto, dem eine Nebenstelle zugeordnet ist (Anmeldung im Webclient, F-WC-01).
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByExtension(string $number): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.username, u.email, u.display_name, u.password_hash, u.role'
            . ' FROM users u JOIN extensions x ON x.user_id = u.id'
            . ' WHERE u.is_active = 1 AND x.enabled = 1 AND x.number = ? LIMIT 1',
        );
        $stmt->execute([$number]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findActiveById(int $id): ?User
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, username, email, display_name, role FROM users WHERE id = ? AND is_active = 1',
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : User::fromRow($row);
    }

    public function create(string $username, string $email, string $displayName, string $password, Role $role): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (username, email, display_name, password_hash, role)'
            . ' VALUES (?, ?, ?, ?, ?)',
        );
        $stmt->execute([$username, $email, $displayName, password_hash($password, PASSWORD_DEFAULT), $role->value]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
    }

    public function touchLastLogin(int $id, string $now): void
    {
        $this->pdo->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([$now, $id]);
    }
}
