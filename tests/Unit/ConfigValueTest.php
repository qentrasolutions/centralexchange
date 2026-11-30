<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Asterisk\ConfigValue;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ConfigValueTest extends TestCase
{
    public function testTextStripsControlCharsAndEscapesSemicolon(): void
    {
        self::assertSame('a b\; c', ConfigValue::text("a\nb; c"));
        self::assertSame("Anna 'A'", ConfigValue::text('Anna "A"'));
    }

    public function testHostAcceptsNamesAndIps(): void
    {
        self::assertSame('sip.example.at', ConfigValue::host('sip.example.at'));
        self::assertSame('192.0.2.1', ConfigValue::host('192.0.2.1'));
        self::assertSame('2001:db8::1', ConfigValue::host('2001:db8::1'));
    }

    public function testHostRejectsInjection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConfigValue::host("sip.example.at\n[evil]");
    }

    public function testNumber(): void
    {
        self::assertSame('+4312345', ConfigValue::number('+4312345'));
        $this->expectException(InvalidArgumentException::class);
        ConfigValue::number('12a');
    }

    public function testCodecs(): void
    {
        self::assertSame('alaw,g722', ConfigValue::codecs(' ALAW , g722 '));
        $this->expectException(InvalidArgumentException::class);
        ConfigValue::codecs('alaw;rm -rf');
    }
}
