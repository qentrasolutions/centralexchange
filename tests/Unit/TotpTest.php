<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Security\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    /** Testgeheimnis aus RFC 6238 Anhang B ("12345678901234567890"). */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /**
     * @return array<string, array{int, string}>
     */
    public static function rfcVectors(): array
    {
        // RFC 6238 liefert 8 Stellen; die letzten 6 sind der 6-stellige Code.
        return [
            'T=59' => [59, '287082'],
            'T=1111111109' => [1111111109, '081804'],
            'T=1234567890' => [1234567890, '005924'],
            'T=2000000000' => [2000000000, '279037'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function testMatchesRfc6238(int $time, string $expected): void
    {
        self::assertSame($expected, Totp::code(self::RFC_SECRET, Totp::timestep($time)));
    }

    public function testBase32RoundTrip(): void
    {
        self::assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));
        self::assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));

        $secret = Totp::generateSecret();
        self::assertSame(32, strlen($secret));
        self::assertSame(20, strlen(Totp::base32Decode($secret)));
    }

    public function testVerifyAllowsOneStepClockDrift(): void
    {
        $now = 1_800_000_000;
        $previous = Totp::code(self::RFC_SECRET, Totp::timestep($now) - 1);
        $tooOld = Totp::code(self::RFC_SECRET, Totp::timestep($now) - 2);

        self::assertSame(Totp::timestep($now) - 1, Totp::verify(self::RFC_SECRET, $previous, $now));
        self::assertNull(Totp::verify(self::RFC_SECRET, $tooOld, $now));
    }

    public function testVerifyRejectsReuseAndGarbage(): void
    {
        $now = 1_800_000_000;
        $code = Totp::code(self::RFC_SECRET, Totp::timestep($now));

        self::assertNull(Totp::verify(self::RFC_SECRET, $code, $now, Totp::timestep($now)));
        self::assertNull(Totp::verify(self::RFC_SECRET, 'abcdef', $now));
        self::assertNull(Totp::verify(self::RFC_SECRET, '', $now));
        self::assertNotNull(Totp::verify(self::RFC_SECRET, substr($code, 0, 3) . ' ' . substr($code, 3), $now));
    }

    public function testProvisioningUri(): void
    {
        self::assertSame(
            'otpauth://totp/CentralExchange%3Aanna?secret=ABC&issuer=CentralExchange&algorithm=SHA1&digits=6&period=30',
            Totp::provisioningUri('CentralExchange', 'anna', 'ABC'),
        );
    }
}
