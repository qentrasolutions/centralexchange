<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Telephony\ExtensionNumber;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExtensionNumberTest extends TestCase
{
    public function testAcceptsValidNumbers(): void
    {
        self::assertSame('100', ExtensionNumber::validate('100', 3));
        self::assertSame('2001', ExtensionNumber::validate('2001', 4));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function invalidNumbers(): array
    {
        return [
            'Notruf 112' => ['112', 3],
            'Notruf 144' => ['144', 3],
            'führende Null' => ['012', 3],
            'Buchstaben' => ['1a2', 3],
            'zu lang' => ['1000', 3],
            'zu kurz' => ['10', 3],
            'leer' => ['', 3],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function testRejectsInvalidNumbers(string $number, int $length): void
    {
        $this->expectException(InvalidArgumentException::class);
        ExtensionNumber::validate($number, $length);
    }
}
