<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use Tx9\Asterisk\ConfigGenerator;
use InvalidArgumentException;
use PDO;

/**
 * Smartphones, die per QR-Code mit einer Nebenstelle verbunden werden.
 *
 * Ablauf: Der Webclient legt ein Gerät an (eigenes SIP-Passwort, Einmal-Token,
 * 15 Minuten gültig) und zeigt den QR-Code mit der Abrufadresse. Die App ruft
 * die Adresse einmal ab; dabei wird das Token verbraucht und das Gerät aktiv.
 * Nur aktive Geräte bekommen einen SIP-Endpunkt in Asterisk.
 */
final class MobileDevices
{
    public const TOKEN_MINUTES = 15;
    public const MAX_PER_EXTENSION = 5;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Neues Gerät mit Einmal-Token. Noch nicht abgerufene Geräte derselben
     * Nebenstelle werden dabei verworfen, damit immer nur ein QR-Code gilt.
     *
     * @param array<string, mixed> $extension
     * @return array{device: array<string, mixed>, token: string}
     */
    public function create(int $userId, array $extension, string $label): array
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if ($label === '') {
            $label = t('Smartphone');
        }
        if (mb_strlen($label) > 64) {
            throw new InvalidArgumentException(t('Der Name hat höchstens 64 Zeichen.'));
        }
        $extensionId = (int) $extension['id'];
        $this->pdo->prepare('DELETE FROM mobile_devices WHERE extension_id = ? AND enrolled_at IS NULL')
            ->execute([$extensionId]);
        $active = $this->pdo->prepare(
            'SELECT COUNT(*) FROM mobile_devices WHERE extension_id = ? AND revoked_at IS NULL',
        );
        $active->execute([$extensionId]);
        if ((int) $active->fetchColumn() >= self::MAX_PER_EXTENSION) {
            throw new InvalidArgumentException(t(
                'Höchstens {max} Smartphones je Nebenstelle. Bitte zuerst ein altes entfernen.',
                ['max' => self::MAX_PER_EXTENSION],
            ));
        }

        $token = self::newToken();
        $this->pdo->prepare(
            'INSERT INTO mobile_devices (user_id, extension_id, label, sip_secret, token_hash, token_expires_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        )->execute([
            $userId,
            $extensionId,
            $label,
            SecretGenerator::generate(24),
            hash('sha256', $token),
            gmdate('Y-m-d H:i:s', time() + self::TOKEN_MINUTES * 60),
        ]);

        return ['device' => self::publicRow((array) $this->find((int) $this->pdo->lastInsertId())), 'token' => $token];
    }

    /**
     * Löst das Einmal-Token ein. Gibt das Gerät samt Nebenstelle zurück oder
     * null, wenn das Token unbekannt, abgelaufen oder schon verbraucht ist.
     *
     * @return array{device: array<string, mixed>, extension: array<string, mixed>}|null
     */
    public function enroll(string $token, string $ip, string $userAgent): ?array
    {
        if (preg_match('/^[A-Za-z0-9_-]{32,64}$/', $token) !== 1) {
            return null;
        }
        $hash = hash('sha256', $token);
        $stmt = $this->pdo->prepare(
            'SELECT d.id FROM mobile_devices d JOIN extensions e ON e.id = d.extension_id'
            . ' WHERE d.token_hash = ? AND d.token_expires_at > ? AND d.revoked_at IS NULL AND e.enabled = 1',
        );
        $stmt->execute([$hash, gmdate('Y-m-d H:i:s')]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            return null;
        }
        // Einmalig: Nur wer das Token als Erster tauscht, bekommt die Zugangsdaten.
        $update = $this->pdo->prepare(
            'UPDATE mobile_devices SET token_hash = NULL, token_expires_at = NULL, enrolled_at = ?,'
            . ' enrolled_ip = ?, user_agent = ? WHERE id = ? AND token_hash = ?',
        );
        $update->execute([
            gmdate('Y-m-d H:i:s'),
            mb_substr($ip, 0, 45),
            mb_substr($userAgent, 0, 255),
            (int) $id,
            $hash,
        ]);
        if ($update->rowCount() !== 1) {
            return null;
        }
        $device = (array) $this->find((int) $id);
        $ext = $this->pdo->prepare('SELECT * FROM extensions WHERE id = ?');
        $ext->execute([(int) $device['extension_id']]);

        return ['device' => $device, 'extension' => (array) $ext->fetch()];
    }

    /**
     * Aktives Smartphone zu seinem SIP-Benutzernamen (z. B. 101-abc-m7), etwa
     * für die Anmeldung am Telefonbuch (CardDAV).
     *
     * @return array{device: array<string, mixed>, extension: array<string, mixed>}|null
     */
    public function active(string $username): ?array
    {
        if (preg_match('/-m([0-9]{1,10})$/', $username, $m) !== 1) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT d.*, e.id AS ext_id FROM mobile_devices d JOIN extensions e ON e.id = d.extension_id'
            . ' WHERE d.id = ? AND d.enrolled_at IS NOT NULL AND d.revoked_at IS NULL AND e.enabled = 1',
        );
        $stmt->execute([(int) $m[1]]);
        $device = $stmt->fetch();
        if ($device === false) {
            return null;
        }
        $ext = $this->pdo->prepare('SELECT * FROM extensions WHERE id = ?');
        $ext->execute([(int) $device['ext_id']]);
        $extension = (array) $ext->fetch();
        if (!hash_equals(ConfigGenerator::mobileEndpointName($extension, (int) $device['id']), $username)) {
            return null;
        }

        return ['device' => $device, 'extension' => $extension];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM mobile_devices WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Geräte eines Kontos für den Webclient, ohne gesperrte.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM mobile_devices WHERE user_id = ? AND revoked_at IS NULL ORDER BY created_at, id',
        );
        $stmt->execute([$userId]);

        return array_map(self::publicRow(...), $stmt->fetchAll());
    }

    /**
     * Smartphones einer Nebenstelle (verbunden oder wartend, ohne gesperrte) mit Konto.
     *
     * @return list<array<string, mixed>>
     */
    public function forExtension(int $extensionId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.*, u.username FROM mobile_devices d LEFT JOIN users u ON u.id = d.user_id'
                . ' WHERE d.extension_id = ? AND d.revoked_at IS NULL ORDER BY d.created_at, d.id',
        );
        $stmt->execute([$extensionId]);

        return array_map(
            static fn (array $row): array => self::publicRow($row) + ['username' => (string) ($row['username'] ?? '')],
            $stmt->fetchAll(),
        );
    }

    /**
     * Alle verbundenen und gesperrten Geräte für das Admin-Webinterface.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $rows = $this->pdo->query(
            'SELECT d.*, e.number AS extension_number, e.display_name AS extension_name, e.sip_username'
            . ' FROM mobile_devices d JOIN extensions e ON e.id = d.extension_id'
            . ' WHERE d.enrolled_at IS NOT NULL ORDER BY d.revoked_at IS NOT NULL, e.number, d.id',
        )->fetchAll();

        return array_map(
            static fn (array $row): array => self::publicRow($row) + [
                'extension_number' => (string) $row['extension_number'],
                'extension_name' => (string) $row['extension_name'],
                'endpoint' => ConfigGenerator::mobileEndpointName($row, (int) $row['id']),
            ],
            $rows,
        );
    }

    /**
     * Sperrt ein Gerät. Mit $userId nur ein eigenes Gerät.
     *
     * @return bool true, wenn ein aktives Gerät gesperrt wurde
     */
    public function revoke(int $id, ?int $userId = null): bool
    {
        $sql = 'UPDATE mobile_devices SET revoked_at = ?, token_hash = NULL, token_expires_at = NULL'
            . ' WHERE id = ? AND revoked_at IS NULL';
        $params = [gmdate('Y-m-d H:i:s'), $id];
        if ($userId !== null) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount() === 1;
    }

    /**
     * Löscht ein verbundenes oder gesperrtes Gerät endgültig (Admin).
     *
     * @return array<string, mixed>|null das gelöschte Gerät, null wenn es nicht existierte
     */
    public function delete(int $id): ?array
    {
        $device = $this->find($id);
        if ($device === null) {
            return null;
        }
        $this->pdo->prepare('DELETE FROM mobile_devices WHERE id = ?')->execute([$id]);

        return $device;
    }

    /**
     * Löscht alle gesperrten Geräte.
     *
     * @return int Anzahl
     */
    public function deleteRevoked(): int
    {
        return (int) $this->pdo->exec('DELETE FROM mobile_devices WHERE revoked_at IS NOT NULL');
    }

    /**
     * Aktive Geräte je Nebenstelle für die Asterisk-Konfiguration.
     *
     * @return array<int, list<array{id: int, secret: string}>> Nebenstellen-ID => Geräte
     */
    public static function activeByExtension(PDO $pdo): array
    {
        $map = [];
        $rows = $pdo->query(
            'SELECT id, extension_id, sip_secret FROM mobile_devices'
            . ' WHERE enrolled_at IS NOT NULL AND revoked_at IS NULL ORDER BY id',
        )->fetchAll();
        foreach ($rows as $row) {
            $map[(int) $row['extension_id']][] = ['id' => (int) $row['id'], 'secret' => (string) $row['sip_secret']];
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function publicRow(array $row): array
    {
        $status = 'active';
        if ($row['revoked_at'] !== null) {
            $status = 'revoked';
        } elseif ($row['enrolled_at'] === null) {
            $status = (string) $row['token_expires_at'] > gmdate('Y-m-d H:i:s') ? 'pending' : 'expired';
        }

        return [
            'id' => (int) $row['id'],
            'label' => (string) $row['label'],
            'status' => $status,
            'user_agent' => (string) $row['user_agent'],
            'enrolled_at' => $row['enrolled_at'] === null ? null : (string) $row['enrolled_at'],
            'enrolled_ip' => (string) $row['enrolled_ip'],
            'revoked_at' => $row['revoked_at'] === null ? null : (string) $row['revoked_at'],
            'expires_at' => $row['token_expires_at'] === null ? null : (string) $row['token_expires_at'],
        ];
    }

    private static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
