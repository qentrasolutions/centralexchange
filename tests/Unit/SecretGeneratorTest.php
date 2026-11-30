<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Telephony\SecretGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SecretGeneratorTest extends TestCase
{
    public function testGeneratesLongUnambiguousSecrets(): void
    {
        $secret = SecretGenerator::generate();

        self::assertSame(24, strlen($secret));
        self::assertMatchesRegularExpression('/^[A-HJ-NP-Za-km-z2-9]+$/', $secret);
        self::assertNotSame($secret, SecretGenerator::generate());
    }

    public function testRejectsShortSecrets(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SecretGenerator::generate(8);
    }
}
