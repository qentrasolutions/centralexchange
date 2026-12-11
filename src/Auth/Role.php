<?php

declare(strict_types=1);

namespace Tx9\Auth;

/**
 * Rollen laut Lastenheft Abschnitt 3 (F-ADM-03).
 */
enum Role: string
{
    case SystemAdmin = 'system_admin';
    case TelephonyAdmin = 'telephony_admin';
    case Supervisor = 'supervisor';
    case Reception = 'reception';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::SystemAdmin => t('Systemadministrator'),
            self::TelephonyAdmin => t('Telefonie-Administrator'),
            self::Supervisor => t('Supervisor / Teamleitung'),
            self::Reception => t('Empfang / Vermittlung'),
            self::User => t('Benutzer'),
        };
    }

    /** Darf das Admin-Webinterface (Abschnitt 5.11) öffnen. */
    public function canAccessAdmin(): bool
    {
        return match ($this) {
            self::SystemAdmin, self::TelephonyAdmin, self::Supervisor => true,
            self::Reception, self::User => false,
        };
    }

    /**
     * Darf die Empfangsansicht im Webclient nutzen: Vermittlung mit allen
     * Nebenstellen, Weiterverbinden, Parken und Weckrufe.
     */
    public function canUseReception(): bool
    {
        return match ($this) {
            self::Reception, self::SystemAdmin, self::TelephonyAdmin => true,
            self::Supervisor, self::User => false,
        };
    }
}
