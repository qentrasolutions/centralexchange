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

    /** @var array<string, string> */
    public array $database = [];

    /** @var list<array{endpoint: string, uri: string, address: string, user_agent: string, status: string, rtt_ms: int|null}> */
    public array $contacts = [];

    public function trunkStates(): array
    {
        return [];
    }

    public function contacts(): array
    {
        return $this->contacts;
    }

    public function queues(): array
    {
        return [];
    }

    public function databaseGet(string $family, string $key): ?string
    {
        return $this->database["{$family}/{$key}"] ?? null;
    }

    public function databasePut(string $family, string $key, string $value): void
    {
        $this->database["{$family}/{$key}"] = $value;
    }

    public function databaseDelete(string $family, string $key): void
    {
        unset($this->database["{$family}/{$key}"]);
    }
}
