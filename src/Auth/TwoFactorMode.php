<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

enum TwoFactorMode: string
{
    case Disabled = 'disabled';
    case Optional = 'optional';
    case RequiredForAdmins = 'required_admins';

    public function label(): string
    {
        return match ($this) {
            self::Disabled => 'Aus (nur Passwort)',
            self::Optional => 'Freiwillig (jedes Konto entscheidet selbst)',
            self::RequiredForAdmins => 'Pflicht für Admin-Rollen, freiwillig für alle anderen',
        };
    }
}
