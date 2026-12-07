<?php

declare(strict_types=1);

namespace Tx9\System;

use Tx9\Network\Cidr;
use Tx9\Network\NetworkSettings;

/**
 * Übersetzt die Firewall-Einstellungen in ufw-Aufrufe (NF-SEC-05).
 *
 * TX9 verwaltet die Firewall vollständig: Beim Anwenden wird ufw
 * zurückgesetzt und neu aufgebaut. SSH bleibt immer offen, damit sich
 * niemand aussperrt; Port 80 bleibt offen für Let's Encrypt.
 */
final class FirewallPlan
{
    /**
     * @param int|null $jitsiPort UDP-Port der Jitsi-Videobridge, wenn Jitsi hier läuft
     * @return list<list<string>> Befehle als Argumentlisten (ohne Shell)
     */
    public static function commands(NetworkSettings $settings, ?int $jitsiPort = null): array
    {
        if (!$settings->firewallEnabled) {
            return [['ufw', '--force', 'disable']];
        }

        $commands = [
            ['ufw', '--force', 'reset'],
            ['ufw', 'default', 'deny', 'incoming'],
            ['ufw', 'default', 'allow', 'outgoing'],
            ['ufw', 'allow', $settings->sshPort . '/tcp', 'comment', 'TX9 SSH'],
            ['ufw', 'allow', '80/tcp', 'comment', 'TX9 HTTP ACME'],
        ];
        foreach (self::rule($settings->adminNets, 'tcp', '443', 'TX9 Webinterface') as $rule) {
            $commands[] = $rule;
        }
        $sip = (string) $settings->sipPort;
        $tls = (string) $settings->sipTlsPort;
        foreach ([['udp', $sip], ['tcp', $sip], ['tcp', $tls]] as [$proto, $port]) {
            foreach (self::rule($settings->sipNets, $proto, $port, 'TX9 SIP') as $rule) {
                $commands[] = $rule;
            }
        }
        // Sprache kommt von Telefonen und Providern mit wechselnden Adressen: immer offen.
        $commands[] = ['ufw', 'allow', $settings->rtpStart . ':' . $settings->rtpEnd . '/udp', 'comment', 'TX9 RTP'];
        // Videokonferenzen: Medien der Jitsi-Videobridge, ebenfalls von überall
        if ($jitsiPort !== null && $jitsiPort >= 1024 && $jitsiPort <= 65535) {
            $commands[] = ['ufw', 'allow', $jitsiPort . '/udp', 'comment', 'TX9 Jitsi'];
        }
        $commands[] = ['ufw', '--force', 'enable'];

        return $commands;
    }

    /**
     * @param list<Cidr> $nets
     * @return list<list<string>>
     */
    private static function rule(array $nets, string $proto, string $port, string $comment): array
    {
        if ($nets === []) {
            return [['ufw', 'allow', "{$port}/{$proto}", 'comment', $comment]];
        }

        return array_map(
            static fn (Cidr $net): array => [
                'ufw', 'allow', 'proto', $proto, 'from', (string) $net, 'to', 'any', 'port', $port,
                'comment', $comment,
            ],
            $nets,
        );
    }
}
