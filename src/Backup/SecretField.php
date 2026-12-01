<?php

declare(strict_types=1);

namespace Cenx\Backup;

use Cenx\Security\SecretBox;
use InvalidArgumentException;
use RuntimeException;

/**
 * Speichert Geheimnisse (Passwörter der Speicherziele, Backup-Passphrase)
 * mit dem app_key verschlüsselt als Text in der Datenbank: "sb1:" + Base64.
 */
final class SecretField
{
    public const PREFIX = 'sb1:';

    public function __construct(private readonly SecretBox $box)
    {
    }

    public function seal(string $plaintext): string
    {
        return $plaintext === '' ? '' : self::PREFIX . base64_encode($this->box->encrypt($plaintext));
    }

    public function open(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (!self::isSealed($stored)) {
            throw new InvalidArgumentException('Wert ist nicht verschlüsselt gespeichert.');
        }

        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new RuntimeException('Verschlüsselter Wert ist beschädigt.');
        }

        return $this->box->decrypt($raw);
    }

    public static function isSealed(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }
}
