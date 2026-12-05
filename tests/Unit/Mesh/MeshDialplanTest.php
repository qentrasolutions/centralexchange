<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Mesh;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PbxData;
use Cenx\Mesh\MeshSettings;
use Cenx\Provisioning\MobileProvisioning;
use Cenx\Provisioning\PhoneConfig;
use PHPUnit\Framework\TestCase;

/**
 * Asterisk-Konfiguration und Provisionierung im Knotenverbund.
 */
final class MeshDialplanTest extends TestCase
{
    private static function mesh(bool $enabled = true): MeshSettings
    {
        return MeshSettings::fromSettings([
            'mesh_enabled' => $enabled ? '1' : '0',
            'mesh_node_id' => 'graz',
            'mesh_address' => '10.0.0.11',
            'mesh_ranges' => '41',
            'mesh_key' => base64_encode(str_repeat('k', 32)),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function generate(?MeshSettings $mesh, array $guests = []): array
    {
        $extensions = [[
            'id' => 1, 'number' => '41100', 'display_name' => 'Anna', 'sip_username' => '41100',
            'sip_secret' => 'geheim1', 'outbound_permission' => 'mobile', 'voicemail_enabled' => 0,
        ]];
        $nodes = [
            ['node_id' => 'wien', 'name' => 'Wien', 'sip_host' => '10.0.0.12', 'sip_port' => 5060,
                'sip_transport' => 'udp'],
            ['node_id' => 'graz', 'name' => 'Ich', 'sip_host' => '10.0.0.11', 'sip_port' => 5060,
                'sip_transport' => 'udp'],
        ];

        return (new ConfigGenerator())->generate($extensions, [], [], [], new PbxData(
            mesh: $mesh,
            meshNodes: $nodes,
            meshGuests: $guests,
        ));
    }

    public function testUnknownNumbersAreLookedUpInAstDbWithoutReload(): void
    {
        $dialplan = self::generate(self::mesh())['extensions.conf'];

        // Nach cenx-local, damit eigene Nummern immer zuerst kommen
        self::assertMatchesRegularExpression('/include => cenx-local\n(.*\n)*include => cenx-mesh-out\n/', $dialplan);
        self::assertStringContainsString('[cenx-mesh]', $dialplan);
        self::assertStringContainsString('DB_EXISTS(cenxroute/${EXTEN:0:${CENX_L}})', $dialplan);
        self::assertStringContainsString('Dial(PJSIP/${EXTEN}@${CENX_ROUTE},,Tb(cenx-mesh-hdr^s^1(', $dialplan);
        self::assertStringContainsString('GotoIf($[${CENX_MESH_HOPS} >= 8]?loop)', $dialplan);
        self::assertStringContainsString('DEVICE_STATE(PJSIP/${CENX_ROUTE})', $dialplan);
        self::assertStringContainsString('Playback(all-circuits-busy-now&please-try-call-later,noanswer)', $dialplan);
        self::assertStringContainsString('Hangup(20)', $dialplan);
        // Von anderen Knoten: eigene Nummern, dann weiter (Mehrsprung) mit gezählten Sprüngen
        self::assertMatchesRegularExpression(
            '/\[cenx-from-node\]\ninclude => cenx-local\ninclude => cenx-mesh-transit\n/',
            $dialplan,
        );
        self::assertStringContainsString('PJSIP_HEADER(read,X-CENX-Hops)', $dialplan);
        // Gäste dürfen Notruf über die Trunks dieses Knotens
        self::assertMatchesRegularExpression('/\[cenx-from-guest\]\nexten => 112,1,Goto\(cenx-emergency,112,1\)/', $dialplan);
    }

    public function testEndpointPerKnownNodeButNotForItself(): void
    {
        $pjsip = self::generate(self::mesh())['pjsip.conf'];

        self::assertStringContainsString("[cenx-node-wien]\ntype=endpoint\ntransport=cenx-udp\ncontext=cenx-from-node", $pjsip);
        self::assertStringContainsString("[cenx-node-wien]\ntype=aor\ncontact=sip:10.0.0.12:5060\nqualify_frequency=15", $pjsip);
        self::assertStringContainsString("[cenx-node-wien-identify]\ntype=identify\nendpoint=cenx-node-wien\nmatch=10.0.0.12", $pjsip);
        self::assertStringContainsString("[cenx-mesh-auth]\ntype=auth\nauth_type=userpass\nusername=cenx-mesh\n", $pjsip);
        self::assertStringContainsString('password=' . self::mesh()->sipSecret(), $pjsip);
        self::assertStringNotContainsString('[cenx-node-graz]', $pjsip);
    }

    public function testGuestsGetEndpointsUnlessNameIsTaken(): void
    {
        $guests = [
            ['endpoint' => '42100', 'origin' => 'wien', 'number' => '42100', 'display_name' => 'Bert',
                'secret' => 'pw42100', 'srtp' => 0],
            ['endpoint' => '42100-m3', 'origin' => 'wien', 'number' => '42100', 'display_name' => 'Bert',
                'secret' => 'pw42100m', 'srtp' => 1],
            // gleicher Name wie eine eigene Nebenstelle: nicht übernehmen
            ['endpoint' => '41100', 'origin' => 'wien', 'number' => '41100', 'display_name' => 'X',
                'secret' => 'boese', 'srtp' => 0],
        ];
        $pjsip = self::generate(self::mesh(), $guests)['pjsip.conf'];

        self::assertStringContainsString("[42100]\ntype=endpoint\ncontext=cenx-from-guest", $pjsip);
        self::assertStringContainsString('callerid="Bert" <42100>', $pjsip);
        self::assertStringContainsString("[42100-m3-auth]\ntype=auth\nauth_type=userpass\nusername=42100-m3\npassword=pw42100m", $pjsip);
        self::assertMatchesRegularExpression('/\[42100-m3\]\ntype=endpoint\n(.*\n)*media_encryption=sdes\n/', $pjsip);
        self::assertStringNotContainsString('boese', $pjsip);
    }

    public function testNothingWhenSwitchedOff(): void
    {
        $files = self::generate(self::mesh(false));

        self::assertStringNotContainsString('cenx-mesh', $files['extensions.conf']);
        self::assertStringNotContainsString('cenx-node-', $files['pjsip.conf']);
        self::assertStringNotContainsString('cenx-mesh', self::generate(null)['extensions.conf']);
    }

    public function testDeskPhonesGetFallbackServer(): void
    {
        $phone = static fn (string $backup, string $transport = 'udp'): PhoneConfig => new PhoneConfig(
            mac: '001565aabbcc',
            host: '10.0.0.11',
            transport: $transport,
            number: '41100',
            displayName: 'Anna',
            username: '41100',
            secret: 'geheim1',
            keys: [],
            phonebookBase: 'https://10.0.0.11/provision/',
            provisioningHost: '10.0.0.11',
            backupHost: $backup,
        );

        $yealink = $phone('10.0.0.12')->yealink();
        self::assertStringContainsString("account.1.sip_server.2.address = 10.0.0.12\n", $yealink);
        self::assertStringContainsString("account.1.sip_server.2.port = 5060\n", $yealink);
        self::assertStringContainsString("account.1.fallback.redundancy_type = 1\n", $yealink);
        self::assertStringContainsString("account.1.sip_server.1.expires = 120\n", $yealink);
        $none = $phone('')->yealink();
        self::assertStringContainsString("account.1.sip_server.2.address = \n", $none);
        self::assertStringNotContainsString('fallback.redundancy_type', $none);

        $snom = $phone('10.0.0.12', 'tls')->snom();
        self::assertStringContainsString('<user_host idx="2" perm="">10.0.0.12:5061;transport=tls</user_host>', $snom);
        self::assertStringContainsString('<user_pass idx="2" perm="">geheim1</user_pass>', $snom);
        self::assertStringContainsString('<user_failover_identity idx="1" perm="">2</user_failover_identity>', $snom);
        self::assertStringNotContainsString('user_host idx="2"', $phone('')->snom());

        $grandstream = $phone('10.0.0.12')->grandstream();
        self::assertStringContainsString('<P2312>10.0.0.12:5060</P2312>', $grandstream);
        self::assertStringContainsString('<P32>2</P32>', $grandstream);
        self::assertStringContainsString('<P2312></P2312>', $phone('')->grandstream());
    }

    public function testLinphoneGetsSecondAccountOnFallbackNode(): void
    {
        $account = [
            'display_name' => 'Anna', 'extension' => '41100', 'username' => '41100-m1', 'password' => 'pw',
            'domain' => '10.0.0.11', 'transport' => 'udp', 'port' => 5060, 'srtp' => false,
            'server' => 'https://10.0.0.11', 'label' => 'Handy', 'carddav' => 'https://10.0.0.11/carddav/',
            'carddav_realm' => 'CENX', 'backup' => '10.0.0.12',
        ];
        $doc = simplexml_load_string(MobileProvisioning::linphoneXml($account));
        self::assertNotFalse($doc);
        $values = [];
        foreach ($doc->section as $section) {
            foreach ($section->entry as $entry) {
                $values[(string) $section['name']][(string) $entry['name']] = (string) $entry;
            }
        }
        self::assertSame('<sip:10.0.0.12:5060;transport=udp>', $values['proxy_1']['reg_proxy']);
        self::assertSame('"Anna" <sip:41100-m1@10.0.0.12>', $values['proxy_1']['reg_identity']);
        self::assertSame('10.0.0.12', $values['auth_info_2']['domain']);
        self::assertSame('pw', $values['auth_info_2']['passwd']);
        self::assertSame(['10.0.0.12:5060'], MobileProvisioning::json($account)['sip']['fallback_proxies']);

        unset($account['backup']);
        self::assertStringNotContainsString('proxy_1', MobileProvisioning::linphoneXml($account));
    }
}
