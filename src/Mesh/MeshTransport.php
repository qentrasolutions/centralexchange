<?php

declare(strict_types=1);

namespace Cenx\Mesh;

/**
 * Überträgt Meldungen an andere Knoten (HTTP POST). Tests reichen eine
 * eigene Umsetzung herein, die direkt mit einem anderen Knoten spricht.
 */
interface MeshTransport
{
    /**
     * Mehrere Anfragen gleichzeitig, damit ein nicht erreichbarer Nachbar die
     * anderen nicht aufhält.
     *
     * @param array<string, array{url: string, body: string}> $requests Kennung => Anfrage
     * @return array<string, array{status: int, body: string, ms: int}|null> null = keine Antwort
     */
    public function send(array $requests, int $timeoutSeconds): array;
}
