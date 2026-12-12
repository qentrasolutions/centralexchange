<?php

declare(strict_types=1);

namespace Tx9\Pbx;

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

    public function queuePause(string $queue, string $interface, bool $paused, string $reason = ''): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function hangupChannels(string $prefix): int
    {
        return 0;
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

    public function extensionStates(): array
    {
        return [];
    }

    public function notifyEndpoint(string $endpoint, string $event): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function queueLogin(string $queue, string $interface, string $memberName, string $stateInterface): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function queueLogout(string $queue, string $interface): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function voicemailRemove(string $mailbox, string $folder, string $id): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function voicemailMove(string $mailbox, string $folder, string $id, string $toFolder): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function originate(
        string $channel,
        string $context,
        string $exten,
        string $callerId,
        int $timeoutSeconds = 30,
        array $variables = [],
    ): void {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function channels(): array
    {
        return [];
    }

    public function blindTransfer(string $channel, string $context, string $exten): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function hangup(string $channel): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }
    public function parkedCalls(): array
    {
        return [];
    }

    public function emergencyCalls(): array
    {
        return [];
    }

    public function conferences(): array
    {
        return [];
    }

    public function conferenceAction(string $room, string $action, string $channel = ''): void
    {
        throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
    }

    public function modulesLoaded(array $modules): ?array
    {
        return null;
    }
}
