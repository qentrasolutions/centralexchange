<?php

declare(strict_types=1);

namespace CentralExchange\Dashboard;

use CentralExchange\Event\EventLog;
use CentralExchange\Pbx\PbxEngine;
use PDO;

/**
 * Sammelt alle Werte für die drei Dashboard-Kacheln (F-UI-03 bis F-UI-05).
 * Liefert ein einfaches Array, das die Seite beim ersten Aufruf rendert und
 * /api/dashboard danach als JSON ausliefert (F-UI-08).
 */
final class DashboardService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SystemMetrics $metrics,
        private readonly PbxEngine $engine,
        private readonly EventLog $events,
    ) {
    }

    /**
     * @param array{busy: int, total: int}|null $previousCpuSample
     * @return array<string, mixed>
     */
    public function snapshot(?array $previousCpuSample = null): array
    {
        $cpu = $this->metrics->cpu($previousCpuSample);
        $engine = $this->engine->status();
        $settings = $this->settings();

        $trunksTotal = $this->count('SELECT COUNT(*) FROM trunks WHERE enabled = 1');
        $extensionsTotal = $this->count('SELECT COUNT(*) FROM extensions WHERE enabled = 1');
        $maxCalls = (int) ($settings['max_concurrent_calls'] ?? 0);

        $services = ['webinterface' => true, 'datenbank' => true] + $engine->services;

        return [
            'generated_at' => gmdate('c'),
            'system' => [
                'load_percent' => $this->metrics->load(),
                'cpu_percent' => $cpu['percent'],
                'memory' => $this->metrics->memory(),
                'disk' => $this->metrics->disk(),
            ],
            'pbx' => [
                'engine_connected' => $engine->connected,
                'trunks' => ['active' => $engine->registeredTrunks, 'total' => $trunksTotal],
                'extensions' => ['registered' => $engine->registeredEndpoints, 'total' => $extensionsTotal],
                'calls' => ['active' => $engine->activeCalls, 'max' => $maxCalls],
                'blocked_ips' => $this->count(
                    'SELECT COUNT(*) FROM blocked_ips WHERE blocked_until IS NULL OR blocked_until > ?',
                    [gmdate('Y-m-d H:i:s')],
                ),
                'event_log_entries' => $this->events->count(),
                'call_log_entries' => $this->count('SELECT COUNT(*) FROM cdr'),
                // Backup (F-ADM-05) und Firewall-Test folgen in eigenen Ausbauschritten.
                'backup' => null,
                'firewall_check' => null,
                'services' => $services,
            ],
            'info' => [
                'fqdn' => ($settings['fqdn'] ?? '') !== '' ? $settings['fqdn'] : (gethostname() ?: ''),
                'public_ip' => $settings['public_ip'] ?? null,
                'version' => $settings['software_version'] ?? '',
                'engine_version' => $engine->version,
                'max_concurrent_calls' => $maxCalls,
                'outbound_rules' => null,
            ],
            '_cpu_sample' => $cpu['sample'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function settings(): array
    {
        return $this->pdo->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * @param list<scalar> $params
     */
    private function count(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
}
