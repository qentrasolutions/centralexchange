<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tx9\Asterisk\FeatureGenerator;
use Tx9\Asterisk\PbxData;
use Tx9\Asterisk\WakeupGenerator;
use Tx9\Reception\Switchboard;
use Tx9\Reception\WakeupCalls;
use Tx9\Reception\WakeupSettings;

final class ReceptionTest extends TestCase
{
    public function testChannelsMapToExtensionsAcrossAllDevices(): void
    {
        $endpoints = ['100-zentrale' => '100', '1001-x' => '1001'];
        self::assertSame('100', Switchboard::extensionOf('PJSIP/100-zentrale-0000002f', $endpoints));
        self::assertSame('100', Switchboard::extensionOf('PJSIP/100-zentrale-web-0000002f', $endpoints));
        self::assertSame('100', Switchboard::extensionOf('PJSIP/100-zentrale-m7-0000002f', $endpoints));
        self::assertSame('1001', Switchboard::extensionOf('PJSIP/1001-x-00000030', $endpoints));
        self::assertNull(Switchboard::extensionOf('PJSIP/tx9-trunk-1-00000031', $endpoints));
        self::assertNull(Switchboard::extensionOf('Local/101@tx9-agent-00000001;1', $endpoints));
        self::assertNull(Switchboard::extensionOf('PJSIP/100-zentrale', $endpoints));
    }

    public function testNextWakeupTime(): void
    {
        $friday = new DateTimeImmutable('2026-12-11 06:00:00');
        self::assertSame('2026-12-11 06:30', WakeupCalls::next('06:30', 'once', $friday)->format('Y-m-d H:i'));
        self::assertSame('2026-12-12 06:00', WakeupCalls::next('06:00', 'daily', $friday)->format('Y-m-d H:i'));
        self::assertSame('2026-12-14 05:00', WakeupCalls::next('05:00', 'weekdays', $friday)->format('Y-m-d H:i'));
        self::assertSame('2026-12-11 07:00', WakeupCalls::next('07:00', 'weekdays', $friday)->format('Y-m-d H:i'));
    }

    public function testSettingsAreClamped(): void
    {
        $s = WakeupSettings::fromSettings(['wakeup_attempts' => '99', 'wakeup_ring_seconds' => 'x', 'wakeup_prompt_id' => '0']);
        self::assertSame(10, $s->attempts);
        self::assertSame(45, $s->ringSeconds);
        self::assertNull($s->promptId);
    }

    public function testCronRunnerState(): void
    {
        $now = (int) strtotime('2026-12-11 12:00:00 UTC');
        self::assertSame('never', WakeupSettings::runner([], $now)['state']);
        self::assertSame('ok', WakeupSettings::runner(['wakeup_last_run' => '2026-12-11 11:59:00'], $now)['state']);
        self::assertSame('stale', WakeupSettings::runner(['wakeup_last_run' => '2026-12-11 11:55:00'], $now)['state']);
        self::assertStringContainsString('bin/tx9 wakeup:run', WakeupSettings::CRON_LINE);
        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/deploy/cron/tx9-telephony.template');
        self::assertStringContainsString('bin/tx9 wakeup:run', $template);
    }

    public function testDialplanUsesOwnPromptAndIgnoresDoNotDisturb(): void
    {
        $data = new PbxData(prompts: [5 => ['id' => 5, 'name' => 'Weckruf', 'kind' => 'prompt']]);
        $ext = ['id' => 1, 'number' => '101', 'sip_username' => '101-abc', 'do_not_disturb' => 1];
        $settings = ['wakeup_prompt_id' => '5', 'wakeup_ring_seconds' => '20', 'sounds_dir' => '/var/lib/tx9/sounds'];
        $out = (new WakeupGenerator([1 => $ext], new FeatureGenerator($data, [1 => $ext], $settings), $settings))->contexts();
        self::assertStringContainsString('Dial(PJSIP/101-abc&PJSIP/101-abc-web,20)', $out);
        self::assertStringContainsString('Read(TX9_KEY,/var/lib/tx9/sounds/prompt-5,1,,1,6)', $out);
        self::assertSame('', (new WakeupGenerator([], new FeatureGenerator($data, [], []), []))->contexts());
    }
}
