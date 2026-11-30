<?php

declare(strict_types=1);

namespace CentralExchange\Pbx;

/**
 * Platzhalter, solange keine Engine angebunden ist. Das Dashboard zeigt dann
 * ehrlich "nicht verbunden" statt erfundener Werte.
 */
final class NullEngine implements PbxEngine
{
    public function status(): EngineStatus
    {
        return new EngineStatus(false, services: ['asterisk' => false]);
    }

    public function reload(): void
    {
    }
}
