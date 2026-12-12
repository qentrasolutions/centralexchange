<?php

declare(strict_types=1);

namespace Tx9\Pbx;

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
     * Agenten: status ist der Gerätezustand von Asterisk (1 frei, 2 im Gespräch, 6 klingelt …),
     * in_call, ob er gerade ein Gespräch dieser Schlange hat, last_call der Zeitpunkt (Unix) des
     * letzten Gesprächs, dynamic, ob er sich selbst angemeldet hat. Wartende nach Position.
     *
     * @return array<string, array{
     *     waiting: int, longest_wait: int, completed: int, abandoned: int, holdtime: int, talktime: int,
     *     agents: list<array{
     *         name: string, interface: string, status: string, paused: bool, calls: int,
     *         in_call: bool, last_call: int, dynamic: bool
     *     }>,
     *     callers: list<array{position: int, number: string, name: string, wait: int, channel: string}>
     * }>
     */
    public function queues(): array;

    /** Agent pausieren oder weitermachen lassen; $queue leer = in allen Schlangen. */
    public function queuePause(string $queue, string $interface, bool $paused, string $reason = ''): void;

    /**
     * Kanäle auflegen, deren Name mit $prefix beginnt (z. B. ein Rückruf-Platzhalter).
     *
     * @return int Anzahl aufgelegter Kanäle
     */
    public function hangupChannels(string $prefix): int;

    /** Wert aus der Datenbank der Engine (Tag/Nacht-Umschaltung); null = nicht gesetzt. */
    public function databaseGet(string $family, string $key): ?string;

    public function databasePut(string $family, string $key, string $value): void;

    public function databaseDelete(string $family, string $key): void;

    /**
     * Live-Zustand jeder Nebenstelle über alle ihre Geräte (Tischtelefon,
     * Browser, App) für Team-Ansicht und Präsenz (F-WC-11).
     *
     * @return array<string, string> Nebenstelle => idle|inuse|ringing|busy|onhold|unavailable
     */
    public function extensionStates(): array;

    /** Meldet einen Agenten dynamisch an einer Warteschlange an (F-WC-24). */
    /**
     * SIP NOTIFY an alle Geräte eines Endpunkts, z. B. „check-sync;reboot=false“:
     * Tischtelefone holen dann ihre Konfiguration neu (oder starten neu).
     */
    public function notifyEndpoint(string $endpoint, string $event): void;

    public function queueLogin(string $queue, string $interface, string $memberName, string $stateInterface): void;

    public function queueLogout(string $queue, string $interface): void;

    /** Löscht eine Sprachnachricht (F-WC-17). $id ist die msg_id aus der .txt-Datei. */
    public function voicemailRemove(string $mailbox, string $folder, string $id): void;

    /** Verschiebt eine Sprachnachricht, z. B. nach dem Anhören von INBOX nach Old. */
    public function voicemailMove(string $mailbox, string $folder, string $id, string $toFolder): void;

    /**
     * Klick-zum-Wählen über ein anderes Gerät (F-WC-04): ruft zuerst $channel
     * an und verbindet nach dem Abheben mit $exten im Kontext $context.
     * Auch für den Faxversand (Local-Kanal, Wartezeit länger) und Weckrufe
     * ($variables setzt Kanalvariablen, z. B. TX9_WAKEUP).
     *
     * @param array<string, string> $variables
     */
    public function originate(
        string $channel,
        string $context,
        string $exten,
        string $callerId,
        int $timeoutSeconds = 30,
        array $variables = [],
    ): void;

    /**
     * Laufende Kanäle für die Empfangsansicht (Vermittlung).
     *
     * @return list<array{
     *     channel: string, state: string, caller_number: string, caller_name: string,
     *     connected_number: string, connected_name: string, duration: int, bridge: string,
     *     context: string, exten: string, uniqueid: string
     * }>
     */
    public function channels(): array;

    /**
     * Verbindet die Gegenseite von $channel blind weiter (AMI BlindTransfer):
     * zu $exten im Kontext $context. Mit dem Park-Funktionscode wird geparkt.
     */
    public function blindTransfer(string $channel, string $context, string $exten): void;

    /** Legt einen Kanal auf. */
    public function hangup(string $channel): void;

    /**
     * Geparkte Anrufe aller Parkplätze.
     *
     * @return list<array{lot: string, space: string, number: string, name: string, duration: int, timeout: int}>
     */
    public function parkedCalls(): array;

    /**
     * Laufende Notrufe (Kanäle im Kontext tx9-emergency) für die Meldung im Webclient.
     *
     * @return list<array{number: string, extension: string, caller: string, duration: int, uniqueid: string}>
     */
    public function emergencyCalls(): array;

    /**
     * Laufende Konferenzen mit Teilnehmern, nach Raumname (tx9-room-<id>).
     *
     * @return array<string, array{locked: bool, participants: list<array{
     *     channel: string, number: string, name: string, moderator: bool, muted: bool, duration: int
     * }>}>
     */
    public function conferences(): array;

    /**
     * Steuert eine Konferenz: mute, unmute, kick (je Teilnehmer-Kanal), lock, unlock (ganzer Raum).
     */
    public function conferenceAction(string $room, string $action, string $channel = ''): void;

    /**
     * Welche dieser Module Asterisk geladen hat (z. B. codec_g729).
     *
     * @param list<string> $modules Modulnamen ohne .so
     * @return array<string, bool>|null Name => geladen; null, wenn Asterisk nicht erreichbar ist
     */
    public function modulesLoaded(array $modules): ?array;
}
