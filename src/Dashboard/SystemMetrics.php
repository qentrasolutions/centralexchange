<?php

declare(strict_types=1);

namespace CentralExchange\Dashboard;

/**
 * Liest Systemkennzahlen direkt aus /proc (F-UI-03). Kein exec(), keine
 * Zusatzpakete. Der Pfad ist injizierbar, damit Tests feste Werte liefern.
 */
final class SystemMetrics
{
    public function __construct(
        private readonly string $procRoot = '/proc',
        private readonly string $diskPath = '/',
    ) {
    }

    /**
     * CPU-Auslastung in Prozent zwischen zwei Messungen von /proc/stat.
     *
     * @param array{busy: int, total: int}|null $previous
     * @return array{percent: float|null, sample: array{busy: int, total: int}|null}
     */
    public function cpu(?array $previous): array
    {
        $sample = self::parseCpuSample($this->read('stat'));
        if ($sample === null || $previous === null) {
            return ['percent' => null, 'sample' => $sample];
        }

        $total = $sample['total'] - $previous['total'];
        $busy = $sample['busy'] - $previous['busy'];
        $percent = $total > 0 ? round(max(0, min(100, $busy / $total * 100)), 1) : null;

        return ['percent' => $percent, 'sample' => $sample];
    }

    /**
     * @return array{busy: int, total: int}|null
     */
    public static function parseCpuSample(string $stat): ?array
    {
        if (!preg_match('/^cpu\s+(.+)$/m', $stat, $m)) {
            return null;
        }
        $values = array_map('intval', preg_split('/\s+/', trim($m[1])) ?: []);
        if (count($values) < 4) {
            return null;
        }
        // user nice system idle iowait irq softirq steal …
        $idle = $values[3] + ($values[4] ?? 0);
        $total = array_sum(array_slice($values, 0, 8));

        return ['busy' => $total - $idle, 'total' => $total];
    }

    /**
     * @return array{total: int, available: int, used_percent: float}|null Bytes
     */
    public function memory(): ?array
    {
        return self::parseMeminfo($this->read('meminfo'));
    }

    /**
     * @return array{total: int, available: int, used_percent: float}|null
     */
    public static function parseMeminfo(string $meminfo): ?array
    {
        $kb = [];
        foreach (explode("\n", $meminfo) as $line) {
            if (preg_match('/^(\w+):\s+(\d+)\s*kB/', $line, $m)) {
                $kb[$m[1]] = (int) $m[2];
            }
        }
        if (!isset($kb['MemTotal']) || $kb['MemTotal'] === 0) {
            return null;
        }
        $available = $kb['MemAvailable'] ?? ($kb['MemFree'] ?? 0) + ($kb['Cached'] ?? 0) + ($kb['Buffers'] ?? 0);

        return [
            'total' => $kb['MemTotal'] * 1024,
            'available' => $available * 1024,
            'used_percent' => round(($kb['MemTotal'] - $available) / $kb['MemTotal'] * 100, 1),
        ];
    }

    /**
     * @return array{total: int, available: int, used_percent: float}|null Bytes
     */
    public function disk(): ?array
    {
        $total = @disk_total_space($this->diskPath);
        $free = @disk_free_space($this->diskPath);
        if ($total === false || $free === false || $total <= 0) {
            return null;
        }

        return [
            'total' => (int) $total,
            'available' => (int) $free,
            'used_percent' => round(($total - $free) / $total * 100, 1),
        ];
    }

    /**
     * Systemlast (1 Minute) geteilt durch Anzahl der Kerne, in Prozent.
     */
    public function load(): ?float
    {
        $parts = explode(' ', trim($this->read('loadavg')));
        if (!is_numeric($parts[0] ?? null)) {
            return null;
        }
        $cores = max(1, preg_match_all('/^processor\s*:/m', $this->read('cpuinfo')));

        return round((float) $parts[0] / $cores * 100, 1);
    }

    private function read(string $file): string
    {
        $path = $this->procRoot . '/' . $file;

        return is_readable($path) ? (string) @file_get_contents($path) : '';
    }
}
