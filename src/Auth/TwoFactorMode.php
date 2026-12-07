<?php

declare(strict_types=1);

namespace Tx9\Auth;

enum TwoFactorMode: string
{
    case Disabled = 'disabled';
    case Optional = 'optional';
    case RequiredForAdmins = 'required_admins';

    public function label(): string
    {
        return match ($this) {
            self::Disabled => t('Aus (nur Passwort)'),
            self::Optional => t('Freiwillig (jedes Konto entscheidet selbst)'),
            self::RequiredForAdmins => t('Pflicht für Admin-Rollen, freiwillig für alle anderen'),
        };
    }
}
