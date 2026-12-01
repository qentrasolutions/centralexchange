<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Network\Cidr;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CidrTest extends TestCase
{
    public function testNormalizesHostBitsAndSingleAddresses(): void
    {
        self::assertSame('192.168.1.0/24', (string) Cidr::parse('192.168.1.77/24'));
        self::assertSame('10.0.0.5/32', (string) Cidr::parse('10.0.0.5'));
        self::assertSame('2001:db8::/32', (string) Cidr::parse('2001:db8:1::/32'));
    }

    public function testContains(): void
    {
        $net = Cidr::parse('192.168.0.0/16');
        self::assertTrue($net->contains('192.168.44.3'));
        self::assertFalse($net->contains('192.169.0.1'));
        self::assertFalse($net->contains('::1'));
        self::assertTrue(Cidr::parse('0.0.0.0/0')->contains('203.0.113.9'));
        self::assertTrue(Cidr::parse('2001:db8::/32')->contains('2001:db8:ffff::1'));
    }

    public function testListParsingDeduplicates(): void
    {
        $list = Cidr::parseList("192.168.0.0/16, 10.0.0.0/8\n192.168.5.0/16;  ");
        self::assertSame('192.168.0.0/16, 10.0.0.0/8', Cidr::joinList($list));
        self::assertSame([], Cidr::parseList('  '));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function invalid(): iterable
    {
        yield ['192.168.0.0/33'];
        yield ['192.168.0'];
        yield ['10.0.0.0/8/1'];
        yield ['10.0.0.0/-1'];
        yield ["10.0.0.0/8\nfoo"];
        yield ['example.at'];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalid(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        Cidr::parseList($value);
    }
}
