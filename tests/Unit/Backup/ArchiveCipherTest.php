<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Backup;

use Cenx\Backup\ArchiveCipher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ArchiveCipherTest extends TestCase
{
    private string $dir;
    private ArchiveCipher $cipher;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cenx-cipher-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        // Schnelle Parameter für Tests; der Dienst nutzt die libsodium-Vorgaben.
        $this->cipher = new ArchiveCipher(1, 8192);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testRoundTripAcrossSeveralChunks(): void
    {
        $plain = random_bytes(2 * 1048576 + 12345);
        file_put_contents($this->dir . '/plain', $plain);

        $this->cipher->encrypt($this->dir . '/plain', $this->dir . '/enc', 'richtig-lange-passphrase');
        self::assertTrue(ArchiveCipher::isEncrypted($this->dir . '/enc'));
        self::assertFalse(ArchiveCipher::isEncrypted($this->dir . '/plain'));
        self::assertStringNotContainsString(substr($plain, 0, 64), (string) file_get_contents($this->dir . '/enc'));

        $this->cipher->decrypt($this->dir . '/enc', $this->dir . '/out', 'richtig-lange-passphrase');
        self::assertSame($plain, file_get_contents($this->dir . '/out'));
    }

    public function testEmptyFile(): void
    {
        file_put_contents($this->dir . '/plain', '');
        $this->cipher->encrypt($this->dir . '/plain', $this->dir . '/enc', 'passphrase-123');
        $this->cipher->decrypt($this->dir . '/enc', $this->dir . '/out', 'passphrase-123');

        self::assertSame('', file_get_contents($this->dir . '/out'));
    }

    public function testWrongPassphraseIsRejected(): void
    {
        file_put_contents($this->dir . '/plain', 'geheim');
        $this->cipher->encrypt($this->dir . '/plain', $this->dir . '/enc', 'passphrase-123');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Passphrase falsch');
        try {
            $this->cipher->decrypt($this->dir . '/enc', $this->dir . '/out', 'passphrase-124');
        } finally {
            self::assertFileDoesNotExist($this->dir . '/out');
        }
    }

    public function testTruncatedArchiveIsDetected(): void
    {
        file_put_contents($this->dir . '/plain', random_bytes(1048576 + 10));
        $this->cipher->encrypt($this->dir . '/plain', $this->dir . '/enc', 'passphrase-123');
        // Den letzten Block abschneiden: ohne Ende-Markierung darf nichts als vollständig gelten.
        $data = (string) file_get_contents($this->dir . '/enc');
        file_put_contents($this->dir . '/enc', substr($data, 0, strlen($data) - (10 + 17 + 4)));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unvollständig');
        $this->cipher->decrypt($this->dir . '/enc', $this->dir . '/out', 'passphrase-123');
    }

    public function testTamperedArchiveIsDetected(): void
    {
        file_put_contents($this->dir . '/plain', str_repeat('A', 5000));
        $this->cipher->encrypt($this->dir . '/plain', $this->dir . '/enc', 'passphrase-123');
        $data = (string) file_get_contents($this->dir . '/enc');
        $data[strlen($data) - 20] = chr(ord($data[strlen($data) - 20]) ^ 1);
        file_put_contents($this->dir . '/enc', $data);

        $this->expectException(RuntimeException::class);
        $this->cipher->decrypt($this->dir . '/enc', $this->dir . '/out', 'passphrase-123');
    }
}
