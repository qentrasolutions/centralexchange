<?php

declare(strict_types=1);

namespace Cenx\Mesh;

use Cenx\Asterisk\ConfigValue;
use Cenx\Network\NetworkSettings;
use Cenx\Telephony\ExtensionNumber;
use InvalidArgumentException;

/**
 * Einstellungen des Knotenverbunds (Lastenheft M-KNO), gespeichert als
 * settings.mesh_*. Jeder Knoten hat eine Kennung, einen oder mehrere eigene
 * Nummernbereiche und denselben Verbundschlüssel wie alle anderen Knoten.
 * Mit dem Schlüssel werden Routing-Meldungen verschlüsselt und signiert, und
 * aus ihm wird das SIP-Passwort zwischen den Knoten abgeleitet.
 */
final class MeshSettings
{
    public const DEFAULT_INTERVAL = 10;
    public const DEFAULT_DOWN_AFTER = 30;
    /** Datensätze, die zwischen den Knoten abgeglichen werden können */
    public const DATASETS = ['contacts', 'feature_codes', 'blocklist'];

    /**
     * @param list<string> $ranges
     * @param list<string> $datasets
     */
    public function __construct(
        public readonly bool $enabled = false,
        public readonly string $nodeId = '',
        public readonly string $name = '',
        public readonly string $address = '',
        public readonly string $apiUrl = '',
        public readonly array $ranges = [],
        public readonly string $key = '',
        public readonly string $backupNode = '',
        public readonly int $interval = self::DEFAULT_INTERVAL,
        public readonly int $downAfter = self::DEFAULT_DOWN_AFTER,
        public readonly array $datasets = self::DATASETS,
        public readonly string $transport = 'udp',
        public readonly int $sipPort = NetworkSettings::SIP_PORT,
        public readonly ?int $unreachablePrompt = null,
    ) {
    }

    /**
     * @param array<string, string> $s alle Einstellungen
     */
    public static function fromSettings(array $s): self
    {
        $key = base64_decode((string) ($s['mesh_key'] ?? ''), true);
        $ranges = self::parseRanges((string) ($s['mesh_ranges'] ?? ''), false);
        $datasets = array_values(array_filter(
            self::DATASETS,
            static fn (string $d): bool => ($s['mesh_sync_' . $d] ?? '1') === '1',
        ));
        $nodeId = (string) ($s['mesh_node_id'] ?? '');
        $address = (string) ($s['mesh_address'] ?? '');
        $prompt = (string) ($s['mesh_unreachable_prompt_id'] ?? '');
        [$sipPort, $tlsPort] = NetworkSettings::sipPorts($s);
        $transport = (string) ($s['mesh_transport'] ?? 'udp');
        $transport = in_array($transport, ['udp', 'tcp', 'tls'], true) ? $transport : 'udp';
        $valid = $key !== false && strlen($key) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES
            && self::validNodeId($nodeId) && $address !== '';

        return new self(
            enabled: ($s['mesh_enabled'] ?? '0') === '1' && $valid,
            nodeId: $nodeId,
            name: (string) ($s['mesh_node_name'] ?? ''),
            address: $address,
            apiUrl: (string) ($s['mesh_api_url'] ?? '') !== ''
                ? (string) $s['mesh_api_url']
                : ($address !== '' ? 'https://' . self::urlHost($address) : ''),
            ranges: $ranges,
            key: $key === false ? '' : $key,
            backupNode: (string) ($s['mesh_backup_node'] ?? ''),
            interval: max(2, min(60, (int) ($s['mesh_interval'] ?? self::DEFAULT_INTERVAL))),
            downAfter: max(6, min(600, (int) ($s['mesh_down_after'] ?? self::DEFAULT_DOWN_AFTER))),
            datasets: $datasets,
            transport: $transport,
            sipPort: $transport === 'tls' ? $tlsPort : $sipPort,
            unreachablePrompt: ctype_digit($prompt) ? (int) $prompt : null,
        );
    }

    /**
     * Formular prüfen und als Einstellungen zurückgeben.
     *
     * @param array<string, string> $in
     * @return array<string, string>
     * @throws InvalidArgumentException
     */
    public static function fromInput(array $in): array
    {
        $enabled = ($in['enabled'] ?? '') === '1';
        $nodeId = strtolower(trim($in['node_id'] ?? ''));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $in['name'] ?? ''));
        $address = trim($in['address'] ?? '');
        $apiUrl = trim($in['api_url'] ?? '');
        $key = trim($in['key'] ?? '');
        $backup = trim($in['backup_node'] ?? '');
        $interval = (int) ($in['interval'] ?? self::DEFAULT_INTERVAL);
        $downAfter = (int) ($in['down_after'] ?? self::DEFAULT_DOWN_AFTER);
        $transport = $in['transport'] ?? 'udp';

        if ($nodeId !== '' && !self::validNodeId($nodeId)) {
            throw new InvalidArgumentException(t(
                'Die Knotenkennung besteht aus 1 bis 32 Kleinbuchstaben, Ziffern und Bindestrichen.',
            ));
        }
        if (mb_strlen($name) > 64) {
            throw new InvalidArgumentException(t('Der Name ist zu lang (höchstens 64 Zeichen).'));
        }
        if ($address !== '') {
            try {
                $address = ConfigValue::host($address);
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException(t('Die Adresse dieses Knotens ist ungültig.'));
            }
        }
        if ($apiUrl !== '' && !preg_match('#^https?://[A-Za-z0-9.\[\]:-]+(/[A-Za-z0-9._/-]*)?$#', $apiUrl)) {
            throw new InvalidArgumentException(t('Die Webadresse muss mit http:// oder https:// beginnen.'));
        }
        $ranges = self::parseRanges($in['ranges'] ?? '', true);
        if ($key !== '') {
            $raw = base64_decode($key, true);
            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new InvalidArgumentException(t(
                    'Der Verbundschlüssel ist ungültig. Bitte einen neuen erzeugen oder den eines anderen '
                        . 'Knotens einfügen.',
                ));
            }
        }
        if ($backup !== '' && (!self::validNodeId($backup) || $backup === $nodeId)) {
            throw new InvalidArgumentException(t('Bitte einen anderen Knoten als Ausweich-Knoten wählen.'));
        }
        if ($interval < 2 || $interval > 60) {
            throw new InvalidArgumentException(t('Der Herzschlag liegt zwischen 2 und 60 Sekunden.'));
        }
        if ($downAfter < 3 * $interval || $downAfter > 600) {
            throw new InvalidArgumentException(t(
                'Ein Knoten gilt frühestens nach drei verpassten Herzschlägen als nicht erreichbar '
                    . '(höchstens 600 Sekunden).',
            ));
        }
        if (!in_array($transport, ['udp', 'tcp', 'tls'], true)) {
            $transport = 'udp';
        }
        if ($enabled && ($nodeId === '' || $address === '' || $key === '' || $ranges === [])) {
            throw new InvalidArgumentException(t(
                'Zum Einschalten braucht der Knoten Kennung, Adresse, Nummernbereich und Verbundschlüssel.',
            ));
        }
        $prompt = trim($in['unreachable_prompt_id'] ?? '');

        $out = [
            'mesh_enabled' => $enabled ? '1' : '0',
            'mesh_node_id' => $nodeId,
            'mesh_node_name' => $name,
            'mesh_address' => $address,
            'mesh_api_url' => rtrim($apiUrl, '/'),
            'mesh_ranges' => implode(',', $ranges),
            'mesh_key' => $key,
            'mesh_backup_node' => $backup,
            'mesh_interval' => (string) $interval,
            'mesh_down_after' => (string) $downAfter,
            'mesh_transport' => $transport,
            'mesh_unreachable_prompt_id' => ctype_digit($prompt) ? $prompt : '',
        ];
        foreach (self::DATASETS as $dataset) {
            $out['mesh_sync_' . $dataset] = ($in['sync_' . $dataset] ?? '') === '1' ? '1' : '0';
        }

        return $out;
    }

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    public static function validNodeId(string $id): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,30}[a-z0-9])?$/', $id) === 1;
    }

    /**
     * Nummernbereiche als Präfixe, z. B. "41" für 41xxx. Mehrere durch Komma.
     *
     * @return list<string>
     */
    public static function parseRanges(string $value, bool $strict): array
    {
        $ranges = [];
        foreach (preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $range) {
            if (!preg_match('/^[1-9][0-9]{0,5}$/', $range)) {
                if ($strict) {
                    throw new InvalidArgumentException(t(
                        'Nummernbereiche sind Ziffernfolgen (1 bis 6 Stellen, nicht mit 0 am Anfang), z. B. 41.',
                    ));
                }
                continue;
            }
            foreach (ExtensionNumber::EMERGENCY_NUMBERS as $emergency) {
                if ($strict && str_starts_with($emergency, $range)) {
                    throw new InvalidArgumentException(
                        t('Die Nummern überschneiden sich mit dem Notruf {number}.', ['number' => $emergency]),
                    );
                }
            }
            $ranges[$range] = true;
        }

        // Ziffern-Schlüssel macht PHP zu int
        return array_map('strval', array_keys($ranges));
    }

    /** SIP-Passwort zwischen den Knoten, aus dem Verbundschlüssel abgeleitet. */
    public function sipSecret(): string
    {
        return substr(hash_hmac('sha256', 'cenx-mesh-sip', $this->key), 0, 40);
    }

    /** Gehört eine Nummer zum eigenen Nummernbereich? */
    public function ownsNumber(string $number): bool
    {
        foreach ($this->ranges as $range) {
            if (str_starts_with($number, $range)) {
                return true;
            }
        }

        return false;
    }

    public function syncs(string $dataset): bool
    {
        return in_array($dataset, $this->datasets, true);
    }

    private static function urlHost(string $host): string
    {
        return str_contains($host, ':') && !str_starts_with($host, '[') ? '[' . $host . ']' : $host;
    }

    /** Webadresse eines Nachbarn aus Adresse oder eingetragener Adresse. */
    public static function apiUrlFor(string $host, string $url): string
    {
        $url = rtrim(trim($url), '/');

        return $url !== '' ? $url : 'https://' . self::urlHost($host);
    }
}
