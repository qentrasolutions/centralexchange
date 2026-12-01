<?php

declare(strict_types=1);

namespace Cenx\Meet;

use InvalidArgumentException;

/**
 * JSON Web Token mit HS256, wie es Jitsi Meet mit dem Paket jitsi-meet-tokens
 * (Prosody, mod_auth_token) erwartet. Bewusst klein statt einer Bibliothek:
 * nur Signieren und Prüfen mit einem gemeinsamen Geheimnis.
 */
final class Jwt
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * @param array<string, mixed> $claims
     */
    public static function encode(array $claims, string $secret): string
    {
        if ($secret === '') {
            throw new InvalidArgumentException('Kein Geheimnis für das Token.');
        }
        $segments = [
            self::base64url((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT'])),
            self::base64url(json_encode($claims, self::JSON_FLAGS)),
        ];
        $segments[] = self::base64url(hash_hmac('sha256', implode('.', $segments), $secret, true));

        return implode('.', $segments);
    }

    /**
     * Prüft Signatur und Ablaufzeit und gibt die Angaben zurück, sonst null.
     *
     * @return array<string, mixed>|null
     */
    public static function decode(string $token, string $secret, ?int $now = null): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $secret === '') {
            return null;
        }
        $header = json_decode((string) self::unbase64url($parts[0]), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            return null;
        }
        $expected = self::base64url(hash_hmac('sha256', $parts[0] . '.' . $parts[1], $secret, true));
        if (!hash_equals($expected, $parts[2])) {
            return null;
        }
        $claims = json_decode((string) self::unbase64url($parts[1]), true);
        if (!is_array($claims)) {
            return null;
        }
        $now ??= time();
        if (isset($claims['exp']) && (int) $claims['exp'] < $now) {
            return null;
        }
        if (isset($claims['nbf']) && (int) $claims['nbf'] > $now) {
            return null;
        }

        return $claims;
    }

    private static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function unbase64url(string $data): string|false
    {
        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
