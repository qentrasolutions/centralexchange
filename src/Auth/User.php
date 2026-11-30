<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $email,
        public readonly string $displayName,
        public readonly Role $role,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['username'],
            (string) $row['email'],
            (string) $row['display_name'],
            Role::from((string) $row['role']),
        );
    }

    public function name(): string
    {
        return $this->displayName !== '' ? $this->displayName : $this->username;
    }
}
