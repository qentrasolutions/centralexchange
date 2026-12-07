<?php

declare(strict_types=1);

namespace Tx9\Dashboard;

use PDO;

/**
 * Kachel „Verschlüsselung (TLS)“: wie viele Tischtelefone, Smartphones und
 * Webclients verschlüsselt mit der Anlage sprechen.
 *
 * - eingerichtet: Tischtelefone mit Transport TLS (Telefone > Transport),
 *   verbundene Smartphones (TLS, sobald ein Zertifikat eingesetzt ist) und
 *   Konten mit Nebenstelle für den Webclient (immer WSS über HTTPS).
 *   Ohne Zertifikat gibt es kein SIP über TLS, dann zählt nur der Webclient.
 * - angemeldet: was Asterisk gerade sieht, nach Transport des Kontakts
 *   (sips:/transport=tls bzw. WebSocket), siehe {@see HealthMonitor}.
 */
final class EncryptionStatus
{
    public const KINDS = ['phone', 'mobile', 'web'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, array{registered: int, encrypted: int}> $live angemeldete Geräte je Art
     * @return array<string, mixed>
     */
    public function snapshot(bool $certificate, bool $connected, array $live): array
    {
        $phones = $this->pdo->query("SELECT COUNT(*), COALESCE(SUM(transport = 'tls'), 0) FROM phones")
            ->fetch(PDO::FETCH_NUM);
        $mobiles = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM mobile_devices WHERE revoked_at IS NULL AND enrolled_at IS NOT NULL',
        )->fetchColumn();
        $web = (int) $this->pdo->query(
            'SELECT COUNT(DISTINCT e.user_id) FROM extensions e JOIN users u ON u.id = e.user_id'
                . ' WHERE e.enabled = 1 AND u.is_active = 1',
        )->fetchColumn();

        $configured = [
            'phone' => ['total' => (int) $phones[0], 'encrypted' => $certificate ? (int) $phones[1] : 0],
            'mobile' => ['total' => $mobiles, 'encrypted' => $certificate ? $mobiles : 0],
            'web' => ['total' => $web, 'encrypted' => $web],
        ];

        $rows = [];
        $sum = ['total' => 0, 'encrypted' => 0, 'registered' => 0, 'registered_encrypted' => 0];
        foreach (self::KINDS as $kind) {
            $row = $configured[$kind] + [
                'registered' => $connected ? (int) ($live[$kind]['registered'] ?? 0) : null,
                'registered_encrypted' => $connected ? (int) ($live[$kind]['encrypted'] ?? 0) : null,
            ];
            $rows[$kind] = $row;
            foreach ($sum as $key => $value) {
                $sum[$key] = $value + (int) $row[$key];
            }
        }

        return [
            'certificate' => $certificate,
            'connected' => $connected,
            'rows' => $rows,
            'total' => $sum['total'],
            'encrypted' => $sum['encrypted'],
            'registered' => $connected ? $sum['registered'] : null,
            'registered_encrypted' => $connected ? $sum['registered_encrypted'] : null,
        ];
    }
}
