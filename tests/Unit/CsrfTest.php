<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Http\ArraySession;
use CentralExchange\Http\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    public function testTokenIsStableAndValidates(): void
    {
        $csrf = new Csrf(new ArraySession());
        $token = $csrf->token();

        self::assertSame(64, strlen($token));
        self::assertSame($token, $csrf->token());
        self::assertTrue($csrf->isValid($token));
    }

    public function testRejectsMissingOrWrongToken(): void
    {
        $csrf = new Csrf(new ArraySession());
        self::assertFalse($csrf->isValid('irgendwas'), 'ohne erzeugtes Token');

        $csrf->token();
        self::assertFalse($csrf->isValid(null));
        self::assertFalse($csrf->isValid(''));
        self::assertFalse($csrf->isValid(str_repeat('0', 64)));
    }

    public function testRotateIssuesNewToken(): void
    {
        $csrf = new Csrf(new ArraySession());
        $old = $csrf->token();
        $csrf->rotate();

        self::assertFalse($csrf->isValid($old));
        self::assertNotSame($old, $csrf->token());
    }
}
