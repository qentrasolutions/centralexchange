<?php

declare(strict_types=1);

namespace CentralExchange\Telephony;

use InvalidArgumentException;

/**
 * Erzeugt starke SIP-Passwörter (NF-SEC-02). Nur Zeichen, die sich auf
 * Telefontastaturen und in Provisionierungsdateien problemlos eingeben lassen.
 */
final class SecretGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    public static function generate(int $length = 24): string
    {
        if ($length < 16) {
            throw new InvalidArgumentException('SIP-Passwörter brauchen mindestens 16 Zeichen.');
        }

        $max = strlen(self::ALPHABET) - 1;
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::ALPHABET[random_int(0, $max)];
        }

        return $secret;
    }
}
