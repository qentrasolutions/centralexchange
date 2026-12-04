<?php

declare(strict_types=1);

namespace Cenx\System;

use Cenx\Network\Cidr;
use Cenx\Network\NetworkSettings;

/**
 * Übersetzt die Firewall-Einstellungen in ufw-Aufrufe (NF-SEC-05).
 *
 * CENX verwaltet die Firewall vollständig: Beim Anwenden wird ufw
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
            ['ufw', 'allow', $settings->sshPort . '/tcp', 'comment', 'CENX SSH'],
            ['ufw', 'allow', '80/tcp', 'comment', 'CENX HTTP ACME'],
        ];
        foreach (self::rule($settings->adminNets, 'tcp', '443', 'CENX Webinterface') as $rule) {
            $commands[] = $rule;
        }
        $sip = (string) $settings->sipPort;
        $tls = (string) $settings->sipTlsPort;
        foreach ([['udp', $sip], ['tcp', $sip], ['tcp', $tls]] as [$proto, $port]) {
            foreach (self::rule($settings->sipNets, $proto, $port, 'CENX SIP') as $rule) {
                $commands[] = $rule;
            }
        }
        // Sprache kommt von Telefonen und Providern mit wechselnden Adressen: immer offen.
        $commands[] = ['ufw', 'allow', $settings->rtpStart . ':' . $settings->rtpEnd . '/udp', 'comment', 'CENX RTP'];
        // Videokonferenzen: Medien der Jitsi-Videobridge, ebenfalls von überall
        if ($jitsiPort !== null && $jitsiPort >= 1024 && $jitsiPort <= 65535) {
            $commands[] = ['ufw', 'allow', $jitsiPort . '/udp', 'comment', 'CENX Jitsi'];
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
