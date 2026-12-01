<?php

declare(strict_types=1);

namespace Cenx\Pbx;

/**
 * Schnittstelle zur SIP-Engine (RB-03/RB-04). Die erste echte Implementierung
 * spricht Asterisk über AMI; das Webinterface kennt nur diese Schnittstelle.
 */
interface PbxEngine
{
    public function status(): EngineStatus;

    /** Engine soll ihre Konfiguration aus der Datenbank neu laden. */
    public function reload(): void;

    /**
     * Verbindungszustand der Trunks und Standortverbindungen.
     *
     * @return array<string, bool> Endpunktname => verbunden
     */
    public function trunkStates(): array;

    /**
     * Angemeldete Geräte (F-END-03).
     *
     * @return list<array{
     *     endpoint: string, uri: string, address: string, user_agent: string, status: string, rtt_ms: int|null
     * }>
     */
    public function contacts(): array;

    /**
     * Live-Zustand der Warteschlangen (F-CC-03).
     *
     * @return array<string, array{
     *     waiting: int, longest_wait: int, completed: int, abandoned: int,
     *     agents: list<array{name: string, status: string, paused: bool, calls: int}>
     * }>
     */
    public function queues(): array;

    /** Wert aus der Datenbank der Engine (Tag/Nacht-Umschaltung); null = nicht gesetzt. */
    public function databaseGet(string $family, string $key): ?string;

    public function databasePut(string $family, string $key, string $value): void;

    public function databaseDelete(string $family, string $key): void;
}
