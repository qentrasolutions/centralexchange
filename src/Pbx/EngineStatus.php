<?php

declare(strict_types=1);

namespace CentralExchange\Pbx;

/**
 * Live-Zustand der SIP-Engine, so wie ihn das Dashboard braucht (F-UI-04).
 */
final class EngineStatus
{
    /**
     * @param array<string, bool> $services Dienstname => läuft
     */
    public function __construct(
        public readonly bool $connected,
        public readonly int $registeredEndpoints = 0,
        public readonly int $registeredTrunks = 0,
        public readonly int $activeCalls = 0,
        public readonly array $services = [],
        public readonly string $version = '',
    ) {
    }
}
