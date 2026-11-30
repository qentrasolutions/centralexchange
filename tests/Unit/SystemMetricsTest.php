<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Dashboard\SystemMetrics;
use PHPUnit\Framework\TestCase;

final class SystemMetricsTest extends TestCase
{
    private string $proc;

    protected function setUp(): void
    {
        $this->proc = sys_get_temp_dir() . '/cx-proc-' . bin2hex(random_bytes(4));
        mkdir($this->proc);
        file_put_contents($this->proc . '/loadavg', "1.00 0.50 0.25 1/100 1234\n");
        file_put_contents($this->proc . '/cpuinfo', "processor\t: 0\nmodel\t: x\n\nprocessor\t: 1\nmodel\t: x\n");
        file_put_contents(
            $this->proc . '/meminfo',
            "MemTotal:        4000000 kB\nMemFree:  500000 kB\nMemAvailable:    1000000 kB\n",
        );
        file_put_contents($this->proc . '/stat', "cpu  100 0 100 700 100 0 0 0 0 0\ncpu0 1 2 3 4\n");
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->proc . '/*') ?: []);
        rmdir($this->proc);
    }

    public function testLoadIsNormalisedByCoreCount(): void
    {
        self::assertSame(50.0, (new SystemMetrics($this->proc))->load());
    }

    public function testMemoryUsesMemAvailable(): void
    {
        $memory = (new SystemMetrics($this->proc))->memory();

        self::assertNotNull($memory);
        self::assertSame(4000000 * 1024, $memory['total']);
        self::assertSame(1000000 * 1024, $memory['available']);
        self::assertSame(75.0, $memory['used_percent']);
    }

    public function testCpuNeedsTwoSamples(): void
    {
        $metrics = new SystemMetrics($this->proc);
        $first = $metrics->cpu(null);

        self::assertNull($first['percent']);
        self::assertSame(['busy' => 200, 'total' => 1000], $first['sample']);

        // 50 von 100 Ticks seit der letzten Messung beschäftigt
        $second = $metrics->cpu(['busy' => 150, 'total' => 900]);
        self::assertSame(50.0, $second['percent']);
    }

    public function testMissingProcFilesYieldNull(): void
    {
        $metrics = new SystemMetrics($this->proc . '/gibt-es-nicht');

        self::assertNull($metrics->load());
        self::assertNull($metrics->memory());
        self::assertNull($metrics->cpu(null)['sample']);
    }
}
