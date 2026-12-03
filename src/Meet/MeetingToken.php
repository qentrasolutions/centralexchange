<?php

declare(strict_types=1);

namespace Cenx\Meet;

/**
 * Zugangstoken für genau einen Jitsi-Raum (Format von jitsi-meet-tokens).
 *
 * Prosody prüft: Signatur mit app_secret, Aussteller (iss) = app_id, Ziel
 * (sub) = Domain des Jitsi-Servers, Raum (room) = Raumname. Ohne gültiges
 * Token lässt der Server niemanden einen Raum öffnen.
 */
final class MeetingToken
{
    /** Gültig zum Betreten; ein laufendes Meeting bleibt danach bestehen. */
    public const LIFETIME = 4 * 3600;
    /**
     * Prosody prüft „nbf“ ohne Spielraum. Geht die Uhr des Jitsi-Servers etwas
     * nach (anderer Server, NTP noch nicht synchron), wäre ein frisches Token
     * sonst „noch nicht gültig“, und Jitsi fragt nach Benutzername und Passwort.
     */
    public const CLOCK_SKEW = 300;

    public static function issue(
        JitsiSettings $settings,
        string $room,
        string $displayName,
        bool $moderator,
        string $userId,
        string $email = '',
        ?int $now = null,
    ): string {
        $now ??= time();
        $user = [
            'id' => $userId,
            'name' => $displayName,
            'moderator' => $moderator ? 'true' : 'false',
        ];
        if ($email !== '') {
            $user['email'] = $email;
        }

        return Jwt::encode([
            'aud' => 'jitsi',
            'iss' => $settings->appId,
            'sub' => $settings->domain,
            'room' => strtolower($room),
            'iat' => $now,
            'nbf' => $now - self::CLOCK_SKEW,
            'exp' => $now + self::LIFETIME,
            'moderator' => $moderator,
            'context' => [
                'user' => $user,
                'features' => [
                    'livestreaming' => false,
                    'recording' => false,
                    'transcription' => false,
                    'outbound-call' => false,
                ],
            ],
        ], $settings->appSecret);
    }
}
