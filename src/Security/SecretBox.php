<?php

declare(strict_types=1);

namespace CentralExchange\Security;

use InvalidArgumentException;
use RuntimeException;

/**
 * Symmetrische Verschlüsselung mit dem Anwendungsschlüssel (config: app_key),
 * z. B. für TOTP-Geheimnisse. libsodium secretbox (XSalsa20-Poly1305).
 */
final class SecretBox
{
    private readonly string $key;

    public function __construct(string $base64Key)
    {
        $key = base64_decode($base64Key, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new InvalidArgumentException(
                'app_key fehlt oder ist ungültig. Neuen Schlüssel erzeugen mit: bin/cx key:generate',
            );
        }
        $this->key = $key;
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretbox_keygen());
    }

    public function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return $nonce . sodium_crypto_secretbox($plaintext, $nonce, $this->key);
    }

    public function decrypt(string $ciphertext): string
    {
        $nonce = substr($ciphertext, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = substr($ciphertext, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open($box, $nonce, $this->key);
        if ($plain === false) {
            throw new RuntimeException('Entschlüsselung fehlgeschlagen (falscher app_key?)');
        }

        return $plain;
    }

    /** Schlüsselgebundener Hash, z. B. für Wiederherstellungscodes. */
    public function mac(string $value): string
    {
        return hash_hmac('sha256', $value, $this->key);
    }
}
