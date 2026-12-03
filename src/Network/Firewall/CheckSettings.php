<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

use Cenx\Security\SecretBox;
use InvalidArgumentException;
use Throwable;

/**
 * Einstellungen der Firewall-Prüfung: öffentliche STUN-Server und die
 * optionale Gegenstelle (bin/cenx-firewall-probe auf einem fremden Rechner).
 */
final class CheckSettings
{
    public const DEFAULT_STUN = ['stun.l.google.com:19302', 'stun1.l.google.com:19302', 'stun.cloudflare.com:3478'];
    public const MIN_TOKEN_LENGTH = 16;

    /**
     * @param list<string> $stunServers host:port
     */
    public function __construct(
        public readonly array $stunServers = self::DEFAULT_STUN,
        public readonly string $probeUrl = '',
        public readonly string $probeToken = '',
        public readonly int $probeSipPort = 5060,
    ) {
        foreach ($stunServers as $server) {
            if (Stun::server($server) === null) {
                throw new InvalidArgumentException(t('Ungültiger STUN-Server: {value}', ['value' => $server]));
            }
        }
        if ($probeUrl !== '' && self::probeEndpoint($probeUrl) === null) {
            throw new InvalidArgumentException(
                t('Adresse der Gegenstelle: bitte z. B. http://prüfer.example.org:8099 eingeben.'),
            );
        }
        if ($probeUrl !== '' && strlen($probeToken) < self::MIN_TOKEN_LENGTH) {
            throw new InvalidArgumentException(
                t('Der Schlüssel der Gegenstelle muss mindestens {count} Zeichen lang sein.', [
                    'count' => self::MIN_TOKEN_LENGTH,
                ]),
            );
        }
        if ($probeSipPort < 1 || $probeSipPort > 65535) {
            throw new InvalidArgumentException(
                t('{label}: Port zwischen 1 und 65535 erwartet.', ['label' => 'SIP-ALG']),
            );
        }
    }

    public function probeConfigured(): bool
    {
        return $this->probeUrl !== '' && $this->probeToken !== '';
    }

    /**
     * @return array{scheme: string, host: string, port: int}|null
     */
    public static function probeEndpoint(string $url): ?array
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || !isset($parts['host'])) {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        if (($parts['path'] ?? '/') !== '/' && ($parts['path'] ?? '') !== '') {
            return null;
        }
        $host = trim($parts['host'], '[]');
        if (
            filter_var($host, FILTER_VALIDATE_IP) === false
            && !preg_match('/^(?=.{1,253}$)([A-Za-z0-9-]{1,63}\.)*[A-Za-z0-9-]{1,63}$/', $host)
        ) {
            return null;
        }

        return [
            'scheme' => $parts['scheme'],
            'host' => $host,
            'port' => (int) ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80)),
        ];
    }

    /**
     * @param array<string, string> $s Inhalt der Tabelle settings
     */
    public static function fromSettings(array $s, ?SecretBox $box): self
    {
        $token = '';
        $stored = (string) ($s['firewall_probe_token'] ?? '');
        if ($stored !== '' && $box !== null) {
            try {
                $raw = base64_decode($stored, true);
                $token = $raw === false ? '' : $box->decrypt($raw);
            } catch (Throwable) {
                $token = '';
            }
        }
        $stun = self::lines((string) ($s['firewall_stun_servers'] ?? ''));

        try {
            return new self(
                $stun === [] ? self::DEFAULT_STUN : $stun,
                trim((string) ($s['firewall_probe_url'] ?? '')),
                $token,
                (int) ($s['firewall_probe_sip_port'] ?? 5060),
            );
        } catch (InvalidArgumentException) {
            return new self();
        }
    }

    /**
     * @param array<string, string> $in Formularwerte
     * @param string $currentToken bleibt, wenn das Feld leer gelassen wird
     */
    public static function fromInput(array $in, string $currentToken): self
    {
        $port = trim($in['probe_sip_port'] ?? '5060');
        if (!preg_match('/^[0-9]{1,5}$/', $port)) {
            throw new InvalidArgumentException(t('{label}: bitte eine Zahl eingeben.', ['label' => 'SIP-ALG']));
        }
        $url = rtrim(trim($in['probe_url'] ?? ''), '/');
        $token = trim($in['probe_token'] ?? '');
        if ($token === '') {
            $token = $url === '' ? '' : $currentToken;
        }
        $stun = self::lines($in['stun_servers'] ?? '');

        return new self($stun === [] ? self::DEFAULT_STUN : $stun, $url, $token, (int) $port);
    }

    /**
     * @return array<string, string>
     */
    public function toSettings(SecretBox $box): array
    {
        return [
            'firewall_stun_servers' => implode("\n", $this->stunServers),
            'firewall_probe_url' => $this->probeUrl,
            'firewall_probe_token' => $this->probeToken === '' ? '' : base64_encode($box->encrypt($this->probeToken)),
            'firewall_probe_sip_port' => (string) $this->probeSipPort,
        ];
    }

    /**
     * @return list<string>
     */
    private static function lines(string $value): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }
}
