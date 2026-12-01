<?php

declare(strict_types=1);

namespace Cenx\Pbx;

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

    public function trunkStates(): array
    {
        return [];
    }

    public function contacts(): array
    {
        return [];
    }

    public function queues(): array
    {
        return [];
    }

    public function databaseGet(string $family, string $key): ?string
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function databasePut(string $family, string $key, string $value): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function databaseDelete(string $family, string $key): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }
}
