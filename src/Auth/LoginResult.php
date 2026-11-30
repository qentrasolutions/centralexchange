<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

enum LoginResult
{
    case Success;
    case TwoFactorRequired;
    case InvalidCredentials;
    case InvalidCode;
    case Expired;
    case Locked;
    case NotAllowed;

    public function message(): string
    {
        return match ($this) {
            self::Success, self::TwoFactorRequired => '',
            self::InvalidCredentials => 'Benutzername oder Passwort ist falsch.',
            self::InvalidCode => 'Der Code ist falsch oder wurde schon verwendet.',
            self::Expired => 'Die Anmeldung ist abgelaufen. Bitte erneut mit Passwort anmelden.',
            self::Locked => 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.',
            self::NotAllowed => 'Dieses Konto hat keinen Zugang zum Admin-Webinterface.',
        };
    }
}
