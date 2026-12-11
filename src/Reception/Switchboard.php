<?php

declare(strict_types=1);

namespace Tx9\Reception;

use InvalidArgumentException;
use PDO;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Pbx\PbxEngine;

/**
 * Vermittlungsplatz für den Empfang: laufende Gespräche je Nebenstelle und
 * Weiterverbinden, Parken und Auflegen über die Anlage (AMI). Das klappt
 * unabhängig davon, ob der Empfang im Browser oder am Tischtelefon spricht.
 *
 * Kanäle heißen PJSIP/<Endpunkt>-<8 Hexziffern>; Endpunkte einer Nebenstelle
 * sind <SIP-Benutzer> (Tischtelefon), <SIP-Benutzer>-web (Webclient) und
 * <SIP-Benutzer>-m<id> (Smartphones).
 */
final class Switchboard
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PbxEngine $engine,
    ) {
    }

    /**
     * Nebenstelle (Nummer) zu einem Kanalnamen; null bei Trunks, Local-Kanälen usw.
     *
     * @param array<string, string> $endpoints SIP-Benutzer => Nebenstelle
     */
    public static function extensionOf(string $channel, array $endpoints): ?string
    {
        if (preg_match('#^PJSIP/(.+)-[0-9a-f]{8}$#', $channel, $m) !== 1) {
            return null;
        }
        $endpoint = $m[1];
        if (isset($endpoints[$endpoint])) {
            return $endpoints[$endpoint];
        }
        if (preg_match('/^(.+)-(?:web|m\d+)$/', $endpoint, $m) === 1 && isset($endpoints[$m[1]])) {
            return $endpoints[$m[1]];
        }

        return null;
    }

    /**
     * @return array<string, string> Endpunkt (SIP-Benutzer) => Nebenstelle
     */
    private function endpoints(): array
    {
        $out = [];
        $rows = $this->pdo->query('SELECT number, sip_username FROM extensions WHERE enabled = 1')->fetchAll();
        foreach ($rows as $row) {
            $out[ConfigGenerator::endpointName($row)] = (string) $row['number'];
        }

        return $out;
    }

    /**
     * Laufende Gespräche: eigene (zum Vermitteln) und je Nebenstelle das Gegenüber
     * (für die Kacheln „im Gespräch mit …“).
     *
     * @return array{mine: list<array<string, mixed>>, busy: array<string, array{with: string, duration: int}>}
     */
    public function calls(?string $myNumber): array
    {
        $endpoints = $this->endpoints();
        $names = [];
        $rows = $this->pdo->query('SELECT number, display_name FROM extensions WHERE enabled = 1')->fetchAll();
        foreach ($rows as $row) {
            $names[(string) $row['number']] = (string) $row['display_name'];
        }
        $mine = [];
        $busy = [];
        foreach ($this->engine->channels() as $channel) {
            $number = self::extensionOf((string) $channel['channel'], $endpoints);
            if ($number === null) {
                continue;
            }
            $otherNumber = (string) $channel['connected_number'];
            $otherName = (string) $channel['connected_name'];
            if ($otherName === '' && isset($names[$otherNumber])) {
                $otherName = $names[$otherNumber];
            }
            $with = $otherName !== '' && $otherName !== $otherNumber
                ? trim($otherName . ' ' . $otherNumber)
                : $otherNumber;
            if (!isset($busy[$number]) || (int) $channel['duration'] > $busy[$number]['duration']) {
                $busy[$number] = ['with' => $with, 'duration' => (int) $channel['duration']];
            }
            if ($myNumber !== null && $number === $myNumber) {
                $mine[] = [
                    'channel' => (string) $channel['channel'],
                    'state' => match ((string) $channel['state']) {
                        'Up' => 'up',
                        'Ringing', 'Ring' => 'ringing',
                        default => 'dialing',
                    },
                    'number' => $otherNumber,
                    'name' => $otherName,
                    'duration' => (int) $channel['duration'],
                    'bridged' => (string) $channel['bridge'] !== '',
                ];
            }
        }

        return ['mine' => $mine, 'busy' => $busy];
    }

    /**
     * Gehört der Kanal zur Nebenstelle? Nur dann darf der Empfang ihn vermitteln.
     */
    public function owns(string $channel, string $myNumber): bool
    {
        return self::extensionOf($channel, $this->endpoints()) === $myNumber;
    }

    /**
     * Gegenseite des eigenen Gesprächs an $target weiterverbinden (oder mit dem
     * Park-Code parken).
     */
    public function transfer(string $channel, string $myNumber, string $target): void
    {
        $target = (string) preg_replace('/[\s\/()-]/', '', $target);
        if (preg_match('/^[0-9*#]{1,32}$/', $target) !== 1) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $target]));
        }
        $this->guard($channel, $myNumber);
        $this->engine->blindTransfer($channel, 'tx9-internal', $target);
    }

    public function hangup(string $channel, string $myNumber): void
    {
        $this->guard($channel, $myNumber);
        $this->engine->hangup($channel);
    }

    private function guard(string $channel, string $myNumber): void
    {
        if (!$this->owns($channel, $myNumber)) {
            throw new InvalidArgumentException(t('Dieses Gespräch ist nicht (mehr) Ihres.'));
        }
    }
}
