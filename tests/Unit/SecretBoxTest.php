<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Security\SecretBox;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SecretBoxTest extends TestCase
{
    public function testEncryptDecrypt(): void
    {
        $box = new SecretBox(SecretBox::generateKey());
        $cipher = $box->encrypt('geheim');

        self::assertNotSame('geheim', $cipher);
        self::assertNotSame($cipher, $box->encrypt('geheim'), 'jede Verschlüsselung mit neuer Nonce');
        self::assertSame('geheim', $box->decrypt($cipher));
    }

    public function testWrongKeyFails(): void
    {
        $cipher = (new SecretBox(SecretBox::generateKey()))->encrypt('geheim');

        $this->expectException(RuntimeException::class);
        (new SecretBox(SecretBox::generateKey()))->decrypt($cipher);
    }

    public function testRejectsMissingKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SecretBox('');
    }
}
