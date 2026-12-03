<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PbxData;
use Cenx\Telephony\FeatureCodes;
use Cenx\Telephony\FollowMe;
use Cenx\Telephony\SpyMode;
use Cenx\Telephony\Supervision;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Mithören/Flüstern/Aufschalten (ChanSpy) und Follow Me im Wählplan.
 */
final class SupervisionFollowMeDialplanTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function ext(int $id, string $number, array $overrides = []): array
    {
        return $overrides + [
            'id' => $id,
            'number' => $number,
            'display_name' => 'Nebenstelle ' . $number,
            'sip_username' => 'ext' . $number,
            'sip_secret' => 'GeheimGeheimGeheim1234',
            'max_contacts' => 3,
            'outbound_permission' => 'mobile',
            'voicemail_enabled' => 1,
            'voicemail_pin' => '1234',
            'ring_timeout_seconds' => 20,
        ];
    }

    /**
     * @param list<array<string, mixed>> $extensions
     * @return array<string, string>
     */
    private static function generate(array $extensions, PbxData $data, array $trunks = []): array
    {
        return (new ConfigGenerator())->generate($extensions, $trunks, [], ['outbound_prefix' => '0'], $data);
    }

    // ------------------------------------------------------------ Mithören

    public function testSupervisorGetsSpyLevelOnBothEndpoints(): void
    {
        $pjsip = self::generate([
            self::ext(1, '100', ['spy_mode' => 'whisper']),
            self::ext(2, '101'),
        ], new PbxData())['pjsip.conf'];

        self::assertSame(2, substr_count($pjsip, 'set_var=CENX_SPY=2'), 'Telefon und Browser');
        self::assertSame(2, substr_count($pjsip, 'set_var=CENX_SPY='), 'nur die Teamleitung');
    }

    public function testFeatureCodesLeadToPermissionCheckedChanSpy(): void
    {
        $plan = self::generate([
            self::ext(1, '100', ['spy_mode' => 'barge', 'spy_all' => 1]),
            self::ext(2, '101'),
            self::ext(3, '102', ['spy_protected' => 1]),
        ], new PbxData())['extensions.conf'];

        self::assertStringContainsString(
            "exten => _*90X.,1,Set(CENX_SPY_TARGET=\${FILTER(0123456789,\${EXTEN:3})})\n"
            . " same => n,Set(CENX_SPY_MODE=1)\n same => n,Goto(cenx-spy,s,1)\n",
            $plan,
        );
        self::assertStringContainsString("exten => _*91X.,1,", $plan);
        self::assertStringContainsString("exten => _*92X.,1,", $plan);
        self::assertStringContainsString('0${CENX_SPY} < 0${CENX_SPY_MODE}]?denied)', $plan);
        self::assertStringContainsString('DIALPLAN_EXISTS(cenx-spy-acl-${FILTER(0123456789,${CENX_EXTENSION})},${CENX_SPY_TARGET},1)', $plan);
        self::assertStringContainsString(' same => n(mode1),ChanSpy(${CENX_SPY_CHAN},qE)', $plan);
        self::assertStringContainsString(' same => n(mode2),ChanSpy(${CENX_SPY_CHAN},qEw)', $plan);
        self::assertStringContainsString(' same => n(mode3),ChanSpy(${CENX_SPY_CHAN},qEB)', $plan);
        self::assertStringContainsString("exten => 101,1,Set(CENX_SPY_CHAN=PJSIP/ext101)\n", $plan);
        // Geschützte Nebenstelle: kein Kanal, also kein Mithören möglich
        self::assertStringNotContainsString('CENX_SPY_CHAN=PJSIP/ext102', $plan);
        // Alle erlaubt heißt: alle außer sich selbst und geschützten
        self::assertStringContainsString("[cenx-spy-acl-100]\nexten => 101,1,Return()\n\n", $plan);
    }

    public function testSpyTargetsComeFromExtensionsAndGroups(): void
    {
        $data = new PbxData(
            groups: [['id' => 7, 'name' => 'Vertrieb', 'pickup_enabled' => 0, 'members' => [3, 4]]],
            spyTargets: [1 => [2]],
            spyGroups: [1 => [7]],
        );
        $plan = self::generate([
            self::ext(1, '100', ['spy_mode' => 'listen']),
            self::ext(2, '101'),
            self::ext(3, '102'),
            self::ext(4, '103', ['spy_protected' => 1]),
            self::ext(5, '104'),
            self::ext(6, '105', ['spy_mode' => 'none']),
        ], $data)['extensions.conf'];

        self::assertStringContainsString(
            "[cenx-spy-acl-100]\nexten => 101,1,Return()\nexten => 102,1,Return()\n\n",
            $plan,
        );
        self::assertStringNotContainsString('[cenx-spy-acl-105]', $plan);
    }

    public function testCustomFeatureCodesAreUsed(): void
    {
        $plan = (new ConfigGenerator())->generate(
            [self::ext(1, '100')],
            [],
            [],
            ['outbound_prefix' => '0', FeatureCodes::SETTING_PREFIX . FeatureCodes::SPY_LISTEN => '*55'],
        )['extensions.conf'];

        self::assertStringContainsString('exten => _*55X.,1,Set(CENX_SPY_TARGET=${FILTER(0123456789,${EXTEN:3})})', $plan);
        self::assertStringNotContainsString('_*90X.', $plan);
    }

    public function testAllowedTargetsRule(): void
    {
        $extensions = [
            ['id' => 1, 'spy_protected' => 0],
            ['id' => 2, 'spy_protected' => 0],
            ['id' => 3, 'spy_protected' => 1],
            ['id' => 4, 'spy_protected' => 0],
        ];
        self::assertSame([], Supervision::allowedTargets(['id' => 1, 'spy_mode' => 'none', 'spy_all' => 1], $extensions, [], [], []));
        self::assertSame([2, 4], Supervision::allowedTargets(['id' => 1, 'spy_mode' => 'listen', 'spy_all' => 1], $extensions, [], [], []));
        self::assertSame([4], Supervision::allowedTargets(['id' => 1, 'spy_mode' => 'barge'], $extensions, [3], [9], [9 => [4, 1]]));
    }

    public function testSpyModesIncludeLowerLevels(): void
    {
        self::assertTrue(SpyMode::Barge->allows(SpyMode::Listen));
        self::assertTrue(SpyMode::Whisper->allows(SpyMode::Whisper));
        self::assertFalse(SpyMode::Whisper->allows(SpyMode::Barge));
        self::assertFalse(SpyMode::None->allows(SpyMode::Listen));
        self::assertFalse(SpyMode::Barge->allows(SpyMode::None));
    }

    // ------------------------------------------------------------ Follow Me

    public function testSequentialFollowMeRingsOwnDevicesThenEachTarget(): void
    {
        $data = new PbxData(followMe: [1 => [
            ['number' => '101', 'ring_seconds' => 15],
            ['number' => '+436641234567', 'ring_seconds' => 25],
        ]]);
        $plan = self::generate([
            self::ext(1, '100', ['followme_enabled' => 1, 'followme_strategy' => 'sequential', 'followme_confirm' => 1]),
            self::ext(2, '101'),
        ], $data)['extensions.conf'];

        self::assertStringContainsString(
            " same => n,GotoIf(\$[\${DB_EXISTS(cenx/fmoff/100)}]?nofm) ; Follow Me\n"
            . " same => n,Dial(PJSIP/ext100&PJSIP/ext100-web,20,t)\n"
            . " same => n,ExecIf(\$[\"\${DIALSTATUS}\" = \"ANSWER\"]?Return())\n"
            . " same => n,Dial(PJSIP/ext101&PJSIP/ext101-web,15,t)\n"
            . " same => n,ExecIf(\$[\"\${DIALSTATUS}\" = \"ANSWER\"]?Return())\n"
            . " same => n,Dial(Local/000436641234567@cenx-followme-100/n,25,t)\n"
            . " same => n,ExecIf(\$[\"\${DIALSTATUS}\" = \"ANSWER\"]?Return())\n"
            . " same => n,Goto(noanswer)\n"
            . " same => n(nofm),NoOp(Follow Me am Telefon ausgeschaltet)\n"
            . " same => n,Dial(PJSIP/ext100&PJSIP/ext100-web,20,t)\n",
            $plan,
        );
        self::assertStringContainsString(
            "[cenx-followme-100]\nexten => _X.,1,Set(CENX_DIALOPT=U(cenx-fmconfirm))\n"
            . " same => n,Goto(cenx-forward-100,\${EXTEN},1)\n",
            $plan,
        );
        self::assertStringContainsString("[cenx-fmconfirm]\nexten => s,1,Read(CENX_FMKEY,followme/options,1,,3,5)\n", $plan);
        self::assertStringContainsString('Set(GOSUB_RESULT=CONTINUE)', $plan);
        // Externe Ziele: Wählen über den Trunk hängt die Option an
        $withTrunk = self::generate([self::ext(1, '100')], new PbxData(), [[
            'id' => 1, 'name' => 'A', 'host' => 'sip.example.at', 'port' => 5060, 'transport' => 'udp',
            'username' => '', 'secret' => '', 'is_emergency_trunk' => 0,
        ]])['extensions.conf'];
        self::assertStringContainsString('Dial(PJSIP/${EXTEN}@cenx-trunk-1,,T${CENX_DIALOPT})', $withTrunk);
    }

    public function testSimultaneousFollowMeRingsEverythingAtOnce(): void
    {
        $data = new PbxData(followMe: [1 => [
            ['number' => '06641234567', 'ring_seconds' => 30],
            ['number' => '101', 'ring_seconds' => 10],
        ]]);
        $plan = self::generate([
            self::ext(1, '100', ['followme_enabled' => 1, 'followme_strategy' => 'simultaneous', 'followme_confirm' => 0]),
            self::ext(2, '101'),
        ], $data)['extensions.conf'];

        self::assertStringContainsString(
            ' same => n,Dial(PJSIP/ext100&PJSIP/ext100-web&Local/06641234567@cenx-followme-100/n'
            . "&PJSIP/ext101&PJSIP/ext101-web,30,t)\n",
            $plan,
        );
        self::assertStringContainsString("[cenx-followme-100]\nexten => _X.,1,Goto(cenx-forward-100,\${EXTEN},1)\n", $plan);
        self::assertStringNotContainsString('[cenx-fmconfirm]', $plan);
    }

    public function testFollowMeIsSkippedWhenDisabledOrDoNotDisturb(): void
    {
        $data = new PbxData(followMe: [1 => [['number' => '06641234567', 'ring_seconds' => 20]]]);
        foreach ([['followme_enabled' => 0], ['followme_enabled' => 1, 'do_not_disturb' => 1]] as $overrides) {
            $plan = self::generate([self::ext(1, '100', $overrides)], $data)['extensions.conf'];
            self::assertStringNotContainsString('cenx/fmoff/100', $plan);
            self::assertStringNotContainsString('[cenx-followme-100]', $plan);
        }
    }

    public function testFollowMeToggleCode(): void
    {
        $plan = self::generate([self::ext(1, '100')], new PbxData())['extensions.conf'];

        self::assertStringContainsString(
            "exten => *21,1,Answer()\n"
            . " same => n,GotoIf(\$[\"\${FILTER(0123456789,\${CENX_EXTENSION})}\" = \"\"]?denied)\n"
            . " same => n,GotoIf(\$[\${DB_EXISTS(cenx/fmoff/\${FILTER(0123456789,\${CENX_EXTENSION})})}]?on)\n"
            . " same => n,Set(DB(cenx/fmoff/\${FILTER(0123456789,\${CENX_EXTENSION})})=1)\n",
            $plan,
        );
    }

    public function testFollowMeInputIsValidated(): void
    {
        self::assertSame(
            [['number' => '06641234567', 'ring_seconds' => 20], ['number' => '+4312345', 'ring_seconds' => 45]],
            FollowMe::parse(['0664 123 45 67', '', '+43 1 2345'], [0 => '', 2 => '45'], '100'),
        );
        foreach ([[['abc'], []], [['100'], []], [['101'], ['3']], [['101'], ['x']]] as [$numbers, $seconds]) {
            try {
                FollowMe::parse($numbers, $seconds, '100');
                self::fail('Ungültige Eingabe angenommen: ' . json_encode([$numbers, $seconds]));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        FollowMe::parse(array_fill(0, FollowMe::MAX_ENTRIES + 1, '101'), [], '100');
    }
}
