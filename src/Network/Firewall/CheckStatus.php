<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Error = 'error';
    /** Nicht geprüft, z. B. weil keine Gegenstelle eingerichtet ist. Nie als Erfolg werten. */
    case Skipped = 'skipped';

    /** CSS-Klasse der Pille (pill--…) */
    public function pill(): string
    {
        return $this === self::Skipped ? 'unknown' : $this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::Ok => t('in Ordnung'),
            self::Warning => t('Warnung'),
            self::Error => t('Fehler'),
            self::Skipped => t('nicht geprüft'),
        };
    }
}
