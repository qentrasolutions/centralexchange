<?php

declare(strict_types=1);

namespace Cenx\System;

final class SystemResult
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $output,
    ) {
    }

    public function ok(): bool
    {
        return $this->exitCode === 0;
    }

    /** Die letzten Zeilen der Ausgabe, für Fehlermeldungen im Browser. */
    public function tail(int $lines = 15): string
    {
        $all = preg_split('/\R/', trim($this->output)) ?: [];

        return implode("\n", array_slice($all, -$lines));
    }
}
