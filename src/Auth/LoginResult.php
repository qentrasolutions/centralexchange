<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

enum LoginResult
{
    case Success;
    case InvalidCredentials;
    case Locked;
    case NotAllowed;

    public function message(): string
    {
        return match ($this) {
            self::Success => '',
            self::InvalidCredentials => 'Benutzername oder Passwort ist falsch.',
            self::Locked => 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.',
            self::NotAllowed => 'Dieses Konto hat keinen Zugang zum Admin-Webinterface.',
        };
    }
}
