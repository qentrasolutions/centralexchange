<?php

declare(strict_types=1);

namespace Tx9\Dashboard;

use Tx9\Backup\Schedule;
use Tx9\Event\EventLog;
use Tx9\Pbx\PbxEngine;
use PDO;

/**
 * Sammelt alle Werte für die Dashboard-Kacheln (F-UI-03 bis F-UI-05) samt
 * Erreichbarkeit der Telefone und Zustand des Knotenverbunds.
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
        private ?HealthMonitor $health = null,
        private readonly ?\Closure $tlsAvailable = null,
    ) {
        $this->health ??= new HealthMonitor($pdo, $engine);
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
        $health = $this->health->snapshot($settings, $engine->connected);
        $health['tls'] = (new EncryptionStatus($this->pdo))->snapshot(
            $this->tlsAvailable(),
            $engine->connected,
            $health['phones']['by_kind'],
        );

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
                'backup' => $this->backupStatus($settings),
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
            'health' => $health,
            '_cpu_sample' => $cpu['sample'],
        ];
    }

    /**
     * SIP über TLS gibt es nur mit eingesetztem Zertifikat (wie in transports.conf).
     */
    private function tlsAvailable(): bool
    {
        return $this->tlsAvailable !== null && ($this->tlsAvailable)() === true;
    }

    /**
     * @return array<string, string>
     */
    private function settings(): array
    {
        return $this->pdo->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * Zeile „Automatisches Backup“ (F-ADM-05).
     *
     * @param array<string, string> $settings
     * @return array{value: string, state: string}
     */
    private function backupStatus(array $settings): array
    {
        $schedule = $settings['backup_schedule'] ?? Schedule::OFF;
        $last = $this->pdo->query(
            "SELECT status, finished_at FROM backup_jobs WHERE type = 'backup' AND status IN ('done', 'failed')"
            . ' ORDER BY finished_at DESC, id DESC LIMIT 1',
        )->fetch();
        $failedTargets = $this->count(
            "SELECT COUNT(*) FROM backup_targets WHERE enabled = 1 AND last_status = 'error'",
        );

        if ($last === false) {
            return $schedule === Schedule::OFF
                ? ['value' => t('nicht eingerichtet'), 'state' => 'warning']
                : ['value' => t('noch keine Sicherung'), 'state' => 'unknown'];
        }

        $finished = new \DateTimeImmutable((string) $last['finished_at'], new \DateTimeZone('UTC'));
        $when = $finished->setTimezone(Schedule::serverTimezone())->format(t('d.m. H:i'));
        if ($last['status'] === 'failed') {
            return ['value' => t('fehlgeschlagen ({when})', ['when' => $when]), 'state' => 'error'];
        }
        if ($failedTargets > 0) {
            return [
                'value' => t('Übertragung fehlgeschlagen ({when})', ['when' => $when]),
                'state' => 'warning',
            ];
        }
        if ($schedule === Schedule::OFF) {
            return ['value' => t('nur manuell, zuletzt {when}', ['when' => $when]), 'state' => 'warning'];
        }
        $maxAge = $schedule === Schedule::WEEKLY ? 8 * 86400 : 2 * 86400;
        if (time() - $finished->getTimestamp() > $maxAge) {
            return ['value' => t('überfällig, zuletzt {when}', ['when' => $when]), 'state' => 'warning'];
        }

        return ['value' => t('zuletzt {when}', ['when' => $when]), 'state' => 'ok'];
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
