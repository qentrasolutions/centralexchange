<?php

declare(strict_types=1);

namespace Cenx\Network;

/**
 * Ergebnis einer DNS-Abfrage: die Adressen, wie sie das Internet sieht, woher
 * sie stammen, und (zur Info) die Auflösung über den DNS des Servers selbst.
 */
final class DnsLookupResult
{
    /** Antwort der zuständigen (autoritativen) Nameserver der Domain. */
    public const SOURCE_AUTHORITATIVE = 'authoritative';
    /** Antwort eines öffentlichen DNS-Servers (1.1.1.1, 8.8.8.8, …). */
    public const SOURCE_PUBLIC = 'public';
    /** Kein öffentlicher DNS erreichbar: Antwort des lokalen Resolvers. */
    public const SOURCE_LOCAL = 'local';
    /** Gar nicht nachgeschlagen (z. B. in Tests abgeschaltet). */
    public const SOURCE_NONE = 'none';

    /**
     * @param list<string> $addresses öffentliche Auflösung (bzw. lokale bei SOURCE_LOCAL)
     * @param list<string> $local Auflösung über den lokalen Resolver dieses Servers
     */
    public function __construct(
        public readonly array $addresses,
        public readonly string $source,
        public readonly string $server = '',
        public readonly array $local = [],
    ) {
    }

    public static function none(): self
    {
        return new self([], self::SOURCE_NONE);
    }

    public function isPublic(): bool
    {
        return $this->source === self::SOURCE_AUTHORITATIVE || $this->source === self::SOURCE_PUBLIC;
    }

    /**
     * Der lokale Resolver liefert andere Adressen als das Internet (Split-DNS
     * oder veralteter Cache). Für Let's Encrypt unerheblich, aber gut zu wissen.
     */
    public function localDiffers(): bool
    {
        if (!$this->isPublic() || $this->local === []) {
            return false;
        }
        $a = $this->local;
        $b = $this->addresses;
        sort($a);
        sort($b);

        return $a !== $b;
    }
}
