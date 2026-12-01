<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Branding\Logo;
use Cenx\Telephony\BusinessHours;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TelephonyHelpersTest extends TestCase
{
    public function testEasterAndAustrianHolidays(): void
    {
        self::assertSame('2025-04-20', BusinessHours::easterSunday(2025)->format('Y-m-d'));
        self::assertSame('2026-04-05', BusinessHours::easterSunday(2026)->format('Y-m-d'));

        $holidays = BusinessHours::austrianHolidays(2026);
        self::assertContains('2026-04-06', $holidays); // Ostermontag
        self::assertContains('2026-05-14', $holidays); // Christi Himmelfahrt
        self::assertContains('2026-06-04', $holidays); // Fronleichnam
        self::assertContains('2026-10-26', $holidays); // Nationalfeiertag
        self::assertCount(13, $holidays);
    }

    public function testParseRanges(): void
    {
        self::assertSame([['08:00', '12:00'], ['13:00', '17:30']], BusinessHours::parseRanges('8:00-12:00, 13.00-17:30'));
        self::assertSame([], BusinessHours::parseRanges(''));
        $this->expectException(InvalidArgumentException::class);
        BusinessHours::parseRanges('17:00-08:00');
    }

    public function testLogoFormatIsDetectedFromContent(): void
    {
        self::assertSame('image/png', Logo::detect("\x89PNG\r\n\x1a\nrest"));
        self::assertSame('image/jpeg', Logo::detect("\xff\xd8\xff\xe0rest"));
        self::assertSame('image/svg+xml', Logo::detect('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>'));
        self::assertNull(Logo::detect('<html><body>kein Bild</body></html>'));
        self::assertNull(Logo::detect('GIF'));
    }

    public function testDurationHelper(): void
    {
        self::assertSame('0:00', cenx_duration(0));
        self::assertSame('1:05', cenx_duration(65));
        self::assertSame('1:01:01', cenx_duration(3661));
    }
}
