<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

/**
 * Ein Einzelergebnis der Gegenstelle, mit festen Typen statt eines losen Arrays.
 * Die Werte stammen von außen und werden nur angezeigt, nie ausgeführt.
 */
final class ProbeResultView
{
    private function __construct(
        public readonly bool $reachable,
        public readonly bool $tls,
        public readonly ?int $status,
        public readonly string $body,
        public readonly string $fingerprint,
        public readonly string $response,
        public readonly string $error,
    ) {
    }

    /**
     * @param array<string, mixed> $r
     */
    public static function from(array $r): self
    {
        $text = static fn (string $key, int $max): string => is_scalar($r[$key] ?? null)
            ? mb_substr(trim((string) $r[$key]), 0, $max)
            : '';

        return new self(
            ($r['reachable'] ?? false) === true,
            ($r['tls'] ?? false) === true,
            is_int($r['status'] ?? null) ? $r['status'] : null,
            $text('body', 512),
            preg_replace('/[^0-9a-f]/', '', strtolower($text('fingerprint', 128))) ?? '',
            $text('response', 120),
            $text('error', 200),
        );
    }
}
