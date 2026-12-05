<?php

declare(strict_types=1);

namespace Cenx\Network;

use Cenx\Asterisk\ConfigValue;
use Cenx\Network\Firewall\CheckSettings;
use Cenx\Network\Firewall\Stun;
use InvalidArgumentException;

/**
 * NAT-, RTP- und Firewall-Einstellungen (S-03, NF-SEC-05).
 *
 * Wird sowohl vom Webinterface (als www-data) als auch vom privilegierten
 * Helfer bin/cenx-system (als root) gelesen. Deshalb validiert fromSettings()
 * jeden Wert erneut: Was in der Datenbank steht, gilt als nicht vertrauenswürdig.
 */
final class NetworkSettings
{
    public const RTP_MIN = 1024;
    public const RTP_MAX = 65535;
    public const SIP_PORT = 5060;
    public const SIP_TLS_PORT = 5061;
    /** Ports, die CENX selbst belegt und die nicht im RTP-Bereich liegen dürfen. */
    private const RESERVED_PORTS = [5038, 8088];
    /** Ports anderer Dienste auf dem Server, die SIP nicht belegen darf */
    private const BUSY_PORTS = [
        80 => 'HTTP', 443 => 'HTTPS', 3306 => 'MariaDB', 5038 => 'Asterisk AMI', 8088 => 'Asterisk HTTP',
        8089 => 'Asterisk HTTPS',
    ];

    /**
     * @param list<Cidr> $localNets   Netze, die Asterisk nicht als NAT behandelt
     * @param list<Cidr> $adminNets   Webinterface nur von hier (leer = überall)
     * @param list<Cidr> $sipNets     SIP nur von hier (leer = überall)
     * @param list<Cidr> $ignoreNets  fail2ban sperrt diese Netze nie
     */
    public function __construct(
        public readonly string $externalAddress = '',
        public readonly array $localNets = [],
        public readonly int $rtpStart = 10000,
        public readonly int $rtpEnd = 20000,
        public readonly bool $firewallEnabled = false,
        public readonly int $sshPort = 22,
        public readonly array $adminNets = [],
        public readonly array $sipNets = [],
        public readonly bool $fail2banEnabled = false,
        public readonly int $maxRetry = 5,
        public readonly int $banMinutes = 60,
        public readonly array $ignoreNets = [],
        public readonly int $sipPort = self::SIP_PORT,
        public readonly int $sipTlsPort = self::SIP_TLS_PORT,
    ) {
        if ($externalAddress !== '') {
            ConfigValue::host($externalAddress);
        }
        self::port($rtpStart, t('RTP-Start'));
        self::port($rtpEnd, t('RTP-Ende'));
        if ($rtpStart >= $rtpEnd || $rtpEnd - $rtpStart < 100) {
            throw new InvalidArgumentException(t('Der RTP-Bereich muss mindestens 100 Ports umfassen.'));
        }
        if ($rtpStart < self::RTP_MIN) {
            throw new InvalidArgumentException(t('Der RTP-Bereich muss oberhalb von 1023 liegen.'));
        }
        self::port($sipPort, t('SIP-Port'));
        self::port($sipTlsPort, t('SIP-Port für TLS'));
        if ($sipPort === $sipTlsPort) {
            throw new InvalidArgumentException(t('SIP und SIP über TLS brauchen verschiedene Ports.'));
        }
        foreach ([$sipPort, $sipTlsPort] as $port) {
            if (isset(self::BUSY_PORTS[$port]) || $port === $sshPort) {
                throw new InvalidArgumentException(t('Port {port} ist schon belegt ({service}).', [
                    'port' => $port,
                    'service' => self::BUSY_PORTS[$port] ?? 'SSH',
                ]));
            }
        }
        foreach ([...self::RESERVED_PORTS, $sipPort, $sipTlsPort] as $reserved) {
            if ($reserved >= $rtpStart && $reserved <= $rtpEnd) {
                throw new InvalidArgumentException(
                    t('Port {port} wird schon verwendet und darf nicht im RTP-Bereich liegen.', ['port' => $reserved]),
                );
            }
        }
        self::port($sshPort, t('SSH-Port'));
        if ($sshPort >= $rtpStart && $sshPort <= $rtpEnd) {
            throw new InvalidArgumentException(t('Der SSH-Port liegt im RTP-Bereich.'));
        }
        if ($maxRetry < 1 || $maxRetry > 100) {
            throw new InvalidArgumentException(t('Fehlversuche: 1 bis 100.'));
        }
        if ($banMinutes < 1 || $banMinutes > 525600) {
            throw new InvalidArgumentException(t('Sperrdauer: 1 Minute bis 1 Jahr.'));
        }
        foreach ([$localNets, $adminNets, $sipNets, $ignoreNets] as $list) {
            foreach ($list as $cidr) {
                if (!$cidr instanceof Cidr) {
                    throw new InvalidArgumentException(t('Netzliste enthält ungültige Einträge.'));
                }
            }
        }
    }

    /**
     * @param array<string, string> $s Inhalt der Tabelle settings
     */
    public static function fromSettings(array $s): self
    {
        return new self(
            externalAddress: trim($s['public_ip'] ?? ''),
            localNets: Cidr::parseList($s['nat_local_nets'] ?? ''),
            rtpStart: (int) ($s['rtp_port_start'] ?? 10000),
            rtpEnd: (int) ($s['rtp_port_end'] ?? 20000),
            firewallEnabled: ($s['firewall_enabled'] ?? '0') === '1',
            sshPort: (int) ($s['firewall_ssh_port'] ?? 22),
            adminNets: Cidr::parseList($s['firewall_admin_nets'] ?? ''),
            sipNets: Cidr::parseList($s['firewall_sip_nets'] ?? ''),
            fail2banEnabled: ($s['fail2ban_enabled'] ?? '0') === '1',
            maxRetry: (int) ($s['fail2ban_max_retry'] ?? 5),
            banMinutes: (int) ($s['fail2ban_ban_minutes'] ?? 60),
            ignoreNets: Cidr::parseList($s['fail2ban_ignore_nets'] ?? ''),
            sipPort: (int) ($s['sip_port'] ?? self::SIP_PORT),
            sipTlsPort: (int) ($s['sip_tls_port'] ?? self::SIP_TLS_PORT),
        );
    }

    /**
     * SIP-Ports aus den Einstellungen für Asterisk und die Provisionierung.
     * Ungültige Werte fallen auf 5060/5061 zurück, damit die Anlage nie ohne SIP dasteht.
     *
     * @param array<string, string> $s
     * @return array{0: int, 1: int} SIP (UDP und TCP), SIP über TLS
     */
    public static function sipPorts(array $s): array
    {
        $sip = (int) ($s['sip_port'] ?? self::SIP_PORT);
        $tls = (int) ($s['sip_tls_port'] ?? self::SIP_TLS_PORT);
        if ($sip < 1 || $sip > 65535 || $tls < 1 || $tls > 65535 || $sip === $tls) {
            return [self::SIP_PORT, self::SIP_TLS_PORT];
        }

        return [$sip, $tls];
    }

    /**
     * STUN-Server (host:port), über den Asterisk und der Browser beim
     * WebRTC-Verbindungsaufbau (ICE) ihre öffentliche Adresse erfahren.
     *
     * Steht CENX hinter NAT (öffentliche Adresse eingetragen), bietet Asterisk
     * sonst nur die interne Adresse an (z. B. 192.168.1.18). Ein Smartphone im
     * Mobilfunknetz erreicht diese nicht: Das Gespräch kommt über den WebSocket
     * zustande, aber es fließt kein Ton. Deshalb gilt dann ohne eigene Angabe
     * der erste STUN-Server der Firewall-Prüfung.
     *
     * @param array<string, string> $s Inhalt der Tabelle settings
     */
    public static function stunServer(array $s): ?string
    {
        $own = trim($s['webrtc_stun_server'] ?? '');
        if ($own !== '') {
            return self::stunHostPort((string) preg_replace('/^stun:/i', '', $own));
        }
        if (trim($s['public_ip'] ?? '') === '') {
            return null;
        }
        $lines = preg_split('/\R/', (string) ($s['firewall_stun_servers'] ?? '')) ?: [];
        foreach ([...$lines, ...CheckSettings::DEFAULT_STUN] as $line) {
            $server = self::stunHostPort($line);
            if ($server !== null) {
                return $server;
            }
        }

        return null;
    }

    private static function stunHostPort(string $value): ?string
    {
        $server = Stun::server($value);
        if ($server === null) {
            return null;
        }
        $host = str_contains($server['host'], ':') ? '[' . $server['host'] . ']' : $server['host'];

        return $host . ':' . $server['port'];
    }

    /**
     * Formulardaten prüfen. Fehlermeldungen sind für Menschen gedacht.
     *
     * @param array<string, string> $in
     * @throws InvalidArgumentException
     */
    public static function fromInput(array $in): self
    {
        $nets = static function (string $key, string $label) use ($in): array {
            try {
                return Cidr::parseList($in[$key] ?? '');
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("{$label}: {$e->getMessage()}", 0, $e);
            }
        };
        $int = static function (string $key, string $label) use ($in): int {
            $value = trim($in[$key] ?? '');
            if (!preg_match('/^[0-9]{1,6}$/', $value)) {
                throw new InvalidArgumentException(t('{label}: bitte eine Zahl eingeben.', ['label' => $label]));
            }

            return (int) $value;
        };

        $external = trim($in['external_address'] ?? '');
        if ($external !== '') {
            try {
                ConfigValue::host($external);
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException(t('Öffentliche Adresse: bitte IP-Adresse oder Hostname eingeben.'));
            }
        }

        return new self(
            externalAddress: $external,
            localNets: $nets('local_nets', t('Lokale Netze')),
            rtpStart: $int('rtp_start', t('RTP-Start')),
            rtpEnd: $int('rtp_end', t('RTP-Ende')),
            firewallEnabled: ($in['firewall_enabled'] ?? '') === '1',
            sshPort: $int('ssh_port', t('SSH-Port')),
            adminNets: $nets('admin_nets', t('Webinterface erreichbar aus')),
            sipNets: $nets('sip_nets', t('SIP erreichbar aus')),
            fail2banEnabled: ($in['fail2ban_enabled'] ?? '') === '1',
            maxRetry: $int('max_retry', t('Fehlversuche')),
            banMinutes: $int('ban_minutes', 'Sperrdauer'),
            ignoreNets: $nets('ignore_nets', 'Nie sperren'),
            // Leer: Standardports (ältere Formulare und Skripte kennen die Felder nicht)
            sipPort: trim($in['sip_port'] ?? '') === '' ? self::SIP_PORT : $int('sip_port', t('SIP-Port')),
            sipTlsPort: trim($in['sip_tls_port'] ?? '') === ''
                ? self::SIP_TLS_PORT
                : $int('sip_tls_port', t('SIP-Port für TLS')),
        );
    }

    /**
     * @return array<string, string>
     */
    public function toSettings(): array
    {
        return [
            'public_ip' => $this->externalAddress,
            'nat_local_nets' => Cidr::joinList($this->localNets),
            'rtp_port_start' => (string) $this->rtpStart,
            'rtp_port_end' => (string) $this->rtpEnd,
            'firewall_enabled' => $this->firewallEnabled ? '1' : '0',
            'firewall_ssh_port' => (string) $this->sshPort,
            'firewall_admin_nets' => Cidr::joinList($this->adminNets),
            'firewall_sip_nets' => Cidr::joinList($this->sipNets),
            'fail2ban_enabled' => $this->fail2banEnabled ? '1' : '0',
            'fail2ban_max_retry' => (string) $this->maxRetry,
            'fail2ban_ban_minutes' => (string) $this->banMinutes,
            'fail2ban_ignore_nets' => Cidr::joinList($this->ignoreNets),
            'sip_port' => (string) $this->sipPort,
            'sip_tls_port' => (string) $this->sipTlsPort,
        ];
    }

    /** Darf diese Adresse das Webinterface nach dem Anwenden noch erreichen? */
    public function adminReachableFrom(string $ip): bool
    {
        if (!$this->firewallEnabled || $this->adminNets === []) {
            return true;
        }
        foreach ($this->adminNets as $net) {
            if ($net->contains($ip)) {
                return true;
            }
        }

        return false;
    }

    private static function port(int $port, string $label): void
    {
        if ($port < 1 || $port > self::RTP_MAX) {
            throw new InvalidArgumentException(t('{label}: Port zwischen 1 und 65535 erwartet.', ['label' => $label]));
        }
    }
}
