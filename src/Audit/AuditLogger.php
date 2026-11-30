<?php

declare(strict_types=1);

namespace CentralExchange\Audit;

use PDO;

/**
 * Revisionsprotokoll: wer hat wann was geändert (NF-SEC-08).
 */
final class AuditLogger
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $details
     */
    public function log(
        ?int $userId,
        string $username,
        string $action,
        ?string $entityType = null,
        ?string $entityId = null,
        array $details = [],
        ?string $ip = null,
    ): void {
        $this->pdo->prepare(
            'INSERT INTO audit_log (user_id, username, action, entity_type, entity_id, details, ip_address, created_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $userId,
            $username,
            $action,
            $entityType,
            $entityId,
            $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $ip,
            gmdate('Y-m-d H:i:s'),
        ]);
    }
}
