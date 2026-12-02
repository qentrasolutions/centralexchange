<?php

declare(strict_types=1);

namespace Cenx\Network;

use Closure;

/**
 * Schlägt Domains so nach, wie sie das Internet sieht – unabhängig vom DNS,
 * der auf diesem Server eingestellt ist. Der lokale Resolver kennt in vielen
 * Netzen eine interne Adresse (Split-DNS, Router, Cache) und taugt deshalb
 * nicht, um zu prüfen, ob Let's Encrypt oder ein Telefon von außen den Server
 * findet.
 *
 * Reihenfolge:
 *  1. die zuständigen Nameserver der Domain direkt (keine Caches dazwischen),
 *  2. öffentliche Resolver (Cloudflare, Google, Quad9),
 *  3. der lokale Resolver, falls ausgehendes DNS (UDP 53) gesperrt ist.
 *
 * Bewusst ohne Abhängigkeiten: ein minimaler DNS-Client über UDP (RFC 1035).
 */
final class DnsResolver
{
    public const PUBLIC_SERVERS = ['1.1.1.1', '8.8.8.8', '9.9.9.9'];

    private const TYPE_A = 1;
    private const TYPE_NS = 2;
    private const TYPE_CNAME = 5;
    private const TYPE_AAAA = 28;
    private const MAX_CNAME_HOPS = 8;

    /** @var Closure(string, string, float): ?string */
    private readonly Closure $transport;

    /** @var Closure(string): list<string> */
    private readonly Closure $localResolve;

    /** @var array<string, true> Server, die nicht geantwortet haben (nicht erneut warten) */
    private array $unreachable = [];

    /**
     * @param list<string> $publicServers
     * @param (Closure(string, string, float): ?string)|null $transport Server, Anfrage, Timeout => Antwort (für Tests)
     * @param (Closure(string): list<string>)|null $localResolve Domain => Adressen über den lokalen Resolver
     */
    public function __construct(
        private readonly array $publicServers = self::PUBLIC_SERVERS,
        ?Closure $transport = null,
        ?Closure $localResolve = null,
        private readonly float $timeout = 1.5,
    ) {
        $this->transport = $transport ?? self::udp(...);
        $this->localResolve = $localResolve ?? self::systemResolve(...);
    }

    public function lookup(string $domain): DnsLookupResult
    {
        $domain = strtolower(rtrim(trim($domain), '.'));
        if ($domain === '') {
            return DnsLookupResult::none();
        }
        if (filter_var($domain, FILTER_VALIDATE_IP) !== false) {
            return new DnsLookupResult([$domain], DnsLookupResult::SOURCE_PUBLIC);
        }

        $local = ($this->localResolve)($domain);

        $authoritative = $this->authoritative($domain);
        if ($authoritative !== null) {
            [$addresses, $nameserver] = $authoritative;

            return new DnsLookupResult($addresses, DnsLookupResult::SOURCE_AUTHORITATIVE, $nameserver, $local);
        }

        foreach ($this->publicServers as $server) {
            $addresses = $this->addresses($server, $domain, true);
            if ($addresses !== null) {
                return new DnsLookupResult($addresses, DnsLookupResult::SOURCE_PUBLIC, $server, $local);
            }
        }

        return new DnsLookupResult($local, DnsLookupResult::SOURCE_LOCAL, '', $local);
    }

    /**
     * Fragt die für die Domain zuständigen Nameserver direkt. Liefert
     * [Adressen, Nameserver] oder null, wenn das nicht klappt (dann übernimmt
     * ein öffentlicher Resolver).
     *
     * @return array{list<string>, string}|null
     */
    private function authoritative(string $domain): ?array
    {
        $resolver = $this->publicServers[0] ?? null;
        if ($resolver === null) {
            return null;
        }

        // Zone suchen: vom vollen Namen nach oben, bis es NS-Einträge gibt.
        $labels = explode('.', $domain);
        $nameservers = [];
        for ($i = 0; $i < count($labels) - 1 && $nameservers === []; $i++) {
            $zone = implode('.', array_slice($labels, $i));
            $answer = $this->query($resolver, $zone, self::TYPE_NS, true);
            if ($answer === null) {
                return null;
            }
            foreach ($answer as $record) {
                if ($record['type'] === self::TYPE_NS && strtolower($record['name']) === $zone) {
                    $nameservers[] = $record['data'];
                }
            }
        }

        foreach (array_slice($nameservers, 0, 3) as $nameserver) {
            $ns = $this->addresses($resolver, $nameserver, true, [self::TYPE_A]);
            foreach ($ns ?? [] as $nsIp) {
                $answer = $this->addresses($nsIp, $domain, false);
                if ($answer !== null) {
                    return [$answer, $nameserver];
                }
            }
        }

        return null;
    }

    /**
     * A- und AAAA-Einträge eines Namens bei einem Server; CNAMEs, die der
     * Server nicht selbst auflöst, werden über den öffentlichen Resolver
     * verfolgt. null, wenn der Server nicht antwortet.
     *
     * @param list<int> $types
     * @return list<string>|null
     */
    private function addresses(
        string $server,
        string $name,
        bool $recursive,
        array $types = [self::TYPE_A, self::TYPE_AAAA],
    ): ?array {
        $addresses = [];
        foreach ($types as $type) {
            $target = $name;
            $current = $server;
            $rd = $recursive;
            for ($hop = 0; $hop < self::MAX_CNAME_HOPS; $hop++) {
                $answer = $this->query($current, $target, $type, $rd);
                if ($answer === null) {
                    return null;
                }
                $found = false;
                $cname = null;
                foreach ($answer as $record) {
                    if ($record['type'] === $type) {
                        $addresses[] = $record['data'];
                        $found = true;
                    } elseif ($record['type'] === self::TYPE_CNAME) {
                        $cname = $record['data'];
                    }
                }
                if ($found || $cname === null) {
                    break;
                }
                // CNAME zeigt evtl. in eine fremde Zone: dort weiter über einen Resolver.
                $target = $cname;
                $current = $this->publicServers[0] ?? $server;
                $rd = true;
            }
        }

        return array_values(array_unique($addresses));
    }

    /**
     * Eine DNS-Anfrage. Liefert die Einträge des Answer-Abschnitts, eine leere
     * Liste bei NXDOMAIN/keinen Daten, null bei Zeitüberschreitung oder Fehler.
     *
     * @return list<array{name: string, type: int, data: string}>|null
     */
    private function query(string $server, string $name, int $type, bool $recursive): ?array
    {
        $id = random_int(0, 0xFFFF);
        $packet = pack('nnnnnn', $id, $recursive ? 0x0100 : 0x0000, 1, 0, 0, 0)
            . self::encodeName($name)
            . pack('nn', $type, 1);

        if (isset($this->unreachable[$server])) {
            return null;
        }
        $response = ($this->transport)($server, $packet, $this->timeout);
        if ($response === null || strlen($response) < 12) {
            $this->unreachable[$server] = true;

            return null;
        }

        return self::parse($response, $id);
    }

    /**
     * @return list<array{name: string, type: int, data: string}>|null
     */
    public static function parse(string $response, ?int $expectedId = null): ?array
    {
        if (strlen($response) < 12) {
            return null;
        }
        /** @var array{id: int, flags: int, qd: int, an: int} $header */
        $header = unpack('nid/nflags/nqd/nan', $response);
        if (($expectedId !== null && $header['id'] !== $expectedId) || ($header['flags'] & 0x8000) === 0) {
            return null;
        }
        $rcode = $header['flags'] & 0x000F;
        if ($rcode === 3) {
            return []; // NXDOMAIN: gültige Antwort, nur ohne Eintrag
        }
        if ($rcode !== 0) {
            return null; // SERVFAIL, REFUSED, …: nächsten Server versuchen
        }

        $offset = 12;
        for ($i = 0; $i < $header['qd']; $i++) {
            if (self::readName($response, $offset) === null) {
                return null;
            }
            $offset += 4;
        }

        $records = [];
        for ($i = 0; $i < $header['an']; $i++) {
            $name = self::readName($response, $offset);
            if ($name === null || $offset + 10 > strlen($response)) {
                return null;
            }
            /** @var array{type: int, class: int, ttl: int, len: int} $rr */
            $rr = unpack('ntype/nclass/Nttl/nlen', $response, $offset);
            $offset += 10;
            if ($offset + $rr['len'] > strlen($response)) {
                return null;
            }
            $rdata = substr($response, $offset, $rr['len']);
            $data = match ($rr['type']) {
                self::TYPE_A => $rr['len'] === 4 ? (string) inet_ntop($rdata) : null,
                self::TYPE_AAAA => $rr['len'] === 16 ? (string) inet_ntop($rdata) : null,
                self::TYPE_NS, self::TYPE_CNAME => self::readNameAt($response, $offset),
                default => null,
            };
            $offset += $rr['len'];
            if ($data !== null && $data !== '') {
                $records[] = ['name' => $name, 'type' => $rr['type'], 'data' => $data];
            }
        }

        return $records;
    }

    public static function encodeName(string $name): string
    {
        $encoded = '';
        foreach (explode('.', rtrim($name, '.')) as $label) {
            if ($label === '') {
                continue;
            }
            $label = substr($label, 0, 63);
            $encoded .= chr(strlen($label)) . $label;
        }

        return $encoded . "\0";
    }

    private static function readNameAt(string $packet, int $offset): ?string
    {
        return self::readName($packet, $offset);
    }

    /**
     * Liest einen (ggf. komprimierten) Namen und setzt $offset hinter ihn.
     */
    private static function readName(string $packet, int &$offset): ?string
    {
        $labels = [];
        $pos = $offset;
        $jumped = false;
        $length = strlen($packet);
        for ($guard = 0; $guard < 128; $guard++) {
            if ($pos >= $length) {
                return null;
            }
            $len = ord($packet[$pos]);
            if ($len === 0) {
                if (!$jumped) {
                    $offset = $pos + 1;
                }

                return strtolower(implode('.', $labels));
            }
            if (($len & 0xC0) === 0xC0) {
                if ($pos + 1 >= $length) {
                    return null;
                }
                if (!$jumped) {
                    $offset = $pos + 2;
                }
                $pos = (($len & 0x3F) << 8) | ord($packet[$pos + 1]);
                $jumped = true;
                continue;
            }
            if ($pos + 1 + $len > $length) {
                return null;
            }
            $labels[] = substr($packet, $pos + 1, $len);
            $pos += 1 + $len;
        }

        return null;
    }

    private static function udp(string $server, string $packet, float $timeout): ?string
    {
        $host = str_contains($server, ':') ? '[' . $server . ']' : $server;
        $socket = @stream_socket_client('udp://' . $host . ':53', $errno, $error, $timeout);
        if ($socket === false) {
            return null;
        }
        try {
            stream_set_timeout($socket, (int) $timeout, (int) (($timeout - floor($timeout)) * 1_000_000));
            if (@fwrite($socket, $packet) !== strlen($packet)) {
                return null;
            }
            $response = @fread($socket, 4096);
            $meta = stream_get_meta_data($socket);

            return ($response === false || $response === '' || $meta['timed_out']) ? null : $response;
        } finally {
            fclose($socket);
        }
    }

    /**
     * @return list<string>
     */
    private static function systemResolve(string $domain): array
    {
        $records = @dns_get_record($domain, DNS_A | DNS_AAAA) ?: [];
        $ips = [];
        foreach ($records as $record) {
            $ips[] = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
        }

        return array_values(array_unique(array_filter($ips)));
    }
}
