<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\System\SystemCommand;
use Cenx\System\SystemResult;
use Cenx\System\SystemRunner;

/**
 * Ersatz für sudo + bin/cenx-system: merkt sich die Aufrufe, liefert vorgegebene Ergebnisse.
 */
final class FakeSystemRunner implements SystemRunner
{
    /** @var list<SystemCommand> */
    public array $calls = [];
    /** @var array<string, SystemResult> */
    public array $results = [];

    public function run(SystemCommand $command): SystemResult
    {
        $this->calls[] = $command;

        return $this->results[$command->value] ?? match ($command) {
            SystemCommand::Status => new SystemResult(0, json_encode([
                'ufw' => 'active',
                'fail2ban' => true,
                'banned' => 3,
                'renewal_timer' => true,
                'certbot' => true,
            ], JSON_THROW_ON_ERROR)),
            default => new SystemResult(0, 'ok'),
        };
    }

    /**
     * @return list<string>
     */
    public function changing(): array
    {
        return array_values(array_map(
            static fn (SystemCommand $c): string => $c->value,
            array_filter($this->calls, static fn (SystemCommand $c): bool => $c !== SystemCommand::Status),
        ));
    }
}
