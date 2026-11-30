<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Asterisk\NumberClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NumberClassTest extends TestCase
{
    /**
     * @return array<string, array{string, NumberClass}>
     */
    public static function numbers(): array
    {
        return [
            'Wien Festnetz' => ['0151234567', NumberClass::National],
            'Ortsgespräch' => ['5123456', NumberClass::National],
            'Mobil' => ['06641234567', NumberClass::Mobile],
            'Deutschland' => ['00491701234567', NumberClass::International],
            'Mehrwert 0900' => ['0900123456', NumberClass::Premium],
            'Mehrwert 0939' => ['0939123456', NumberClass::Premium],
            'Servicenummer 0800' => ['0800123456', NumberClass::National],
        ];
    }

    #[DataProvider('numbers')]
    public function testClassify(string $number, NumberClass $expected): void
    {
        self::assertSame($expected, NumberClass::classify($number));
    }

    public function testLevelsAreOrdered(): void
    {
        $levels = array_map(static fn (NumberClass $c): int => $c->level(), NumberClass::cases());
        self::assertSame([0, 1, 2, 3, 4], $levels);
    }
}
