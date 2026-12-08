<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Asterisk\ConfigGenerator;
use Tx9\Asterisk\PbxData;
use PHPUnit\Framework\TestCase;

/**
 * Rufziel je Trunk („Weiterleiten an“): Stammnummer und Anrufe ohne eingehende
 * Regel gehen an das Ziel des Trunks, mit Zeitplan und Feiertagsansage.
 */
final class TrunkRoutingDialplanTest extends TestCase
{
    private const SOUNDS = '/var/lib/tx9/sounds';

    /**
     * @param array<string, mixed> $trunk
     * @param list<array<string, mixed>> $dids
     * @return array<string, string>
     */
    private function generate(array $trunk, array $dids = [], ?PbxData $data = null): array
    {
        return (new ConfigGenerator())->generate(
            [[
                'id' => 1, 'number' => '8000', 'display_name' => 'Office', 'sip_username' => 'ext8000',
                'sip_secret' => 'GeheimGeheimGeheim1234', 'max_contacts' => 3, 'outbound_permission' => 'mobile',
                'voicemail_enabled' => 0, 'ring_timeout_seconds' => 20,
            ]],
            [$trunk + ['id' => 4, 'name' => 'Provider', 'host' => 'sip.example.at', 'port' => 5060,
                'transport' => 'udp', 'auth_mode' => 'ip', 'codecs' => 'alaw', 'is_emergency_trunk' => 0]],
            $dids,
            ['outbound_prefix' => '0', 'sounds_dir' => self::SOUNDS],
            $data ?? new PbxData(),
        );
    }

    public function testWithoutTrunkTargetUnknownNumbersAreRejected(): void
    {
        $files = $this->generate([]);

        self::assertStringNotContainsString('tx9-trunk-in', $files['extensions.conf']);
        self::assertStringNotContainsString('TX9_TRUNK', $files['pjsip.conf']);
        self::assertStringContainsString(
            "exten => _X.,1,NoOp(Unbekannte Durchwahl \${EXTEN})\n same => n,Hangup(1)\n",
            $files['extensions.conf'],
        );
    }

    public function testMainNumberAndUnknownNumbersGoToTrunkTarget(): void
    {
        $files = $this->generate([
            'main_number' => '+43720343333',
            'inbound_type' => 'extension',
            'inbound_id' => 1,
        ], [[
            'number' => '+43720343399', 'description' => 'Fax', 'trunk_id' => 4,
            'destination_type' => 'hangup',
        ]]);
        $plan = $files['extensions.conf'];

        self::assertStringContainsString("set_var=TX9_TRUNK=4\n", $files['pjsip.conf']);
        foreach (['+43720343333', '43720343333', '0720343333'] as $variant) {
            self::assertStringContainsString(
                "exten => {$variant},1,NoOp(Stammnummer Provider)\n same => n,Goto(tx9-trunk-in,trunk4,1)\n",
                $plan,
            );
        }
        // Eingehende Regeln bleiben vorrangig
        self::assertStringContainsString("exten => +43720343399,1,NoOp(Durchwahl Fax)\n", $plan);
        self::assertStringContainsString(
            "exten => _X.,1,NoOp(Unbekannte Durchwahl \${EXTEN})\n"
                . " same => n,GotoIf(\$[\${DIALPLAN_EXISTS(tx9-trunk-in,trunk\${TX9_TRUNK},1)}]"
                . "?tx9-trunk-in,trunk\${TX9_TRUNK},1)\n same => n,Hangup(1)\n",
            $plan,
        );
        self::assertStringContainsString(
            "[tx9-trunk-in]\nexten => trunk4,1,NoOp(Trunk Provider)\n same => n,Gosub(tx9-ext-8000,s,1)\n",
            $plan,
        );
    }

    public function testMainNumberWithOwnRuleKeepsRule(): void
    {
        $plan = $this->generate(['main_number' => '+43720343333', 'inbound_type' => 'extension', 'inbound_id' => 1], [[
            'number' => '+43720343333', 'description' => 'Zentrale', 'trunk_id' => 4,
            'destination_type' => 'hangup',
        ]])['extensions.conf'];

        self::assertStringNotContainsString('NoOp(Stammnummer', $plan);
        self::assertStringContainsString("exten => +43720343333,1,NoOp(Durchwahl Zentrale)\n", $plan);
    }

    public function testScheduleAndHolidayAnnouncement(): void
    {
        $data = new PbxData(
            schedules: [['id' => 2, 'name' => 'Büro', 'hours' => '{"1":[["08:00","17:00"]]}',
                'austrian_holidays' => 1, 'closed_dates' => '']],
            prompts: [9 => ['kind' => 'prompt', 'rate' => 8000]],
        );
        $plan = $this->generate([
            'inbound_type' => 'extension', 'inbound_id' => 1, 'inbound_schedule_id' => 2,
            'inbound_closed_type' => 'voicemail', 'inbound_closed_id' => 1, 'holiday_prompt_id' => 9,
        ], [], $data)['extensions.conf'];

        self::assertStringContainsString(
            "exten => trunk4,1,NoOp(Trunk Provider)\n"
                . " same => n,Gosub(tx9-sched-2,s,1)\n"
                . " same => n,GotoIf(\$[\"\${TX9_HOLIDAY}\" = \"1\"]?holiday)\n"
                . " same => n,GotoIf(\$[\"\${TX9_OPEN}\" = \"0\"]?closed)\n"
                . " same => n,Gosub(tx9-ext-8000,s,1)\n same => n,Hangup()\n"
                . " same => n(holiday),Answer()\n same => n,Playback(" . self::SOUNDS . "/prompt-9)\n",
            $plan,
        );
        // Schedule merkt Feiertage
        self::assertStringContainsString(" same => n,Set(TX9_HOLIDAY=0)\n", $plan);
        self::assertStringContainsString(')$" ${TX9_TODAY})}]?holiday)', $plan);
        self::assertStringContainsString(
            " same => n,Goto(closed)\n same => n(holiday),Set(TX9_HOLIDAY=1)\n same => n(closed),Set(TX9_OPEN=0)\n",
            $plan,
        );
    }
}
