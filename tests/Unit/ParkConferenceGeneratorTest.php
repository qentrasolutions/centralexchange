<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PbxData;
use PHPUnit\Framework\TestCase;

final class ParkConferenceGeneratorTest extends TestCase
{
    private const EXT = [
        'id' => 1, 'number' => '201', 'display_name' => 'Anna', 'sip_username' => 'e201', 'sip_secret' => 'x',
        'outbound_permission' => 'mobile', 'voicemail_enabled' => 0,
    ];

    public function testWithoutParkingLotTheCodeSaysParkingIsUnavailable(): void
    {
        $files = (new ConfigGenerator())->generate([self::EXT], [], [], [], new PbxData());

        self::assertStringContainsString(
            "exten => *0,1,Answer()\n same => n,Playback(pbx-invalidpark)",
            $files['extensions.conf'],
        );
        self::assertStringNotContainsString('[cenx-lot-', $files['res_parking.conf']);
        self::assertStringContainsString('[cenx-moderator-menu]', $files['confbridge.conf']);
    }

    public function testParkCodeFollowsFeatureCodeAndLotWithoutReturnGoesToFallback(): void
    {
        $data = new PbxData(
            prompts: [7 => ['kind' => 'moh', 'rate' => 8000]],
            parkingLots: [[
                'id' => 2, 'name' => 'Lager', 'number' => '750', 'slot_start' => '751', 'slot_count' => 2,
                'timeout_seconds' => 45, 'return_to_parker' => 0, 'return_ring_seconds' => 20,
                'music_prompt_id' => 7, 'fallback_type' => 'extension', 'fallback_id' => 1, 'fallback_number' => null,
            ]],
        );
        $files = (new ConfigGenerator())->generate([self::EXT], [], [], ['feature_code_park' => '*55'], $data);

        self::assertStringContainsString("exten => *55,1,Park(cenx-lot-2)\n", $files['extensions.conf']);
        self::assertStringContainsString("parkpos => 751-752\nparkedmusicclass = cenx-moh-7\n", str_replace(
            "context => cenx-park-2\nparkinghints = yes\nparkingtime => 45\ncomebacktoorigin = no\n"
                . "comebackcontext = cenx-park-timeout-2\ncomebackdialtime = 20\nfindslot => first\n"
                . "courtesytone = beep\nparkedplay = caller\n",
            '',
            $files['res_parking.conf'],
        ));
        self::assertStringNotContainsString('PJSIP_e201', $files['extensions.conf']);
        self::assertStringContainsString(
            "[cenx-park-timeout-2] ; Lager\nexten => s,1,NoOp(Geparkter Anruf auf \${PARKING_SPACE} nicht abgeholt)\n"
                . " same => n,Gosub(cenx-ext-201,s,1)\n",
            $files['extensions.conf'],
        );
    }

    public function testRoomWithoutPinAndWaitingForModerator(): void
    {
        $data = new PbxData(conferenceRooms: [[
            'id' => 3, 'name' => 'Offen', 'number' => '830', 'pin' => '', 'moderator_pin' => '', 'max_members' => 5,
            'wait_for_moderator' => 1, 'end_with_moderator' => 1, 'announce_count' => 0, 'music_when_alone' => 0,
            'members' => [1],
        ]]);
        $files = (new ConfigGenerator())->generate([self::EXT], [], [], [], $data);

        self::assertStringContainsString(
            " same => n,GotoIf(\$[\"\${CENX_EXTENSION}\" = \"201\"]?moderator)\n same => n,Goto(user)\n",
            $files['extensions.conf'],
        );
        self::assertStringNotContainsString('Read(CENX_PIN', $files['extensions.conf']);
        self::assertStringContainsString(
            "[cenx-user-3]\ntype=user\nannounce_user_count=no\nmusic_on_hold_when_empty=no\n"
                . "announce_only_user=yes\ndsp_drop_silence=yes\nwait_marked=yes\nend_marked=yes\n",
            $files['confbridge.conf'],
        );
    }
}
