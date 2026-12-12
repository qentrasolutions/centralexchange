<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Pbx\EngineStatus;
use Tx9\Pbx\PbxEngine;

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

    /** @var array<string, array<string, mixed>> */
    public array $queueState = [];

    public function queues(): array
    {
        return $this->queueState;
    }

    public function queuePause(string $queue, string $interface, bool $paused, string $reason = ''): void
    {
        $this->actions[] = ['action' => 'QueuePause', 'queue' => $queue, 'interface' => $interface, 'paused' => $paused ? '1' : '0'];
    }

    /** @var list<string> */
    public array $hungUp = [];

    public function hangupChannels(string $prefix): int
    {
        $this->hungUp[] = $prefix;

        return 1;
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

    /** @var array<string, string> Nebenstelle => Zustand */
    public array $extensionStates = [];

    /** @var list<array<string, string>> aufgezeichnete Aktionen */
    public array $actions = [];

    public function extensionStates(): array
    {
        return $this->extensionStates;
    }

    public function notifyEndpoint(string $endpoint, string $event): void
    {
        $this->actions[] = ['action' => 'PJSIPNotify', 'endpoint' => $endpoint, 'event' => $event];
    }

    public function queueLogin(string $queue, string $interface, string $memberName, string $stateInterface): void
    {
        $this->actions[] = ['action' => 'QueueAdd', 'queue' => $queue, 'interface' => $interface,
            'member' => $memberName, 'state' => $stateInterface];
    }

    public function queueLogout(string $queue, string $interface): void
    {
        $this->actions[] = ['action' => 'QueueRemove', 'queue' => $queue, 'interface' => $interface];
    }

    public function voicemailRemove(string $mailbox, string $folder, string $id): void
    {
        $this->actions[] = ['action' => 'VoicemailRemove', 'mailbox' => $mailbox, 'folder' => $folder, 'id' => $id];
    }

    public function voicemailMove(string $mailbox, string $folder, string $id, string $toFolder): void
    {
        $this->actions[] = ['action' => 'VoicemailMove', 'mailbox' => $mailbox, 'folder' => $folder, 'id' => $id,
            'to' => $toFolder];
    }

    public function originate(
        string $channel,
        string $context,
        string $exten,
        string $callerId,
        int $timeoutSeconds = 30,
        array $variables = [],
    ): void {
        $this->actions[] = ['action' => 'Originate', 'channel' => $channel, 'context' => $context,
            'exten' => $exten, 'callerid' => $callerId] + ($variables === [] ? [] : ['variables' => $variables]);
    }

    /** @var list<array<string, mixed>> */
    public array $channels = [];

    public function channels(): array
    {
        return $this->channels;
    }

    public function blindTransfer(string $channel, string $context, string $exten): void
    {
        $this->actions[] = ['action' => 'BlindTransfer', 'channel' => $channel, 'context' => $context, 'exten' => $exten];
    }

    public function hangup(string $channel): void
    {
        $this->actions[] = ['action' => 'Hangup', 'channel' => $channel];
    }

    /** @var list<array{lot: string, space: string, number: string, name: string, duration: int, timeout: int}> */
    public array $parked = [];

    /** @var array<string, array{locked: bool, participants: list<array<string, mixed>>}> */
    public array $conferences = [];

    /** @var list<array{number: string, extension: string, caller: string, duration: int, uniqueid: string}> */
    public array $emergencyCalls = [];

    public function parkedCalls(): array
    {
        return $this->parked;
    }

    public function emergencyCalls(): array
    {
        return $this->emergencyCalls;
    }

    public function conferences(): array
    {
        return $this->conferences;
    }

    public function conferenceAction(string $room, string $action, string $channel = ''): void
    {
        $this->actions[] = ['action' => 'Confbridge', 'room' => $room, 'do' => $action, 'channel' => $channel];
    }

    /** @var array<string, bool>|null geladene Module; null = Asterisk nicht erreichbar */
    public ?array $modules = ['codec_alaw' => true, 'codec_ulaw' => true, 'codec_g722' => true, 'codec_opus' => true];

    public function modulesLoaded(array $modules): ?array
    {
        if ($this->modules === null) {
            return null;
        }
        $out = [];
        foreach ($modules as $module) {
            $out[$module] = $this->modules[$module] ?? false;
        }

        return $out;
    }
}
