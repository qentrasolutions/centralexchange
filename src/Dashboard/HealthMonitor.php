<?php

declare(strict_types=1);

namespace Tx9\Dashboard;

use PDO;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Mesh\MeshSettings;
use Tx9\Pbx\PbxEngine;

/**
 * Zwei Kacheln des Dashboards:
 *
 * - Telefone, die angemeldet, aber nicht erreichbar sind: Asterisk prüft jedes
 *   angemeldete Gerät per SIP OPTIONS (qualify). Bleibt die Antwort aus, ist der
 *   Kontakt „Unreachable“, obwohl die Anmeldung noch gilt – typisch für NAT-
 *   Zuordnungen, die abgelaufen sind, oder Smartphones, die Android schlafen legt.
 * - Zustand der Knoten im Knotenverbund: online, eingeschränkt (Verluste oder
 *   hohe Laufzeit), offline, mit Laufzeit, Verlust und „zuletzt gesehen“.
 *
 * Beides mit Verlauf über 24 Stunden. Eine Probe je Minute speichert
 * {@see sample()}, aufgerufen beim Abruf des Dashboards und minütlich per Cron.
 */
final class HealthMonitor
{
    public const HOURS = 24;
    public const BUCKET_MINUTES = 30;
    public const KEEP_DAYS = 7;

    /** Ab diesem Verlust (in %) oder dieser Laufzeit gilt ein Knoten als eingeschränkt. */
    public const DEGRADED_LOSS = 10;
    public const DEGRADED_RTT_MS = 250;

    private const REACHABLE = ['Reachable', 'Avail', 'Available'];
    private const UNREACHABLE = ['Unreachable', 'Unavail', 'Unavailable'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly PbxEngine $engine,
        private readonly ?\Closure $clock = null,
    ) {
    }

    /**
     * Aktuellen Zustand messen und als Probe der laufenden Minute speichern.
     *
     * @param array<string, string> $settings alle Einstellungen
     * @return array{phones: array<string, mixed>, nodes: array<string, mixed>}
     */
    public function sample(array $settings, bool $engineConnected): array
    {
        $now = $this->now();
        $minute = gmdate('Y-m-d H:i:00', $now);
        $phones = $this->currentPhones($engineConnected, $now);
        $nodes = $this->currentNodes($settings, $now);

        if ($engineConnected) {
            $this->pdo->prepare(
                'INSERT INTO health_samples (sampled_at, registered, unreachable) VALUES (?, ?, ?)'
                    . ' ON DUPLICATE KEY UPDATE registered = VALUES(registered),'
                    . ' unreachable = GREATEST(unreachable, VALUES(unreachable))',
            )->execute([$minute, $phones['registered'], $phones['unreachable']]);
        }
        if ($nodes['enabled']) {
            $rank = ['online' => 0, 'degraded' => 1, 'offline' => 2];
            $stmt = $this->pdo->prepare(
                'INSERT INTO mesh_node_samples (sampled_at, node_id, state, rtt_ms) VALUES (?, ?, ?, ?)'
                    . ' ON DUPLICATE KEY UPDATE rtt_ms = VALUES(rtt_ms),'
                    . " state = IF(FIELD(VALUES(state), 'online', 'degraded', 'offline')"
                    . " > FIELD(state, 'online', 'degraded', 'offline'), VALUES(state), state)",
            );
            foreach ($nodes['list'] as $node) {
                if (isset($rank[$node['state']])) {
                    $stmt->execute([$minute, $node['id'], $node['state'], $node['rtt_ms']]);
                }
            }
        }
        // Höchstens einmal je Stunde aufräumen
        if ((int) gmdate('i', $now) === 0) {
            $before = gmdate('Y-m-d H:i:s', $now - self::KEEP_DAYS * 86400);
            $this->pdo->prepare('DELETE FROM health_samples WHERE sampled_at < ?')->execute([$before]);
            $this->pdo->prepare('DELETE FROM mesh_node_samples WHERE sampled_at < ?')->execute([$before]);
        }

        return ['phones' => $phones, 'nodes' => $nodes];
    }

    /**
     * Zustand samt Verlauf für das Dashboard.
     *
     * @param array<string, string> $settings
     * @return array{phones: array<string, mixed>, nodes: array<string, mixed>}
     */
    public function snapshot(array $settings, bool $engineConnected): array
    {
        $current = $this->sample($settings, $engineConnected);
        $current['phones']['history'] = $this->phoneHistory();
        $history = $this->nodeHistory();
        foreach ($current['nodes']['list'] as $i => $node) {
            $current['nodes']['list'][$i]['history'] = $history[$node['id']]
                ?? array_fill(0, $this->bucketCount(), null);
        }
        $current['nodes']['buckets'] = $this->bucketStarts();

        return $current;
    }

    /**
     * @return array<string, mixed>
     */
    private function currentPhones(bool $connected, int $now): array
    {
        $known = $this->knownEndpoints();
        $byEndpoint = [];
        foreach ($connected ? $this->engine->contacts() : [] as $contact) {
            $endpoint = (string) $contact['endpoint'];
            if (!isset($known[$endpoint]) || $contact['status'] === 'Removed') {
                continue;
            }
            $state = in_array($contact['status'], self::REACHABLE, true) ? 'reachable'
                : (in_array($contact['status'], self::UNREACHABLE, true) ? 'unreachable' : 'unknown');
            $previous = $byEndpoint[$endpoint] ?? null;
            // Mehrere Kontakte je Gerät: erreichbar, sobald einer antwortet
            $order = ['reachable' => 0, 'unknown' => 1, 'unreachable' => 2];
            if ($previous === null || $order[$state] < $order[$previous['state']]) {
                $byEndpoint[$endpoint] = [
                    'state' => $state,
                    'address' => (string) $contact['address'],
                    'user_agent' => (string) $contact['user_agent'],
                ];
            }
            // Verschlüsselt angemeldet, wenn alle Kontakte des Geräts TLS oder WSS nutzen
            $secure = $known[$endpoint]['kind'] === 'web' || self::secureContact((string) ($contact['uri'] ?? ''));
            $byEndpoint[$endpoint]['secure'] = ($previous['secure'] ?? true) && $secure;
        }

        $counts = ['reachable' => 0, 'unknown' => 0, 'unreachable' => 0];
        $byKind = [];
        foreach (['phone', 'mobile', 'web', 'guest'] as $kind) {
            $byKind[$kind] = ['registered' => 0, 'encrypted' => 0];
        }
        $unreachable = [];
        foreach ($byEndpoint as $endpoint => $device) {
            $counts[$device['state']]++;
            $kind = $known[$endpoint]['kind'];
            $byKind[$kind]['registered']++;
            $byKind[$kind]['encrypted'] += $device['secure'] ? 1 : 0;
            unset($device['secure']);
            if ($device['state'] === 'unreachable') {
                $unreachable[$endpoint] = $device + $known[$endpoint] + ['endpoint' => $endpoint];
            }
        }

        $since = $connected ? $this->trackSince(array_keys($unreachable), $now) : [];
        $devices = [];
        foreach ($unreachable as $endpoint => $device) {
            $device['since'] = $since[$endpoint] ?? null;
            $devices[] = $device;
        }
        usort($devices, static fn (array $a, array $b): int => [$a['number'], $a['kind']]
            <=> [$b['number'], $b['kind']]);

        return [
            'connected' => $connected,
            'registered' => count($byEndpoint),
            'reachable' => $counts['reachable'],
            'unknown' => $counts['unknown'],
            'unreachable' => $counts['unreachable'],
            'devices' => $devices,
            'by_kind' => $byKind,
        ];
    }

    /**
     * Kontakt über SIP-TLS (sips: oder transport=tls) oder einen WebSocket.
     * WebSockets nimmt nur Apache per HTTPS an (/ws), daher zählt auch „ws“.
     */
    public static function secureContact(string $uri): bool
    {
        return stripos($uri, 'sips:') === 0
            || preg_match('/;transport=(tls|wss?)(;|>|$)/i', $uri) === 1;
    }

    /**
     * Endpunkte, die zu Geräten von Nebenstellen gehören (keine Trunks, Standorte, Knoten).
     *
     * @return array<string, array{number: string, name: string, kind: string, label: string}>
     */
    private function knownEndpoints(): array
    {
        $known = [];
        $extensions = $this->pdo->query(
            'SELECT e.id, e.number, e.display_name, e.sip_username,'
                . " (SELECT TRIM(CONCAT(p.vendor, ' ', p.model)) FROM phones p WHERE p.extension_id = e.id"
                . '  ORDER BY p.id LIMIT 1) AS phone_model'
                . ' FROM extensions e',
        )->fetchAll();
        $byId = [];
        foreach ($extensions as $ext) {
            $byId[(int) $ext['id']] = $ext;
            $base = ['number' => (string) $ext['number'], 'name' => (string) $ext['display_name']];
            $known[ConfigGenerator::endpointName($ext)] = $base + [
                'kind' => 'phone',
                'label' => $ext['phone_model'] !== null && $ext['phone_model'] !== ''
                    ? ucfirst((string) $ext['phone_model']) : '',
            ];
            $known[ConfigGenerator::webEndpointName($ext)] = $base + ['kind' => 'web', 'label' => ''];
        }
        foreach ($this->pdo->query('SELECT id, extension_id, label FROM mobile_devices')->fetchAll() as $device) {
            $ext = $byId[(int) $device['extension_id']] ?? null;
            if ($ext !== null) {
                $known[ConfigGenerator::mobileEndpointName($ext, (int) $device['id'])] = [
                    'number' => (string) $ext['number'],
                    'name' => (string) $ext['display_name'],
                    'kind' => 'mobile',
                    'label' => (string) $device['label'],
                ];
            }
        }
        $guests = $this->pdo->query('SELECT endpoint, origin, number, display_name FROM mesh_guests')->fetchAll();
        foreach ($guests as $guest) {
            $known[(string) $guest['endpoint']] = [
                'number' => (string) $guest['number'],
                'name' => (string) $guest['display_name'],
                'kind' => 'guest',
                'label' => (string) $guest['origin'],
            ];
        }

        return $known;
    }

    /**
     * Merkt sich, seit wann ein Gerät nicht erreichbar ist.
     *
     * @param list<string> $endpoints
     * @return array<string, string> Endpunkt => seit (ISO 8601, UTC)
     */
    private function trackSince(array $endpoints, int $now): array
    {
        $stamp = gmdate('Y-m-d H:i:s', $now);
        if ($endpoints === []) {
            $this->pdo->exec('DELETE FROM health_unreachable');

            return [];
        }
        $marks = implode(',', array_fill(0, count($endpoints), '?'));
        $this->pdo->prepare("DELETE FROM health_unreachable WHERE endpoint NOT IN ({$marks})")->execute($endpoints);
        $insert = $this->pdo->prepare(
            'INSERT INTO health_unreachable (endpoint, since, seen_at) VALUES (?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at)',
        );
        foreach ($endpoints as $endpoint) {
            $insert->execute([$endpoint, $stamp, $stamp]);
        }
        $stmt = $this->pdo->prepare("SELECT endpoint, since FROM health_unreachable WHERE endpoint IN ({$marks})");
        $stmt->execute($endpoints);
        $since = [];
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $endpoint => $at) {
            $since[(string) $endpoint] = self::iso((string) $at);
        }

        return $since;
    }

    /**
     * @param array<string, string> $settings
     * @return array<string, mixed>
     */
    private function currentNodes(array $settings, int $now): array
    {
        $config = MeshSettings::fromSettings($settings);
        $tick = (string) ($settings['mesh_last_tick'] ?? '');
        $running = $tick !== '' && strtotime($tick . ' UTC') >= $now - max(90, 3 * $config->interval);
        $result = [
            'enabled' => $config->enabled,
            'self' => ['id' => $config->nodeId, 'name' => $config->name, 'running' => $config->enabled && $running],
            'counts' => ['online' => 0, 'degraded' => 0, 'offline' => 0],
            'list' => [],
        ];
        if (!$config->enabled) {
            return $result;
        }
        foreach ($this->pdo->query('SELECT * FROM mesh_nodes ORDER BY node_id')->fetchAll() as $row) {
            $direct = (int) $row['direct'] === 1;
            $rtt = $direct && $row['rtt_ms'] !== null ? (int) $row['rtt_ms'] : null;
            $loss = (int) $row['loss_pct'];
            $state = match (true) {
                // Ohne eigenen Dienst ist der Zustand der anderen unbekannt
                !$running => 'unknown',
                (int) $row['reachable'] !== 1 => 'offline',
                ($direct && $loss >= self::DEGRADED_LOSS) || ($rtt ?? 0) >= self::DEGRADED_RTT_MS => 'degraded',
                default => 'online',
            };
            if (isset($result['counts'][$state])) {
                $result['counts'][$state]++;
            }
            $result['list'][] = [
                'id' => (string) $row['node_id'],
                'name' => (string) $row['name'],
                'state' => $state,
                'direct' => $direct,
                'hops' => (int) $row['hops'],
                'via' => $row['via'] !== null ? (string) $row['via'] : null,
                'rtt_ms' => $rtt,
                'loss_pct' => $direct || $loss > 0 ? $loss : null,
                'last_seen' => $row['last_seen'] !== null ? self::iso((string) $row['last_seen']) : null,
            ];
        }
        // Probleme zuerst
        $rank = ['offline' => 0, 'degraded' => 1, 'unknown' => 2, 'online' => 3];
        usort($result['list'], static fn (array $a, array $b): int => [$rank[$a['state']], $a['id']]
            <=> [$rank[$b['state']], $b['id']]);

        return $result;
    }

    /**
     * Höchste Zahl nicht erreichbarer Geräte je Abschnitt; null = keine Messung.
     *
     * @return list<array{start: string, registered: int|null, unreachable: int|null}>
     */
    private function phoneHistory(): array
    {
        $first = $this->firstBucket();
        $size = self::BUCKET_MINUTES * 60;
        $stmt = $this->pdo->prepare(
            'SELECT sampled_at, registered, unreachable FROM health_samples WHERE sampled_at >= ?',
        );
        $stmt->execute([gmdate('Y-m-d H:i:s', $first)]);
        $history = [];
        foreach ($this->bucketStarts() as $start) {
            $history[] = ['start' => gmdate('Y-m-d\\TH:i:s\\Z', $start), 'registered' => null, 'unreachable' => null];
        }
        foreach ($stmt->fetchAll() as $row) {
            $index = intdiv((int) strtotime($row['sampled_at'] . ' UTC') - $first, $size);
            if (!isset($history[$index])) {
                continue;
            }
            $history[$index]['registered'] = max($history[$index]['registered'] ?? 0, (int) $row['registered']);
            $history[$index]['unreachable'] = max($history[$index]['unreachable'] ?? 0, (int) $row['unreachable']);
        }

        return $history;
    }

    /**
     * Schlechtester Zustand je Knoten und Abschnitt.
     *
     * @return array<string, list<string|null>>
     */
    private function nodeHistory(): array
    {
        $first = $this->firstBucket();
        $size = self::BUCKET_MINUTES * 60;
        $stmt = $this->pdo->prepare('SELECT sampled_at, node_id, state FROM mesh_node_samples WHERE sampled_at >= ?');
        $stmt->execute([gmdate('Y-m-d H:i:s', $first)]);
        $rank = ['online' => 0, 'degraded' => 1, 'offline' => 2];
        $history = [];
        foreach ($stmt->fetchAll() as $row) {
            $index = intdiv((int) strtotime($row['sampled_at'] . ' UTC') - $first, $size);
            $node = (string) $row['node_id'];
            $history[$node] ??= array_fill(0, $this->bucketCount(), null);
            $current = $history[$node][$index] ?? null;
            if (
                $index >= 0 && $index < $this->bucketCount() && isset($rank[$row['state']])
                && ($current === null || $rank[$row['state']] > $rank[$current])
            ) {
                $history[$node][$index] = (string) $row['state'];
            }
        }

        return $history;
    }

    /** @return list<int> Beginn jedes Abschnitts (Unix-Zeit), ältester zuerst */
    private function bucketStarts(): array
    {
        $first = $this->firstBucket();

        return array_map(
            static fn (int $i): int => $first + $i * self::BUCKET_MINUTES * 60,
            range(0, $this->bucketCount() - 1),
        );
    }

    private function firstBucket(): int
    {
        $size = self::BUCKET_MINUTES * 60;
        $current = intdiv($this->now(), $size) * $size;

        return $current - ($this->bucketCount() - 1) * $size;
    }

    private function bucketCount(): int
    {
        return intdiv(self::HOURS * 60, self::BUCKET_MINUTES);
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }

    /** Kurze Zeitangabe für die Kacheln: „gerade eben“, „vor 5 Min.“, „vor 3 Std.“, sonst Datum. */
    public static function ago(?string $iso, ?int $now = null): string
    {
        if ($iso === null) {
            return '–';
        }
        $at = strtotime($iso);
        if ($at === false) {
            return '–';
        }
        $seconds = max(0, ($now ?? time()) - $at);

        return match (true) {
            $seconds < 60 => t('gerade eben'),
            $seconds < 3600 => t('vor {n} Min.', ['n' => intdiv($seconds, 60)]),
            $seconds < 86400 => t('vor {n} Std.', ['n' => intdiv($seconds, 3600)]),
            default => self::localTime($at, t('d.m. H:i')),
        };
    }

    /** Uhrzeit in der Zeitzone des Servers. */
    public static function localTime(int $timestamp, string $format = 'H:i'): string
    {
        return (new \DateTimeImmutable('@' . $timestamp))
            ->setTimezone(\Tx9\Backup\Schedule::serverTimezone())
            ->format($format);
    }

    private static function iso(string $utc): string
    {
        return str_replace(' ', 'T', $utc) . 'Z';
    }
}
