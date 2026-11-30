<?php

declare(strict_types=1);

namespace CentralExchange\Http;

final class SecurityHeaders
{
    public static function apply(Response $response, bool $https): Response
    {
        $response = $response
            ->withHeader(
                'Content-Security-Policy',
                "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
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
