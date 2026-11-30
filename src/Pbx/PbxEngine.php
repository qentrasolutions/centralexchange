<?php

declare(strict_types=1);

namespace CentralExchange\Pbx;

/**
 * Schnittstelle zur SIP-Engine (RB-03/RB-04). Die erste echte Implementierung
 * spricht Asterisk über AMI; das Webinterface kennt nur diese Schnittstelle.
 */
interface PbxEngine
{
    public function status(): EngineStatus;

    /** Engine soll ihre Konfiguration aus der Datenbank neu laden. */
    public function reload(): void;
}
