<?php

declare(strict_types=1);

namespace CentralExchange\Telephony;

use CentralExchange\Asterisk\ConfigValue;
use InvalidArgumentException;
use PDO;

/**
 * Legt SIP-Trunks samt Rufnummern an (F-TEL-02, F-TEL-03, S-01).
 */
final class TrunkService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, string> $input Formularfelder
     * @param list<string> $numbers Rufnummern des Anschlusses in E.164 (+43…)
     */
    public function create(array $input, array $numbers, ?int $destinationExtensionId): int
    {
        $name = trim($input['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 64) {
            throw new InvalidArgumentException('Bitte einen Namen für den Trunk angeben (höchstens 64 Zeichen).');
        }
        $host = ConfigValue::host(trim($input['host'] ?? ''));
        $port = (int) ($input['port'] ?? 5060);
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Ungültiger Port.');
        }
        $transport = in_array($input['transport'] ?? '', ['udp', 'tcp', 'tls'], true) ? $input['transport'] : 'udp';
        $authMode = ($input['auth_mode'] ?? 'register') === 'ip' ? 'ip' : 'register';
        $username = trim($input['username'] ?? '');
        $secret = $input['secret'] ?? '';
        if ($authMode === 'register') {
            ConfigValue::identifier($username);
            ConfigValue::secret($secret);
        }
        $callerId = trim($input['caller_id_number'] ?? '');
        if ($callerId !== '') {
            ConfigValue::number($callerId);
        }

        $normalized = [];
        foreach ($numbers as $number) {
            $number = (string) preg_replace('/[\s\/()-]/', '', $number);
            if ($number === '') {
                continue;
            }
            if (str_starts_with($number, '00')) {
                $number = '+' . substr($number, 2);
            } elseif (str_starts_with($number, '0')) {
                $number = '+43' . substr($number, 1);
            }
            $normalized[] = ConfigValue::number($number);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'INSERT INTO trunks (name, provider, host, port, transport, auth_mode, username, secret,'
                . ' caller_id_number, is_emergency_trunk, priority) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            )->execute([
                $name,
                trim($input['provider'] ?? ''),
                $host,
                $port,
                $transport,
                $authMode,
                $authMode === 'register' ? $username : null,
                $authMode === 'register' ? $secret : null,
                $callerId !== '' ? $callerId : ($normalized[0] ?? null),
                (int) (($input['is_emergency_trunk'] ?? '1') === '1'),
                10,
            ]);
            $trunkId = (int) $this->pdo->lastInsertId();

            $did = $this->pdo->prepare(
                'INSERT INTO dids (number, trunk_id, description, destination_type, destination_id)'
                . ' VALUES (?, ?, ?, ?, ?)',
            );
            foreach (array_unique($normalized) as $number) {
                $did->execute([
                    $number,
                    $trunkId,
                    $name,
                    $destinationExtensionId === null ? 'hangup' : 'extension',
                    $destinationExtensionId,
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $trunkId;
    }
}
