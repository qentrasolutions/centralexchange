<?php

declare(strict_types=1);

namespace Cenx\System;

/**
 * Befehle, die das Webinterface über sudo beim Helfer bin/cenx-system auslösen darf.
 * Keine Argumente: Der Helfer liest alle Werte selbst aus der Datenbank und
 * prüft sie. So kann www-data über sudo nichts Beliebiges als root ausführen.
 */
enum SystemCommand: string
{
    /** Zertifikat für die eingetragene Domain bei Let's Encrypt holen und einsetzen */
    case CertificateIssue = 'certificate-issue';
    /** Firewall (ufw) und fail2ban nach den Netzwerk-Einstellungen einrichten */
    case NetworkApply = 'network-apply';
    /** Jitsi Meet auf diesem Server an die Einstellungen anpassen (Prosody, Videobridge, Logo, Firewall) */
    case JitsiApply = 'jitsi-apply';
    /** Zustand von Firewall, fail2ban und Erneuerungs-Timer als JSON */
    case Status = 'status';
}
