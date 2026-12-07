<?php

declare(strict_types=1);

namespace Tx9\Event;

enum Severity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Information',
            self::Warning => 'Warnung',
            self::Error => 'Fehler',
        };
    }
}
