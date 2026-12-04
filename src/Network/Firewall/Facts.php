<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

use Cenx\Network\Cidr;

/**
 * Rohdaten einer Firewall-Prüfung. Gesammelt von FirewallCheck (Netzwerk),
 * bewertet von Evaluator (reine Funktion, gut testbar).
 */
final class Facts
{
    /** Adresse der Netzwerkkarte, über die der Server ins Internet geht */
    public ?string $localIp = null;

    /** @var list<array{server: string, ip?: string, port?: int, error?: string}> */
    public array $stun = [];

    /** Eingetragene öffentliche Adresse (Einstellungen > Netzwerk), evtl. Hostname */
    public string $configuredExternal = '';
    /** @var list<string> */
    public array $configuredExternalIps = [];
    /** @var list<Cidr> */
    public array $localNets = [];
    /** @var list<Cidr> SIP nur aus diesen Netzen (leer = überall) */
    public array $sipNets = [];
    public bool $firewallManaged = false;

    public string $fqdn = '';
    /** @var list<string> */
    public array $fqdnIps = [];

    public int $rtpStart = 10000;
    public int $rtpEnd = 20000;
    public int $sipPort = 5060;
    public int $sipTlsPort = 5061;

    /** @var array<string, bool> Dienst => hört lokal (sip-udp, sip-tcp, sip-tls, http, https) */
    public array $local = [];

    /** Inhalt von /.well-known/acme-challenge/cenx-id, wenn vorhanden */
    public ?string $marker = null;
    /** SHA-256-Fingerabdruck des eingesetzten Zertifikats */
    public ?string $tlsFingerprint = null;

    public bool $probeConfigured = false;
    public ?string $probeError = null;
    /** Adresse, unter der die Gegenstelle die Anfrage von CENX gesehen hat */
    public ?string $probeSeenIp = null;
    /** Adresse, die die Gegenstelle geprüft hat */
    public ?string $probeTarget = null;
    /** @var array<string, array<string, mixed>> Ergebnisse der Gegenstelle je Prüfung */
    public array $probe = [];

    /** @var list<int> */
    public array $rtpTested = [];
    /** @var list<int> */
    public array $rtpReceived = [];

    /** SIP-ALG: null = nicht geprüft */
    public ?string $algError = null;
    public bool $algTested = false;
    public bool $algReply = false;
    /** @var list<array{sent: string, received: string}> */
    public array $algChanges = [];

    /** Erste öffentliche Adresse laut STUN */
    public function publicIp(): ?string
    {
        foreach ($this->stun as $answer) {
            if (isset($answer['ip'])) {
                return $answer['ip'];
            }
        }

        return null;
    }
}
