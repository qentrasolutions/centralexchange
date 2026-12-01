<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Pbx\EngineStatus;
use Cenx\Pbx\PbxEngine;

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
