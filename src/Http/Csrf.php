<?php

declare(strict_types=1);

namespace CentralExchange\Http;

/**
 * Synchronizer-Token gegen CSRF (NF-SEC-07). Jedes POST-Formular trägt das
 * Token im Feld "_csrf", JSON-Aufrufe im Header X-CSRF-Token.
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public function isValid(?string $candidate): bool
    {
        $token = $this->session->get(self::SESSION_KEY);

        return is_string($token) && $token !== '' && is_string($candidate) && hash_equals($token, $candidate);
    }

    public function rotate(): void
    {
        $this->session->remove(self::SESSION_KEY);
    }
}
