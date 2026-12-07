<?php

declare(strict_types=1);

namespace Tx9\Mesh;

use RuntimeException;

/**
 * Hülle für alle Nachrichten zwischen Knoten: JSON, verschlüsselt und
 * signiert mit dem Verbundschlüssel (libsodium secretbox, XSalsa20-Poly1305).
 * Wer den Schlüssel nicht hat, kann Meldungen weder lesen noch fälschen; das
 * gilt auch über HTTP oder mit selbst signierten Zertifikaten.
 *
 * Gegen das Wiedereinspielen alter Meldungen: Zeitstempel innerhalb der
 * erlaubten Abweichung, dazu prüft der Empfänger je Absender Startkennung und
 * Laufnummer (siehe MeshService).
 */
final class Envelope
{
    public const MAGIC = 'TX9-MESH/1 ';
    /** Kennung von Knoten mit älterem Stand (vor der Umbenennung), wird weiter angenommen */
    public const LEGACY_MAGIC = 'CENX-MESH/1 ';
    public const MAX_SKEW = 300;

    /**
     * @param array<string, mixed> $payload
     */
    public static function seal(array $payload, string $key, ?int $now = null): string
    {
        $payload['ts'] = $now ?? time();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return self::MAGIC . base64_encode($nonce . sodium_crypto_secretbox($json, $nonce, $key));
    }

    /**
     * @return array<string, mixed>
     * @throws RuntimeException bei falschem Schlüssel, Fälschung oder zu alter Meldung
     */
    public static function open(string $message, string $key, ?int $now = null, int $maxSkew = self::MAX_SKEW): array
    {
        if (str_starts_with($message, self::MAGIC)) {
            $body = substr($message, strlen(self::MAGIC));
        } elseif (str_starts_with($message, self::LEGACY_MAGIC)) {
            $body = substr($message, strlen(self::LEGACY_MAGIC));
        } else {
            throw new RuntimeException('Keine Meldung eines TX9-Knotens.');
        }
        $raw = base64_decode($body, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('Meldung beschädigt.');
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $key,
        );
        if ($plain === false) {
            throw new RuntimeException('Meldung nicht lesbar: anderer Verbundschlüssel oder verfälscht.');
        }
        $payload = json_decode($plain, true);
        if (!is_array($payload) || !is_int($payload['ts'] ?? null)) {
            throw new RuntimeException('Meldung ungültig.');
        }
        if (abs(($now ?? time()) - $payload['ts']) > $maxSkew) {
            throw new RuntimeException('Uhrzeit weicht zu stark ab (mehr als ' . $maxSkew . ' s).');
        }

        return $payload;
    }
}
