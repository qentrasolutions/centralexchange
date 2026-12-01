<?php

declare(strict_types=1);

namespace Cenx\Auth;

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
            self::InvalidCredentials => t('Benutzername oder Passwort ist falsch.'),
            self::InvalidCode => t('Der Code ist falsch oder wurde schon verwendet.'),
            self::Expired => t('Die Anmeldung ist abgelaufen. Bitte erneut mit Passwort anmelden.'),
            self::Locked => t('Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.'),
            self::NotAllowed => t('Dieses Konto hat keinen Zugang zum Admin-Webinterface.'),
        };
    }
}
