<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit\Branding;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tx9\Branding\Branding;

final class BrandingTest extends TestCase
{
    public function testSafeUrls(): void
    {
        self::assertTrue(Branding::isSafeUrl('https://intranet.example.at/a?b=c'));
        self::assertTrue(Branding::isSafeUrl('http://10.0.0.5'));
        self::assertTrue(Branding::isSafeUrl('/reports'));
        self::assertFalse(Branding::isSafeUrl('//evil.example'));
        self::assertFalse(Branding::isSafeUrl('javascript:alert(1)'));
        self::assertFalse(Branding::isSafeUrl('https://a.example/"onmouseover='));
        self::assertFalse(Branding::isSafeUrl('ftp://files.example'));
    }

    public function testNormalizeSkipsEmptyRowsAndHidesHelpWithoutUrl(): void
    {
        $v = Branding::normalize([
            'title' => " Muster\n GmbH ",
            'display' => 'both',
            'buttons' => ['design', 'help', 'bogus'],
            'help_url' => '',
            'links' => [['label' => '', 'url' => ''], ['label' => 'Wiki', 'url' => '/wiki', 'place' => 'x']],
        ]);
        self::assertSame('Muster GmbH', $v['title']);
        self::assertSame(['design' => true, 'theme' => false, 'language' => false, 'help' => false], $v['buttons']);
        self::assertSame([['label' => 'Wiki', 'url' => '/wiki', 'place' => 'both']], $v['links']);
    }

    public function testNormalizeRejectsTooManyLinks(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Branding::normalize([
            'display' => 'logo',
            'links' => array_fill(0, Branding::MAX_LINKS + 1, ['label' => 'A', 'url' => '/a', 'place' => 'both']),
        ]);
    }

    public function testNormalizeRejectsUnknownDisplay(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Branding::normalize(['display' => 'banner']);
    }
}
