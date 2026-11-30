<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\View\View;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ViewTest extends TestCase
{
    public function testEscapesHtml(): void
    {
        self::assertSame('&lt;script&gt;&quot;x&quot;&#039;', View::escape('<script>"x"\''));
        self::assertSame('&lt;b&gt;', e('<b>'));
    }

    public function testRejectsTemplatePathTraversal(): void
    {
        $this->expectException(RuntimeException::class);
        (new View(dirname(__DIR__, 2) . '/templates'))->render('../config/config.example');
    }

    public function testFormatBytes(): void
    {
        self::assertSame('512 B', format_bytes(512));
        self::assertSame('1,5 KB', format_bytes(1536));
        self::assertSame('2,0 GB', format_bytes(2 * 1024 ** 3));
        self::assertSame('–', format_bytes(null));
    }
}
