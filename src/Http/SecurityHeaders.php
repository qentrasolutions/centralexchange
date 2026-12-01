<?php

declare(strict_types=1);

namespace Cenx\Http;

final class SecurityHeaders
{
    public static function apply(Response $response, bool $https): Response
    {
        // Eine Seite darf eine eigene, ebenso strikte Richtlinie mitbringen
        // (der Webclient braucht connect-src für den WebSocket zu Asterisk).
        $csp = $response->header('Content-Security-Policy');
        $response = $response
            ->withHeader(
                'Content-Security-Policy',
                $csp ??
                // blob: für die Vorschau von Aufnahmen im Browser (Ansagen) und gewählten Profilbildern
                "default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; "
                . "style-src 'self'; script-src 'self'; "
                . "frame-ancestors 'none'; form-action 'self'; base-uri 'none'",
            )
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'same-origin');

        if ($https) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
