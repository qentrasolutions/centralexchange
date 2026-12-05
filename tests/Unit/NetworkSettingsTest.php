<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Network\NetworkSettings;
use Cenx\System\Fail2banConfig;
use Cenx\System\FirewallPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NetworkSettingsTest extends TestCase
{
    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private static function input(array $overrides = []): array
    {
        return $overrides + [
            'external_address' => 'tel.firma.at',
            'local_nets' => "192.168.0.0/16\n10.0.0.0/8",
            'rtp_start' => '10000',
            'rtp_end' => '20000',
            'firewall_enabled' => '1',
            'ssh_port' => '22',
            'admin_nets' => '192.168.0.0/16',
            'sip_nets' => '',
            'fail2ban_enabled' => '1',
            'max_retry' => '5',
            'ban_minutes' => '60',
            'ignore_nets' => '192.168.0.0/16',
        ];
    }

    public function testRoundTripThroughSettings(): void
    {
        $settings = NetworkSettings::fromInput(self::input());
        $stored = $settings->toSettings();

        self::assertSame('192.168.0.0/16, 10.0.0.0/8', $stored['nat_local_nets']);
        self::assertSame('tel.firma.at', $stored['public_ip']);
        self::assertEquals($settings, NetworkSettings::fromSettings($stored));
    }

    public function testDefaultsWithoutStoredValues(): void
    {
        $settings = NetworkSettings::fromSettings([]);
        self::assertSame(10000, $settings->rtpStart);
        self::assertFalse($settings->firewallEnabled);
        self::assertTrue($settings->adminReachableFrom('198.51.100.1'));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalid(): iterable
    {
        yield 'RTP-Bereich verkehrt' => [['rtp_start' => '20000', 'rtp_end' => '10000']];
        yield 'RTP-Bereich zu klein' => [['rtp_start' => '10000', 'rtp_end' => '10050']];
        yield 'RTP über SIP-Port' => [['rtp_start' => '5000', 'rtp_end' => '6000']];
        yield 'SSH im RTP-Bereich' => [['ssh_port' => '12000']];
        yield 'Port keine Zahl' => [['ssh_port' => '22; rm']];
        yield 'Netz ungültig' => [['admin_nets' => '192.168.0.0/40']];
        yield 'Adresse mit Zeilenumbruch' => [['external_address' => "1.2.3.4\nbind=0.0.0.0"]];
        yield 'Fehlversuche 0' => [['max_retry' => '0']];
        yield 'SIP-Ports gleich' => [['sip_port' => '5070', 'sip_tls_port' => '5070']];
        yield 'SIP auf HTTPS' => [['sip_port' => '443']];
        yield 'SIP auf SSH' => [['sip_port' => '2222', 'ssh_port' => '2222']];
        yield 'SIP im RTP-Bereich' => [['sip_port' => '15000']];
        yield 'TLS im RTP-Bereich' => [['sip_tls_port' => '10000']];
        yield 'SIP-Port zu groß' => [['sip_port' => '70000']];
        yield 'SIP-Port keine Zahl' => [['sip_port' => '5060x']];
    }

    /**
     * @param array<string, string> $overrides
     */
    #[DataProvider('invalid')]
    public function testRejectsInvalidInput(array $overrides): void
    {
        $this->expectException(InvalidArgumentException::class);
        NetworkSettings::fromInput(self::input($overrides));
    }

    public function testCustomSipPorts(): void
    {
        $settings = NetworkSettings::fromInput(self::input(['sip_port' => '5070', 'sip_tls_port' => '5071']));
        $stored = $settings->toSettings();
        self::assertSame('5070', $stored['sip_port']);
        self::assertSame('5071', $stored['sip_tls_port']);
        self::assertSame([5070, 5071], NetworkSettings::sipPorts($stored));
        self::assertEquals($settings, NetworkSettings::fromSettings($stored));

        $commands = array_map(static fn (array $c): string => implode(' ', $c), FirewallPlan::commands($settings));
        self::assertContains('ufw allow 5070/udp comment CENX SIP', $commands);
        self::assertContains('ufw allow 5070/tcp comment CENX SIP', $commands);
        self::assertContains('ufw allow 5071/tcp comment CENX SIP', $commands);
        self::assertNotContains('ufw allow 5060/udp comment CENX SIP', $commands);
        self::assertStringContainsString("port = 5070,5071\n", Fail2banConfig::render($settings));

        // Ohne Angabe die Standardports, kaputte Werte in der Datenbank ebenso
        self::assertSame(5060, NetworkSettings::fromInput(self::input())->sipPort);
        self::assertSame([5060, 5061], NetworkSettings::sipPorts([]));
        self::assertSame([5060, 5061], NetworkSettings::sipPorts(['sip_port' => '5070', 'sip_tls_port' => '5070']));
    }

    public function testManipulatedDatabaseValuesAreRejectedToo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        NetworkSettings::fromSettings(['firewall_admin_nets' => '0.0.0.0/0 && reboot']);
    }

    public function testLockoutCheck(): void
    {
        $settings = NetworkSettings::fromInput(self::input());
        self::assertTrue($settings->adminReachableFrom('192.168.1.20'));
        self::assertFalse($settings->adminReachableFrom('203.0.113.50'));

        $off = NetworkSettings::fromInput(self::input(['firewall_enabled' => '']));
        self::assertTrue($off->adminReachableFrom('203.0.113.50'));
    }

    public function testFirewallPlan(): void
    {
        $commands = array_map(
            static fn (array $c): string => implode(' ', $c),
            FirewallPlan::commands(NetworkSettings::fromInput(self::input())),
        );

        self::assertSame('ufw --force reset', $commands[0]);
        self::assertSame('ufw --force enable', end($commands));
        self::assertContains('ufw default deny incoming', $commands);
        self::assertContains('ufw allow 22/tcp comment CENX SSH', $commands);
        self::assertContains('ufw allow proto tcp from 192.168.0.0/16 to any port 443 comment CENX Webinterface', $commands);
        self::assertContains('ufw allow 5060/udp comment CENX SIP', $commands);
        self::assertContains('ufw allow 5061/tcp comment CENX SIP', $commands);
        self::assertContains('ufw allow 10000:20000/udp comment CENX RTP', $commands);
        self::assertNotContains('ufw allow 443/tcp comment CENX Webinterface', $commands);
    }

    public function testDisabledFirewallIsOnlySwitchedOff(): void
    {
        $plan = FirewallPlan::commands(NetworkSettings::fromInput(self::input(['firewall_enabled' => ''])));
        self::assertSame([['ufw', '--force', 'disable']], $plan);
    }

    public function testFail2banJail(): void
    {
        $jail = Fail2banConfig::render(NetworkSettings::fromInput(self::input(['ssh_port' => '2222'])));

        self::assertStringContainsString("[asterisk]\nenabled = true\nport = 5060,5061\nbackend = auto\n", $jail);
        self::assertStringNotContainsString('[sshd]', $jail);
        self::assertStringContainsString('bantime = 60m', $jail);
        self::assertStringContainsString('ignoreip = 127.0.0.1/8 ::1 192.168.0.0/16', $jail);
        self::assertStringContainsString('/var/log/asterisk/security.log', $jail);
    }

    public function testStunServerForWebrtc(): void
    {
        self::assertNull(NetworkSettings::stunServer([]), 'ohne NAT kein STUN');
        self::assertSame('stun.l.google.com:19302', NetworkSettings::stunServer(['public_ip' => '203.0.113.10']));
        self::assertSame('stun.example.at:3478', NetworkSettings::stunServer([
            'public_ip' => '203.0.113.10',
            'firewall_stun_servers' => "kaputt wert\nstun.example.at",
        ]));
        self::assertSame('stun.example.at:5349', NetworkSettings::stunServer(['webrtc_stun_server' => 'stun:stun.example.at:5349']));
        self::assertNull(NetworkSettings::stunServer(['webrtc_stun_server' => "stun:x\nstunaddr=evil"]));
    }
}
