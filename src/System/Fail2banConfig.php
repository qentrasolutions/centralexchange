<?php

declare(strict_types=1);

namespace Cenx\System;

use Cenx\Network\NetworkSettings;

/**
 * Erzeugt /etc/fail2ban/jail.d/cenx.conf. Nutzt den mitgelieferten Filter
 * "asterisk" von fail2ban und sperrt Adressen nach zu vielen fehlgeschlagenen
 * SIP-Anmeldungen. SSH schützt die Jail "sshd", die Ubuntu bereits einschaltet;
 * sie bleibt unangetastet, damit ein Fehler dort nicht die SIP-Sperre mitreißt. Ist fail2ban in CENX ausgeschaltet,
 * entfernt der Helfer die Datei, dann gelten die Vorgaben der Distribution.
 */
final class Fail2banConfig
{
    /** Nur das Sicherheitsprotokoll: in messages.log stünde jeder Fehlversuch ein zweites Mal. */
    public const ASTERISK_LOGS = ['/var/log/asterisk/security.log'];

    public static function render(NetworkSettings $settings): string
    {
        $ignore = implode(' ', array_merge(['127.0.0.1/8', '::1'], array_map('strval', $settings->ignoreNets)));
        return "# Automatisch erzeugt von CENX (Einstellungen > Netzwerk). Nicht von Hand ändern.\n\n"
            . "[asterisk]\n"
            . "enabled = true\n"
            . "port = {$settings->sipPort},{$settings->sipTlsPort}\n"
            // Ubuntu stellt fail2ban auf das systemd-Journal um; Asterisk schreibt aber in Dateien.
            . "backend = auto\n"
            . 'logpath = ' . implode("\n          ", self::ASTERISK_LOGS) . "\n"
            . "maxretry = {$settings->maxRetry}\n"
            . "findtime = 10m\n"
            . "bantime = {$settings->banMinutes}m\n"
            . "ignoreip = {$ignore}\n";
    }
}
