<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PbxData;
use PHPUnit\Framework\TestCase;

/**
 * Systemweite Standard-Wartemusik (Einstellung default_moh_id).
 */
final class DefaultMusicOnHoldTest extends TestCase
{
    private const EXT = [
        'id' => 1, 'number' => '201', 'display_name' => 'Anna', 'sip_username' => 'e201', 'sip_secret' => 'x',
        'outbound_permission' => 'mobile', 'voicemail_enabled' => 0,
    ];

    private const TRUNK = [
        'id' => 4, 'name' => 'Provider', 'host' => 'sip.example.net', 'port' => 5060, 'transport' => 'udp',
        'username' => '', 'secret' => '', 'codecs' => 'alaw', 'auth_mode' => 'ip',
    ];

    private const QUEUE = [
        'id' => 2, 'name' => 'Support', 'number' => '700', 'strategy' => 'rrmemory', 'agent_ring_seconds' => 15,
        'max_wait_seconds' => 300, 'wrapup_seconds' => 10, 'announce_position' => 0, 'announce_frequency' => 60,
        'moh_prompt_id' => null, 'join_prompt_id' => null, 'periodic_prompt_id' => null, 'periodic_seconds' => 45,
        'record_calls' => 0, 'members' => [1], 'fallback_type' => 'hangup',
    ];

    private const LOT = [
        'id' => 3, 'name' => 'Lager', 'number' => '750', 'slot_start' => '751', 'slot_count' => 2,
        'timeout_seconds' => 45, 'return_to_parker' => 1, 'return_ring_seconds' => 20, 'music_prompt_id' => null,
        'fallback_type' => 'hangup', 'fallback_id' => null, 'fallback_number' => null,
    ];

    /**
     * @param array<string, string> $settings
     * @return array<string, string>
     */
    private static function generate(array $settings, ?array $queue = null, ?array $lot = null): array
    {
        $data = new PbxData(
            queues: [$queue ?? self::QUEUE],
            prompts: [7 => ['kind' => 'moh', 'rate' => 8000], 8 => ['kind' => 'moh', 'rate' => 8000],
                9 => ['kind' => 'prompt', 'rate' => 8000]],
            parkingLots: [$lot ?? self::LOT],
        );

        return (new ConfigGenerator())->generate([self::EXT], [self::TRUNK], [], $settings, $data);
    }

    public function testWithoutSettingAsteriskDefaultIsUsed(): void
    {
        $files = self::generate([]);

        self::assertStringNotContainsString('moh_suggest', $files['pjsip.conf']);
        self::assertStringContainsString("musicclass=default\n", $files['queues.conf']);
        self::assertStringNotContainsString('parkedmusicclass', $files['res_parking.conf']);
    }

    public function testDefaultMusicAppliesToPhonesTrunksQueuesAndParking(): void
    {
        $files = self::generate(['default_moh_id' => '7']);

        // Telefon, Webclient und Trunk: Halten-Taste
        self::assertSame(3, substr_count($files['pjsip.conf'], "moh_suggest=cenx-moh-7\n"));
        self::assertStringContainsString("musicclass=cenx-moh-7\n", $files['queues.conf']);
        self::assertStringContainsString("parkedmusicclass = cenx-moh-7\n", $files['res_parking.conf']);
        self::assertStringContainsString('[cenx-moh-7]', $files['musiconhold.conf']);
    }

    public function testOwnSelectionWinsOverDefault(): void
    {
        $files = self::generate(
            ['default_moh_id' => '7'],
            ['moh_prompt_id' => 8] + self::QUEUE,
            ['music_prompt_id' => 8] + self::LOT,
        );

        self::assertStringContainsString("musicclass=cenx-moh-8\n", $files['queues.conf']);
        self::assertStringContainsString("parkedmusicclass = cenx-moh-8\n", $files['res_parking.conf']);
    }

    public function testDeletedOrWrongKindFallsBackToAsterisk(): void
    {
        foreach (['99', '9', 'x'] as $id) {
            $files = self::generate(['default_moh_id' => $id]);

            self::assertStringNotContainsString('moh_suggest', $files['pjsip.conf'], $id);
            self::assertStringContainsString("musicclass=default\n", $files['queues.conf'], $id);
        }
    }
}
