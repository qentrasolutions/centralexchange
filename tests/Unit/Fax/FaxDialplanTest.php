<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit\Fax;

use Tx9\Asterisk\ConfigGenerator;
use Tx9\Asterisk\PbxData;
use PHPUnit\Framework\TestCase;

/**
 * Wählplan für Faxboxen: Empfang über eingehende Regeln und interne Nummer,
 * Versand über die ausgehenden Regeln, Ergebnisdateien, T.38 am Trunk.
 */
final class FaxDialplanTest extends TestCase
{
    /**
     * @param array<string, string> $settings
     * @return array<string, string>
     */
    private static function generate(array $settings = [], int $t38 = 1): array
    {
        $box = [
            'id' => 4, 'name' => 'Buchhaltung', 'number' => '790', 'station_id' => '+43 1 2345678',
            'header' => 'Muster GmbH', 'caller_id' => '+4312345670', 'permission' => 'mobile', 'may_send' => 1,
        ];
        $trunk = [
            'id' => 1, 'name' => 'Provider', 'host' => 'sip.example.at', 'transport' => 'udp', 'codecs' => 'alaw',
            'auth_mode' => 'ip', 't38' => $t38, 'is_emergency_trunk' => 1, 'priority' => 1,
        ];
        $did = [
            'number' => '+4312345699', 'description' => 'Fax', 'trunk_id' => 1, 'enabled' => 1,
            'destination_type' => 'fax', 'destination_id' => 4,
        ];

        return (new ConfigGenerator())->generate(
            [],
            [$trunk],
            [$did],
            $settings + ['fax_spool_dir' => '/var/spool/asterisk/tx9-fax'],
            new PbxData(faxBoxes: [$box]),
        );
    }

    public function testInboundRuleAndInternalNumberReachTheBox(): void
    {
        $dialplan = self::generate()['extensions.conf'];

        self::assertStringContainsString(
            "exten => +4312345699,1,NoOp(Durchwahl Fax)\n same => n,Goto(tx9-faxbox-4,s,1)\n",
            $dialplan,
        );
        self::assertStringContainsString("exten => 790,1,Goto(tx9-faxbox-4,s,1)\n", $dialplan);
        self::assertStringContainsString(
            "[tx9-faxbox-4] ; Buchhaltung\nexten => s,1,NoOp(Faxbox Buchhaltung)\n"
            . " same => n,Set(TX9_FAXBOX=4)\n"
            . " same => n,Set(FAXOPT(localstationid)=+43 1 2345678)\n"
            . " same => n,Set(FAXOPT(headerinfo)=Muster GmbH)\n"
            . " same => n,Goto(tx9-faxin,s,1)\n",
            $dialplan,
        );
        self::assertStringContainsString(
            "[tx9-faxin]\n"
            . "exten => s,1,Set(TX9_FAXBASE=/var/spool/asterisk/tx9-fax/in/fax-\${TX9_FAXBOX}-\${FILTER(0123456789.,\${UNIQUEID})})\n"
            . " same => n,Set(FAXOPT(ecm)=yes)\n"
            . " same => n,Set(FAXOPT(maxrate)=14400)\n"
            . " same => n,Set(FAXOPT(minrate)=2400)\n"
            . " same => n,Answer()\n"
            . " same => n,ReceiveFax(\${TX9_FAXBASE}.tif,f)\n",
            $dialplan,
        );
        self::assertStringContainsString(
            ' same => n,Set(FILE(${TX9_FAXBASE}.txt)=box=${TX9_FAXBOX}|status=${FAXSTATUS}|'
            . 'error=${FILTER(A-Za-z0-9_,${FAXERROR})}|pages=${FILTER(0-9,${FAXPAGES})}|',
            $dialplan,
        );
        self::assertStringContainsString('number=${FILTER(0-9+,${CALLERID(num)})}|end=1)', $dialplan);
    }

    public function testSendingDialsThroughOutboundRulesWithBoxPermission(): void
    {
        $dialplan = self::generate(['fax_ecm' => '0', 'fax_max_rate' => '9600'])['extensions.conf'];

        self::assertStringContainsString(
            "[tx9-faxout-4]\nexten => _X!,1,Set(TX9_FAXJOB=\${FILTER(0123456789,\${EXTEN})})\n"
            . " same => n,Set(FILE(/var/spool/asterisk/tx9-fax/out/job-\${TX9_FAXJOB}.txt)=answered=1)\n",
            $dialplan,
        );
        self::assertStringContainsString(" same => n,Set(FAXOPT(ecm)=no)\n same => n,Set(FAXOPT(maxrate)=9600)\n", $dialplan);
        self::assertStringContainsString(
            " same => n,SendFax(/var/spool/asterisk/tx9-fax/out/job-\${TX9_FAXJOB}.tif,f)\n",
            $dialplan,
        );
        self::assertStringContainsString(
            "[tx9-faxdial-4]\nexten => _X.,1,Set(TX9_FAXJOB=\${FILTER(0123456789,\${CUT(EXTEN,-,1)})})\n"
            . " same => n,Set(CHANNEL(hangup_handler_push)=tx9-faxdial-end,s,1)\n"
            . " same => n,Set(TX9_PERM=2)\n"
            . " same => n,Set(TX9_OUTBOUND_CID=+4312345670)\n",
            $dialplan,
        );
        self::assertStringContainsString(
            ' same => n,Goto(tx9-outbound,${FILTER(0123456789,${CUT(EXTEN,-,2)})},1)',
            $dialplan,
        );
        self::assertStringContainsString(
            "[tx9-faxdial-end]\n"
            . "exten => s,1,Set(FILE(/var/spool/asterisk/tx9-fax/out/dial-\${TX9_FAXJOB}.txt)=dialstatus=\${DIALSTATUS})\n",
            $dialplan,
        );
    }

    public function testT38IsSwitchedPerTrunk(): void
    {
        $pjsip = self::generate()['pjsip.conf'];
        self::assertStringContainsString(
            "t38_udptl=yes\nt38_udptl_ec=redundancy\nt38_udptl_maxdatagram=400\nt38_udptl_nat=yes\n",
            $pjsip,
        );
        self::assertStringNotContainsString('t38_udptl', self::generate([], 0)['pjsip.conf']);
    }

    public function testNoFaxContextsWithoutBoxes(): void
    {
        $files = (new ConfigGenerator())->generate([], [], [], []);
        self::assertStringNotContainsString('tx9-faxin', $files['extensions.conf']);
    }
}
