<?php

declare(strict_types=1);

namespace Cenx\System;

/**
 * Ruft den privilegierten Helfer über sudo auf. Die sudoers-Regel aus
 * install.sh erlaubt www-data genau die Befehle aus SystemCommand.
 */
final class SudoRunner implements SystemRunner
{
    public const DEFAULT_HELPER = '/usr/local/sbin/cenx-system';

    public function __construct(
        private readonly string $helper = self::DEFAULT_HELPER,
        private readonly int $timeoutSeconds = 180,
    ) {
    }

    public function run(SystemCommand $command): SystemResult
    {
        if (!is_file($this->helper)) {
            return new SystemResult(127, "Systemhelfer {$this->helper} fehlt. Bitte install.sh erneut ausführen.");
        }

        return Process::run(['sudo', '-n', $this->helper, $command->value], $this->timeoutSeconds);
    }
}
