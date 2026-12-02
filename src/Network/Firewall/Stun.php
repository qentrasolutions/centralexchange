<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

/**
 * Minimaler STUN-Client (RFC 5389, Binding Request) für die Firewall-Prüfung.
 *
 * Fragt öffentliche STUN-Server, unter welcher Adresse und welchem Port sie
 * den Server sehen. Mehrere Server über denselben lokalen Socket zeigen, ob
 * der Router die Zuordnung beibehält (gut für SIP) oder je Ziel einen neuen
 * Port vergibt (symmetrisches NAT, schlecht für SIP und RTP).
 */
final class Stun
{
    public const MAGIC_COOKIE = 0x2112A442;
    private const BINDING_REQUEST = 0x0001;
    private const BINDING_SUCCESS = 0x0101;
    private const ATTR_MAPPED_ADDRESS = 0x0001;
    private const ATTR_XOR_MAPPED_ADDRESS = 0x0020;
    /** Ältere Server senden XOR-MAPPED-ADDRESS noch unter dieser Nummer. */
    private const ATTR_XOR_MAPPED_ADDRESS_OLD = 0x8020;

    /** Binding Request mit der angegebenen 12-Byte-Transaktions-ID. */
    public static function request(string $transactionId): string
    {
        return pack('nnN', self::BINDING_REQUEST, 0, self::MAGIC_COOKIE) . $transactionId;
    }

    /**
     * Antwort auswerten.
     *
     * @return array{ip: string, port: int}|null null, wenn es keine passende Erfolgsantwort ist
     */
    public static function parse(string $packet, string $transactionId): ?array
    {
        if (strlen($packet) < 20) {
            return null;
        }
        $head = unpack('ntype/nlength/Ncookie', substr($packet, 0, 8));
        if (
            !is_array($head) || $head['type'] !== self::BINDING_SUCCESS
            || $head['cookie'] !== self::MAGIC_COOKIE || substr($packet, 8, 12) !== $transactionId
            || strlen($packet) < 20 + $head['length']
        ) {
            return null;
        }

        $mapped = null;
        $offset = 20;
        $end = 20 + $head['length'];
        while ($offset + 4 <= $end) {
            $attr = unpack('ntype/nlength', substr($packet, $offset, 4));
            if (!is_array($attr)) {
                break;
            }
            $value = substr($packet, $offset + 4, $attr['length']);
            if (in_array($attr['type'], [self::ATTR_XOR_MAPPED_ADDRESS, self::ATTR_XOR_MAPPED_ADDRESS_OLD], true)) {
                $address = self::address($value, $transactionId, true);
                if ($address !== null) {
                    return $address;
                }
            } elseif ($attr['type'] === self::ATTR_MAPPED_ADDRESS) {
                $mapped ??= self::address($value, $transactionId, false);
            }
            // Attribute sind auf 4 Byte aufgefüllt
            $offset += 4 + $attr['length'] + ((4 - $attr['length'] % 4) % 4);
        }

        return $mapped;
    }

    /**
     * Einen STUN-Server in der Form host:port lesen (ohne Port: 3478).
     *
     * @return array{host: string, port: int}|null
     */
    public static function server(string $value): ?array
    {
        $value = trim($value);
        if (!preg_match('/^([A-Za-z0-9.-]{1,253}|\[[0-9A-Fa-f:.]+\])(?::([0-9]{1,5}))?$/', $value, $m)) {
            return null;
        }
        $port = isset($m[2]) ? (int) $m[2] : 3478;
        if ($port < 1 || $port > 65535) {
            return null;
        }

        return ['host' => trim($m[1], '[]'), 'port' => $port];
    }

    /**
     * @return array{ip: string, port: int}|null
     */
    private static function address(string $value, string $transactionId, bool $xor): ?array
    {
        if (strlen($value) < 8) {
            return null;
        }
        $family = ord($value[1]);
        $port = unpack('n', substr($value, 2, 2))[1] ?? 0;
        if ($family === 0x01) {
            $raw = substr($value, 4, 4);
            $key = pack('N', self::MAGIC_COOKIE);
        } elseif ($family === 0x02 && strlen($value) >= 20) {
            $raw = substr($value, 4, 16);
            $key = pack('N', self::MAGIC_COOKIE) . $transactionId;
        } else {
            return null;
        }
        if ($xor) {
            $port ^= self::MAGIC_COOKIE >> 16;
            $raw ^= $key;
        }
        $ip = inet_ntop($raw);

        return $ip === false ? null : ['ip' => $ip, 'port' => $port];
    }
}
