<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Network\DnsLookupResult;
use Cenx\Network\DnsResolver;
use PHPUnit\Framework\TestCase;

final class DnsResolverTest extends TestCase
{
    /**
     * Baut eine Antwort auf eine Anfrage: gleiche ID, Frage wiederholt, Antworten
     * mit Namenskompression auf die Frage.
     *
     * @param list<array{int, string}> $answers [Typ, Daten]
     */
    private static function reply(string $query, array $answers, int $rcode = 0): string
    {
        $id = substr($query, 0, 2);
        $question = substr($query, 12);
        $packet = $id . pack('nnnnn', 0x8180 | $rcode, 1, count($answers), 0, 0) . $question;
        foreach ($answers as [$type, $data]) {
            $rdata = match ($type) {
                1, 28 => (string) inet_pton($data),
                default => DnsResolver::encodeName($data),
            };
            $packet .= "\xC0\x0C" . pack('nnNn', $type, 1, 300, strlen($rdata)) . $rdata;
        }

        return $packet;
    }

    /**
     * @return array{string, int}
     */
    private static function question(string $query): array
    {
        $offset = 12;
        $labels = [];
        while (($len = ord($query[$offset])) !== 0) {
            $labels[] = substr($query, $offset + 1, $len);
            $offset += 1 + $len;
        }

        return [implode('.', $labels), unpack('n', $query, $offset + 1)[1]];
    }

    /**
     * @param array<string, array<string, list<array{int, string}>>> $zones Server => "name/typ" => Antworten
     * @param list<string> $log
     */
    private static function resolver(array $zones, array $local, array &$log = []): DnsResolver
    {
        return new DnsResolver(
            ['1.1.1.1', '8.8.8.8'],
            static function (string $server, string $packet) use ($zones, &$log): ?string {
                [$name, $type] = self::question($packet);
                $log[] = "$server $name/$type";
                if (!isset($zones[$server])) {
                    return null; // Zeitüberschreitung
                }

                return self::reply($packet, $zones[$server]["$name/$type"] ?? []);
            },
            static fn (string $domain): array => $local,
        );
    }

    public function testAsksAuthoritativeNameServerNotLocalResolver(): void
    {
        $resolver = self::resolver([
            '1.1.1.1' => [
                'qentra.com/2' => [[2, 'ns1.example-dns.net']],
                'ns1.example-dns.net/1' => [[1, '192.0.2.53']],
                'cenx.qentra.com/1' => [[1, '203.0.113.99']], // veralteter Cache
            ],
            '192.0.2.53' => [
                'cenx.qentra.com/1' => [[1, '80.123.84.158']],
            ],
        ], ['192.168.1.18']);

        $result = $resolver->lookup('cenx.qentra.com');

        self::assertSame(['80.123.84.158'], $result->addresses);
        self::assertSame(DnsLookupResult::SOURCE_AUTHORITATIVE, $result->source);
        self::assertSame('ns1.example-dns.net', $result->server);
        self::assertSame(['192.168.1.18'], $result->local);
        self::assertTrue($result->localDiffers());
    }

    public function testFollowsCname(): void
    {
        $resolver = self::resolver([
            '1.1.1.1' => [
                'firma.at/2' => [[2, 'ns.firma.at']],
                'ns.firma.at/1' => [[1, '192.0.2.1']],
                'dyn.provider.net/1' => [[1, '198.51.100.7']],
            ],
            '192.0.2.1' => [
                'tel.firma.at/1' => [[5, 'dyn.provider.net']],
            ],
        ], ['198.51.100.7']);

        $result = $resolver->lookup('tel.firma.at');

        self::assertSame(['198.51.100.7'], $result->addresses);
        self::assertFalse($result->localDiffers());
    }

    public function testFallsBackToPublicResolver(): void
    {
        // Autoritativer Server antwortet nicht: öffentlicher Resolver übernimmt.
        $resolver = self::resolver([
            '1.1.1.1' => [
                'qentra.com/2' => [[2, 'ns1.example-dns.net']],
                'ns1.example-dns.net/1' => [[1, '192.0.2.53']],
                'cenx.qentra.com/1' => [[1, '80.123.84.158']],
                'cenx.qentra.com/28' => [[28, '2001:db8::1']],
            ],
        ], []);

        $result = $resolver->lookup('cenx.qentra.com');

        self::assertSame(['80.123.84.158', '2001:db8::1'], $result->addresses);
        self::assertSame(DnsLookupResult::SOURCE_PUBLIC, $result->source);
        self::assertSame('1.1.1.1', $result->server);
    }

    public function testFallsBackToLocalResolverWhenDnsIsBlocked(): void
    {
        $log = [];
        $resolver = self::resolver([], ['192.168.1.18'], $log);

        $result = $resolver->lookup('cenx.qentra.com');

        self::assertSame(['192.168.1.18'], $result->addresses);
        self::assertSame(DnsLookupResult::SOURCE_LOCAL, $result->source);
        self::assertFalse($result->localDiffers());
        // Jeder gesperrte Server wird nur einmal versucht (kein langes Warten).
        self::assertSame(['1.1.1.1 cenx.qentra.com/2', '8.8.8.8 cenx.qentra.com/1'], $log);
    }

    public function testNoRecord(): void
    {
        $resolver = self::resolver(['1.1.1.1' => [], '8.8.8.8' => []], []);

        self::assertSame([], $resolver->lookup('gibtsnicht.example')->addresses);
    }

    public function testIpAddressIsReturnedAsIs(): void
    {
        $result = self::resolver([], [])->lookup('80.123.84.158');

        self::assertSame(['80.123.84.158'], $result->addresses);
    }

    public function testRejectsResponseWithWrongId(): void
    {
        $query = pack('nnnnnn', 1234, 0x0100, 1, 0, 0, 0) . DnsResolver::encodeName('a.example') . pack('nn', 1, 1);
        $reply = self::reply($query, [[1, '192.0.2.1']]);

        self::assertSame('192.0.2.1', DnsResolver::parse($reply, 1234)[0]['data'] ?? null);
        self::assertNull(DnsResolver::parse($reply, 4321));
        self::assertNull(DnsResolver::parse('kaputt'));
    }
}
