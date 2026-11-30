<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Integration;

use CentralExchange\Pbx\EngineStatus;
use CentralExchange\Pbx\PbxEngine;

/**
 * Asterisk-Ersatz für Tests: immer verbunden, zählt Reloads.
 */
final class FakeEngine implements PbxEngine
{
    public int $reloads = 0;

    public function status(): EngineStatus
    {
        return new EngineStatus(true, services: ['asterisk' => true], version: 'Asterisk Test');
    }

    public function reload(): void
    {
        $this->reloads++;
    }
}
