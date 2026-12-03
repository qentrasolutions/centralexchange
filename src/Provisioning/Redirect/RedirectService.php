<?php

declare(strict_types=1);

namespace Cenx\Provisioning\Redirect;

use RuntimeException;

/**
 * Redirection-Dienst eines Herstellers (Zero-Touch): Ein fabrikneues Telefon
 * fragt beim ersten Start den Dienst seines Herstellers, wo es seine
 * Konfiguration bekommt. CENX trägt dort MAC-Adresse, Adresse und den
 * eigenen Zugang des Telefons ein.
 */
interface RedirectService
{
    /** Name für die Anzeige, z. B. „Yealink YMCS/RPS“. */
    public function name(): string;

    /**
     * Telefon eintragen oder einen bestehenden Eintrag ersetzen.
     *
     * @param string $mac 12 Hexadezimalstellen, klein
     * @param string $url Provisionierungs-Adresse, wie sie das Telefon abrufen soll
     * @param string $serial Seriennummer (nur wo der Dienst sie verlangt)
     * @throws RuntimeException mit verständlicher Meldung
     */
    public function register(string $mac, string $url, string $username, string $password, string $serial): void;
}
