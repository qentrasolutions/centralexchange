<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PbxData;
use PHPUnit\Framework\TestCase;

/**
 * Ansagen im Wählplan: Begrüßung und Nachtansage bei Durchwahlen, Ansage vor
 * der Klingelgruppe, Warteschlange, Ziel "Ansage, dann auflegen" und die
 * Aufnahme per Telefon (*77).
 */
final class AnnouncementDialplanTest extends TestCase
{
    private const SOUNDS = '/var/lib/cenx/sounds';

    /**
     * @return array<string, mixed>
     */
    private static function extension(array $overrides = []): array
    {
        return $overrides + [
            'id' => 1,
            'number' => '100',
            'display_name' => 'Empfang',
            'sip_username' => 'ext100',
            'sip_secret' => 'GeheimGeheimGeheim1234',
            'max_contacts' => 3,
            'outbound_permission' => 'mobile',
            'voicemail_enabled' => 0,
            'ring_timeout_seconds' => 20,
        ];
    }

    /**
     * @param list<array<string, mixed>> $dids
     * @param list<array<string, mixed>> $extensions
     * @return array<string, string>
     */
    private function generate(PbxData $data, array $dids = [], array $extensions = []): array
    {
        return (new ConfigGenerator())->generate(
            $extensions === [] ? [self::extension()] : $extensions,
            [['id' => 1, 'name' => 'A', 'host' => 'sip.example.at', 'port' => 5060, 'transport' => 'udp',
                'auth_mode' => 'ip', 'codecs' => 'alaw', 'is_emergency_trunk' => 0]],
            $dids,
            ['outbound_prefix' => '0', 'sounds_dir' => self::SOUNDS, 'prompt_inbox_dir' => '/var/spool/asterisk/cenx-prompts'],
            $data,
        );
    }

    /** @return array<int, array{kind: string, rate: int}> */
    private static function prompts(): array
    {
        return [5 => ['kind' => 'prompt', 'rate' => 8000], 6 => ['kind' => 'prompt', 'rate' => 8000],
            7 => ['kind' => 'moh', 'rate' => 8000]];
    }

    public function testGreetingAndClosedAnnouncementOnInboundNumber(): void
    {
        $plan = $this->generate(
            new PbxData(schedules: [['id' => 3, 'name' => 'Büro', 'hours' => '{}', 'austrian_holidays' => 0,
                'closed_dates' => '']], prompts: self::prompts()),
            [[
                'number' => '+4312345678', 'description' => 'Zentrale', 'trunk_id' => 1,
                'destination_type' => 'extension', 'destination_id' => 1,
                'greeting_prompt_id' => 5, 'closed_prompt_id' => 6, 'schedule_id' => 3,
                'closed_type' => 'hangup', 'closed_id' => null,
            ]],
        )['extensions.conf'];

        self::assertStringContainsString(
            " same => n,Answer()\n same => n,Playback(" . self::SOUNDS . "/prompt-5)\n same => n,Gosub(cenx-ext-100,s,1)",
            $plan,
        );
        self::assertStringContainsString(
            " same => n(closed),Answer()\n same => n,Playback(" . self::SOUNDS . "/prompt-6)\n same => n,Hangup",
            $plan,
        );
    }

    public function testMissingOrMusicPromptIsSkipped(): void
    {
        $plan = $this->generate(new PbxData(prompts: self::prompts()), [[
            'number' => '+4312345678', 'description' => 'Zentrale', 'trunk_id' => 1,
            'destination_type' => 'extension', 'destination_id' => 1, 'greeting_prompt_id' => 7,
        ]])['extensions.conf'];

        self::assertStringNotContainsString('prompt-7', $plan);
        self::assertStringContainsString("NoOp(Durchwahl Zentrale)\n same => n,Gosub(cenx-ext-100,s,1)", $plan);
    }

    public function testRingGroupAnnouncementAndQueuePrompts(): void
    {
        $files = $this->generate(new PbxData(
            ringGroups: [['id' => 1, 'name' => 'Vertrieb', 'number' => '600', 'strategy' => 'ringall',
                'ring_seconds' => 20, 'cid_name_prefix' => '', 'announce_prompt_id' => 5, 'members' => [1],
                'fallback_type' => 'hangup']],
            queues: [['id' => 2, 'name' => 'Support', 'number' => '700', 'strategy' => 'rrmemory',
                'agent_ring_seconds' => 15, 'max_wait_seconds' => 300, 'wrapup_seconds' => 10,
                'announce_position' => 0, 'announce_frequency' => 60, 'moh_prompt_id' => 7,
                'join_prompt_id' => 5, 'periodic_prompt_id' => 6, 'periodic_seconds' => 45, 'record_calls' => 0,
                'members' => [1], 'fallback_type' => 'prompt', 'fallback_id' => 6]],
            prompts: self::prompts(),
        ));
        $plan = $files['extensions.conf'];

        self::assertStringContainsString(
            "same => n,Answer()\n same => n,Playback(" . self::SOUNDS . "/prompt-5)\n same => n,Dial(PJSIP/ext100&PJSIP/ext100-web,20,tr)",
            $plan,
        );
        self::assertStringContainsString(
            " same => n,Playback(" . self::SOUNDS . "/prompt-5)\n same => n,Queue(cenx-queue-2,t,,,300)\n"
                . " same => n,Answer()\n same => n,Playback(" . self::SOUNDS . "/prompt-6)\n same => n,Wait(1)\n"
                . " same => n,Hangup()",
            $plan,
        );
        self::assertStringContainsString('periodic-announce=' . self::SOUNDS . "/prompt-6\nperiodic-announce-frequency=45\n", $files['queues.conf']);
        self::assertStringContainsString('musicclass=cenx-moh-7', $files['queues.conf']);
    }

    public function testRecordingByPhoneOnlyForPermittedExtensions(): void
    {
        $files = $this->generate(new PbxData(), [], [
            self::extension(),
            self::extension(['id' => 2, 'number' => '101', 'sip_username' => 'ext101', 'may_record_prompts' => 1]),
        ]);
        $plan = $files['extensions.conf'];

        self::assertStringContainsString("exten => *77,1,Set(CENX_PROMPT_TARGET=0)\n same => n,Goto(cenx-promptrec,s,1)", $plan);
        self::assertStringContainsString('exten => _*77.,1,Set(CENX_PROMPT_TARGET=${FILTER(0123456789,${EXTEN:3})})', $plan);
        self::assertStringContainsString('[cenx-promptrec]', $plan);
        self::assertStringContainsString('?denied)', $plan);
        self::assertStringContainsString(
            'Set(CENX_RECBASE=/var/spool/asterisk/cenx-prompts/${CENX_PROMPT_TARGET}-${FILTER(0123456789,${CENX_EXTENSION})}-${EPOCH})',
            $plan,
        );
        self::assertStringContainsString('Record(${CENX_RECBASE}.part.wav,0,300,k)', $plan);
        self::assertStringContainsString('System(mv -f ${CENX_RECBASE}.part.wav ${CENX_RECBASE}.wav)', $plan);

        $pjsip = $files['pjsip.conf'];
        self::assertMatchesRegularExpression('/\[ext100\][^\[]*set_var=CENX_PROMPTREC=0/s', $pjsip);
        self::assertMatchesRegularExpression('/\[ext101\][^\[]*set_var=CENX_PROMPTREC=1/s', $pjsip);
    }
}
