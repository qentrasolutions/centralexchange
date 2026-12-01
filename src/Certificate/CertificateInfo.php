<?php

declare(strict_types=1);

namespace Cenx\Certificate;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Was im aktuell eingesetzten Zertifikat steht (Apache und Asterisk nutzen dasselbe).
 */
final class CertificateInfo
{
    /**
     * @param list<string> $names Domains aus dem Zertifikat (Subject Alternative Name)
     */
    public function __construct(
        public readonly string $subject,
        public readonly array $names,
        public readonly string $issuer,
        public readonly DateTimeImmutable $validFrom,
        public readonly DateTimeImmutable $validTo,
        public readonly bool $selfSigned,
    ) {
    }

    public static function fromFile(string $path): ?self
    {
        if (!is_readable($path)) {
            return null;
        }

        return self::fromPem((string) file_get_contents($path));
    }

    public static function fromPem(string $pem): ?self
    {
        // Bei einer Kette (fullchain.pem) zählt das erste Zertifikat.
        if (!preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $pem, $m)) {
            return null;
        }
        $data = @openssl_x509_parse($m[0]);
        if (!is_array($data)) {
            return null;
        }

        $names = [];
        foreach (explode(',', (string) ($data['extensions']['subjectAltName'] ?? '')) as $entry) {
            $entry = trim($entry);
            if (str_starts_with($entry, 'DNS:')) {
                $names[] = strtolower(substr($entry, 4));
            }
        }
        $subject = (string) ($data['subject']['CN'] ?? '');
        $issuer = trim(((string) ($data['issuer']['O'] ?? '')) . ' ' . ((string) ($data['issuer']['CN'] ?? '')));
        $utc = new DateTimeZone('UTC');

        return new self(
            $subject,
            $names === [] && $subject !== '' ? [strtolower($subject)] : $names,
            $issuer,
            (new DateTimeImmutable('@' . (int) $data['validFrom_time_t']))->setTimezone($utc),
            (new DateTimeImmutable('@' . (int) $data['validTo_time_t']))->setTimezone($utc),
            ($data['subject'] ?? null) == ($data['issuer'] ?? null),
        );
    }

    public function isLetsEncrypt(): bool
    {
        return str_contains($this->issuer, "Let's Encrypt") || str_contains($this->issuer, '(STAGING)');
    }

    public function covers(string $domain): bool
    {
        return in_array(strtolower($domain), $this->names, true);
    }

    public function daysLeft(DateTimeImmutable $now = new DateTimeImmutable()): int
    {
        return (int) floor(($this->validTo->getTimestamp() - $now->getTimestamp()) / 86400);
    }
}
