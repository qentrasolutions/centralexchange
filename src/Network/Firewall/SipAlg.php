<?php

declare(strict_types=1);

namespace Tx9\Network\Firewall;

/**
 * Erkennung von SIP-ALG im Router.
 *
 * TX9 schickt der Gegenstelle ein SIP-INVITE, in dem die interne Adresse
 * des Servers steht (Via, Contact, SDP). Die Gegenstelle schickt base64-kodiert
 * zurück, was bei ihr angekommen ist. Hat ein Router unterwegs Zeilen
 * umgeschrieben, arbeitet dort ein SIP-ALG. Das stört Asterisk fast immer
 * (einseitige Sprache, Gespräche brechen nach 30 Sekunden ab) und sollte im
 * Router abgeschaltet werden.
 */
final class SipAlg
{
    /** Zeilen, die ein ALG typischerweise umschreibt. */
    private const WATCHED = ['via', 'contact', 'from', 'call-id', 'o=', 'c=', 'm=', 'content-length'];

    public static function invite(
        string $localIp,
        int $localPort,
        string $probeHost,
        int $probePort,
        int $rtpPort,
        string $tag,
    ): string {
        $id = bin2hex(random_bytes(8));
        $sdp = "v=0\r\n"
            . "o=- 1 1 IN IP4 {$localIp}\r\n"
            . "s=TX9\r\n"
            . "c=IN IP4 {$localIp}\r\n"
            . "t=0 0\r\n"
            . "m=audio {$rtpPort} RTP/AVP 0 8\r\n"
            . "a=sendrecv\r\n";

        return "INVITE sip:alg-test@{$probeHost}:{$probePort} SIP/2.0\r\n"
            . "Via: SIP/2.0/UDP {$localIp}:{$localPort};branch=z9hG4bK{$id};rport\r\n"
            . "Max-Forwards: 70\r\n"
            . "From: <sip:tx9@{$localIp}:{$localPort}>;tag={$id}\r\n"
            . "To: <sip:alg-test@{$probeHost}:{$probePort}>\r\n"
            . "Call-ID: {$id}@{$localIp}\r\n"
            . "CSeq: 1 INVITE\r\n"
            . "Contact: <sip:tx9@{$localIp}:{$localPort}>\r\n"
            . "X-Tx9-Probe: {$tag}\r\n"
            . "X-Cenx-Probe: {$tag}\r\n" // Gegenstellen mit älterem Stand (vor der Umbenennung)
            . "User-Agent: TX9\r\n"
            . "Content-Type: application/sdp\r\n"
            . 'Content-Length: ' . strlen($sdp) . "\r\n"
            . "\r\n"
            . $sdp;
    }

    /**
     * Die Antwort der Gegenstelle auslesen.
     *
     * @return string|null was bei der Gegenstelle ankam, oder null, wenn die Antwort kein Echo enthält
     */
    public static function echoFrom(string $response): ?string
    {
        if (!preg_match('/^X-(?:Tx9|Cenx)-Echo:[ \t]*([A-Za-z0-9+\/=]+)[ \t\r]*$/mi', $response, $m)) {
            return null;
        }
        $decoded = base64_decode($m[1], true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * Welche relevanten Zeilen hat jemand unterwegs verändert?
     *
     * @return list<array{sent: string, received: string}>
     */
    public static function differences(string $sent, string $received): array
    {
        $a = self::watched($sent);
        $b = self::watched($received);
        $changes = [];
        $count = max(count($a), count($b));
        for ($i = 0; $i < $count; $i++) {
            if (($a[$i] ?? '') !== ($b[$i] ?? '')) {
                $changes[] = ['sent' => $a[$i] ?? '', 'received' => $b[$i] ?? ''];
            }
        }

        return $changes;
    }

    /**
     * @return list<string>
     */
    private static function watched(string $message): array
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $message) ?: [] as $line) {
            $lower = strtolower(ltrim($line));
            foreach (self::WATCHED as $prefix) {
                $match = str_ends_with($prefix, '=') ? str_starts_with($lower, $prefix)
                    : str_starts_with($lower, $prefix . ':');
                if ($match) {
                    $lines[] = trim($line);
                    break;
                }
            }
        }

        return $lines;
    }
}
