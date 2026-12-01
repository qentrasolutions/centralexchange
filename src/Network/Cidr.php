<?php

declare(strict_types=1);

namespace Cenx\Network;

use InvalidArgumentException;

/**
 * Netz in CIDR-Schreibweise (IPv4 oder IPv6), z. B. 192.168.0.0/16.
 * Eine einzelne Adresse ohne Präfix gilt als /32 bzw. /128.
 */
final class Cidr
{
    private function __construct(
        private readonly string $network,
        public readonly int $prefix,
        public readonly bool $ipv6,
    ) {
    }

    public static function parse(string $value): self
    {
        $value = trim($value);
        $parts = explode('/', $value);
        if (count($parts) > 2 || filter_var($parts[0], FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException(t('Ungültiges Netz: {value}', ['value' => $value]));
        }

        $binary = (string) inet_pton($parts[0]);
        $ipv6 = strlen($binary) === 16;
        $max = $ipv6 ? 128 : 32;
        if (isset($parts[1])) {
            if (!preg_match('/^[0-9]{1,3}$/', $parts[1]) || (int) $parts[1] > $max) {
                throw new InvalidArgumentException(t('Ungültiges Präfix in {value}', ['value' => $value]));
            }
            $prefix = (int) $parts[1];
        } else {
            $prefix = $max;
        }

        // Hostbits nullen, damit 192.168.1.7/24 zu 192.168.1.0/24 wird.
        return new self(self::mask($binary, $prefix), $prefix, $ipv6);
    }

    /**
     * Liest eine Liste, getrennt durch Komma, Leerzeichen oder Zeilenumbruch.
     *
     * @return list<self>
     * @throws InvalidArgumentException beim ersten ungültigen Eintrag
     */
    public static function parseList(string $value): array
    {
        $items = preg_split('/[\s,;]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $result = [];
        foreach ($items as $item) {
            $cidr = self::parse($item);
            $result[(string) $cidr] = $cidr;
        }

        return array_values($result);
    }

    /**
     * @param list<self> $list
     */
    public static function joinList(array $list): string
    {
        return implode(', ', array_map('strval', $list));
    }

    public function contains(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $binary = (string) inet_pton($ip);
        if ((strlen($binary) === 16) !== $this->ipv6) {
            return false;
        }

        return self::mask($binary, $this->prefix) === $this->network;
    }

    public function __toString(): string
    {
        return inet_ntop($this->network) . '/' . $this->prefix;
    }

    private static function mask(string $binary, int $prefix): string
    {
        $out = '';
        foreach (str_split($binary) as $i => $byte) {
            $bits = max(0, min(8, $prefix - $i * 8));
            $out .= chr(ord($byte) & (0xFF << (8 - $bits)) & 0xFF);
        }

        return $out;
    }
}
