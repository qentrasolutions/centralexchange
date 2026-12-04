<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PagingGenerator;
use Cenx\Asterisk\PbxData;
use Cenx\Provisioning\PhoneConfig;
use Cenx\Telephony\FeatureCodes;
use Cenx\Telephony\Paging;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PagingDialplanTest extends TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private static function extensions(): array
    {
        $base = ['outbound_permission' => 'mobile', 'voicemail_enabled' => 0, 'sip_secret' => 'x'];

        return [
            ['id' => 1, 'number' => '201', 'display_name' => 'Anna', 'sip_username' => 'e201'] + $base,
            ['id' => 2, 'number' => '202', 'display_name' => 'Ben', 'sip_username' => 'e202',
                'mobile_devices' => [['id' => 7, 'secret' => 'y']]] + $base,
            ['id' => 3, 'number' => '203', 'display_name' => 'Cleo', 'sip_username' => 'e203',
                'do_not_disturb' => 1] + $base,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function group(array $overrides = []): array
    {
        return $overrides + [
            'id' => 4, 'name' => 'Alle Telefone', 'number' => '800', 'mode' => Paging::UNICAST, 'duplex' => 0,
            'skip_busy' => 1, 'tone' => 1, 'max_seconds' => 90, 'multicast_address' => null,
            'multicast_port' => null, 'codec' => 'g722', 'include_soft' => 1, 'priority' => 5,
            'members' => [1, 2, 3], 'senders' => [],
        ];
    }

    /**
     * @param list<array<string, mixed>> $groups
     * @param array<string, string> $settings
     */
    private static function dialplan(array $groups, array $settings = []): string
    {
        return (new ConfigGenerator())->generate(
            self::extensions(),
            [],
            [],
            $settings,
            new PbxData(pagingGroups: $groups),
        )['extensions.conf'];
    }

    private static function context(string $dialplan, string $name): string
    {
        $start = strpos($dialplan, "[{$name}]");
        self::assertNotFalse($start, "Kontext {$name} fehlt");
        $end = strpos($dialplan, "\n[", $start + 1);

        return substr($dialplan, $start, $end === false ? null : $end - $start);
    }

    public function testUnicastPagesEveryDeviceExceptTheSpeakerAndDnd(): void
    {
        $plan = self::dialplan([self::group()]);

        self::assertStringContainsString("exten => 800,1,Goto(cenx-page-4,s,1)\n", self::context($plan, 'cenx-local'));
        $page = self::context($plan, 'cenx-page-4');
        self::assertStringContainsString(" same => n,Set(TIMEOUT(absolute)=90)\n", $page);
        self::assertStringContainsString(
            ' same => n,ExecIf($["${FILTER(0123456789,${CENX_EXTENSION})}" != "201"]'
                . "?Set(CENX_PAGE=\${CENX_PAGE}&PJSIP/e201&PJSIP/e201-web))\n",
            $page,
        );
        self::assertStringContainsString('&PJSIP/e202&PJSIP/e202-web&PJSIP/e202-m7))', $page);
        self::assertStringNotContainsString('e203', $page, '„Nicht stören“ bekommt keine Durchsage');
        self::assertStringContainsString(
            " same => n,Page(\${CENX_PAGE:1},isb(cenx-autoanswer^page^1),20)\n",
            $page,
        );
        self::assertStringContainsString(" same => n(empty),Congestion(3)\n", $page);
    }

    public function testDuplexWithoutToneAndNotSkippingBusy(): void
    {
        $page = self::context(
            self::dialplan([self::group(['duplex' => 1, 'tone' => 0, 'skip_busy' => 0])]),
            'cenx-page-4',
        );

        self::assertStringContainsString('Page(${CENX_PAGE:1},idqb(cenx-autoanswer^page^1),20)', $page);
    }

    public function testOnlyListedSendersMayPage(): void
    {
        $page = self::context(self::dialplan([self::group(['senders' => [2]])]), 'cenx-page-4');

        self::assertStringContainsString(
            ' same => n,GotoIf($["${FILTER(0123456789,${CENX_EXTENSION})}" = "202"]?allowed)' . "\n"
                . " same => n,Answer()\n same => n,Playback(access-denied)\n",
            $page,
        );
    }

    public function testMulticastSendsOnceAndCallsOnlyBrowsersAndApps(): void
    {
        $group = self::group([
            'mode' => Paging::MULTICAST, 'multicast_address' => '239.255.10.1', 'multicast_port' => 10000,
            'codec' => 'alaw', 'duplex' => 1,
        ]);
        $page = self::context(self::dialplan([$group]), 'cenx-page-4');

        self::assertStringContainsString(
            " same => n,Set(CENX_PAGE=&MulticastRTP/basic/239.255.10.1:10000//c(alaw))\n",
            $page,
        );
        self::assertStringContainsString('Set(CENX_PAGE=${CENX_PAGE}&PJSIP/e201-web))', $page);
        self::assertStringContainsString('Set(CENX_PAGE=${CENX_PAGE}&PJSIP/e202-web&PJSIP/e202-m7))', $page);
        self::assertStringNotContainsString('&PJSIP/e201&', $page);
        // Kein s (Multicast hat keinen Gerätezustand) und kein d (nur eine Richtung)
        self::assertStringContainsString('Page(${CENX_PAGE:1},ib(cenx-autoanswer^page^1),20)', $page);

        $deskOnly = self::context(self::dialplan([['include_soft' => 0] + $group]), 'cenx-page-4');
        self::assertStringNotContainsString('PJSIP/', $deskOnly);
    }

    public function testIntercomCodeReachesExtensionsAndPagingGroups(): void
    {
        $plan = self::dialplan([self::group()]);

        self::assertStringContainsString(
            "exten => _*55X.,1,Set(CENX_IC_TARGET=\${FILTER(0123456789,\${EXTEN:3})})\n"
                . " same => n,Goto(cenx-intercom,s,1)\n",
            self::context($plan, 'cenx-internal'),
        );
        $intercom = self::context($plan, 'cenx-intercom');
        self::assertStringContainsString('"${CENX_IC_TARGET}" = "${FILTER(0123456789,${CENX_EXTENSION})}"]?denied)', $intercom);
        self::assertStringContainsString('DIALPLAN_EXISTS(cenx-intercom-target,${CENX_IC_TARGET},1)', $intercom);

        $targets = self::context($plan, 'cenx-intercom-target');
        self::assertStringContainsString(
            "exten => 201,1,NoOp(Gegensprechen mit 201)\n"
                . " same => n,Dial(PJSIP/e201&PJSIP/e201-web,20,ib(cenx-autoanswer^intercom^1))\n",
            $targets,
        );
        self::assertStringContainsString("exten => 203,1,NoOp(Gegensprechen mit 203)\n same => n,Busy(5)\n", $targets);
        self::assertStringContainsString("exten => 800,1,Goto(cenx-page-4,s,1)\n", $targets);
    }

    public function testIntercomCodeIsConfigurable(): void
    {
        $plan = self::dialplan([], ['feature_code_intercom' => '#7']);

        self::assertStringContainsString('exten => _#7X.,1,Set(CENX_IC_TARGET=${FILTER(0123456789,${EXTEN:2})})', $plan);
        self::assertSame('*55', FeatureCodes::DEFAULTS[FeatureCodes::INTERCOM]);
    }

    public function testAutoAnswerHeadersOnlyOnPjsipChannels(): void
    {
        $context = self::context(self::dialplan([]), 'cenx-autoanswer');

        foreach (['s', 'page', 'intercom'] as $exten) {
            self::assertStringContainsString(
                "exten => {$exten},1,GotoIf(\$[\"\${CHANNEL(channeltype)}\" != \"PJSIP\"]?done)\n",
                $context,
            );
        }
        self::assertStringContainsString('Set(PJSIP_HEADER(add,Call-Info)=<sip:cenx>\;answer-after=0)', $context);
        self::assertStringContainsString(
            'Set(PJSIP_HEADER(add,Alert-Info)=<http://cenx>\;info=alert-autoanswer\;delay=0)',
            $context,
        );
        self::assertStringContainsString('Set(PJSIP_HEADER(add,X-CENX-Autoanswer)=intercom)', $context);
    }

    public function testMulticastAddressValidation(): void
    {
        self::assertSame('239.255.10.1', Paging::assertMulticastAddress(' 239.255.10.1 '));
        self::assertSame('224.0.1.116', Paging::assertMulticastAddress('224.0.1.116'));
        foreach (['192.168.1.10', '224.0.0.251', '240.0.0.1', 'abc'] as $bad) {
            try {
                Paging::assertMulticastAddress($bad);
                self::fail("{$bad} hätte abgelehnt werden müssen");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testListenChannelsForAPhoneSortedByPriority(): void
    {
        $groups = [
            self::group(['mode' => Paging::MULTICAST, 'multicast_address' => '239.1.1.2', 'multicast_port' => 10002,
                'name' => 'Lager', 'priority' => 7]),
            self::group(['mode' => Paging::MULTICAST, 'multicast_address' => '239.1.1.1', 'multicast_port' => 10000,
                'name' => 'Notfall', 'priority' => 1, 'codec' => 'ulaw']),
            self::group(['mode' => Paging::MULTICAST, 'multicast_address' => '239.1.1.3', 'multicast_port' => 10004,
                'name' => 'Büro', 'members' => [2]]),
            self::group(['name' => 'Unicast']),
        ];

        $channels = PagingGenerator::listenChannels($groups, 1);

        self::assertSame(['Notfall', 'Lager'], array_column($channels, 'label'));
        self::assertSame('ulaw', $channels[0]['codec']);
    }

    private static function phone(array $multicast): PhoneConfig
    {
        return new PhoneConfig(
            mac: '001565aabbcc',
            host: 'pbx.example.at',
            transport: 'udp',
            number: '201',
            displayName: 'Anna',
            username: 'e201',
            secret: 'x',
            keys: [],
            phonebookBase: 'https://pbx.example.at/provision/',
            provisioningHost: 'pbx.example.at',
            multicast: $multicast,
        );
    }

    public function testPhonesListenOnMulticastAndAllowAutoAnswer(): void
    {
        $phone = self::phone([
            ['address' => '239.1.1.1', 'port' => 10000, 'label' => 'Notfall', 'codec' => 'ulaw'],
            ['address' => '239.1.1.2', 'port' => 10002, 'label' => 'Lager, Halle', 'codec' => 'g722'],
        ]);

        $yealink = $phone->yealink();
        self::assertStringContainsString("features.intercom.allow = 1\nfeatures.intercom.mute = 0\n", $yealink);
        self::assertStringContainsString("multicast.codec = PCMU\n", $yealink);
        self::assertStringContainsString("multicast.listen_address.1.ip_address = 239.1.1.1:10000\n", $yealink);
        self::assertStringContainsString("multicast.listen_address.2.label = Lager, Halle\n", $yealink);
        self::assertStringContainsString("multicast.listen_address.10.ip_address = \n", $yealink, 'freie Plätze leeren');

        $snom = $phone->snom();
        self::assertStringContainsString('<answer_after_policy perm="">idle</answer_after_policy>', $snom);
        self::assertStringContainsString('<multicast_listen perm="">on</multicast_listen>', $snom);
        self::assertStringContainsString(
            '<mc_address idx="2" perm="">239.1.1.2:10002,name=Lager  Halle</mc_address>',
            $snom,
        );

        $grandstream = $phone->grandstream();
        self::assertStringContainsString("<P298>1</P298>\n<P1568>0</P1568>\n", $grandstream);
        self::assertStringContainsString("<P1569>239.1.1.1:10000</P1569>\n<P1570>Notfall</P1570>\n", $grandstream);
        self::assertStringContainsString("<P1571>239.1.1.2:10002</P1571>\n", $grandstream);
        self::assertStringContainsString("<P1587></P1587>\n<P1588></P1588>\n", $grandstream);
    }

    public function testWithoutMulticastPhonesStopListening(): void
    {
        $phone = self::phone([]);

        self::assertStringContainsString('<multicast_listen perm="">off</multicast_listen>', $phone->snom());
        self::assertStringContainsString("multicast.codec = G722\n", $phone->yealink());
    }
}
