<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Asterisk\ConfigGenerator;
use Tx9\Asterisk\PbxData;
use Tx9\Asterisk\QueueCallbackGenerator;
use Tx9\Telephony\QueueCallbacks;
use PHPUnit\Framework\TestCase;

final class QueueCallbackDialplanTest extends TestCase
{
    private const EXT = [
        'id' => 1, 'number' => '201', 'display_name' => 'Anna', 'sip_username' => 'e201', 'sip_secret' => 'x',
        'outbound_permission' => 'mobile', 'voicemail_enabled' => 0,
    ];

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function queue(array $overrides = []): array
    {
        return $overrides + [
            'id' => 3, 'name' => 'Kundendienst', 'number' => '600', 'strategy' => 'rrmemory',
            'agent_ring_seconds' => 15, 'wrapup_seconds' => 10, 'record_calls' => 0, 'members' => [1],
            'moh_prompt_id' => null, 'join_prompt_id' => null, 'periodic_prompt_id' => null, 'periodic_seconds' => 60,
            'announce_position' => 1, 'announce_frequency' => 60, 'announce_holdtime' => 0,
            'max_wait_seconds' => 300, 'fallback_type' => 'hangup', 'fallback_id' => null, 'fallback_number' => null,
            'callback_enabled' => 1, 'callback_key' => '1', 'callback_offer_seconds' => 45,
            'callback_prompt_id' => null, 'callback_confirm_prompt_id' => null, 'callback_attempts' => 3,
            'callback_retry_seconds' => 120, 'callback_expire_minutes' => 90, 'callback_permission' => 'mobile',
            'callback_caller_id' => '+4312345678',
        ];
    }

    /**
     * @param array<string, mixed> $queue
     * @param array<string, string> $settings
     * @return array<string, string>
     */
    private static function generate(array $queue, array $settings = [], array $prompts = []): array
    {
        return (new ConfigGenerator())->generate(
            [self::EXT],
            [],
            [],
            $settings + ['queue_callback_dir' => '/var/spool/asterisk/tx9-callback'],
            new PbxData(queues: [$queue], prompts: $prompts),
        );
    }

    public function testWithoutCallbackTheQueueStaysAsBefore(): void
    {
        $files = self::generate(self::queue(['callback_enabled' => 0]));

        self::assertStringContainsString(" same => n,Queue(tx9-queue-3,t,,,300)\n", $files['extensions.conf']);
        self::assertStringNotContainsString('tx9-qcb', $files['extensions.conf']);
        self::assertStringNotContainsString('context=', $files['queues.conf']);
        self::assertStringContainsString("announce-holdtime=no\n", $files['queues.conf']);
    }

    public function testCallerStaysInQueueAndHearsOfferAsPeriodicAnnouncement(): void
    {
        $files = self::generate(self::queue(['announce_holdtime' => 1]));
        $conf = $files['queues.conf'];

        self::assertStringContainsString("announce-holdtime=yes\n", $conf);
        self::assertStringContainsString("context=tx9-qcb-key-3\n", $conf);
        self::assertStringContainsString(
            "periodic-announce=/var/lib/tx9/sounds/callback-offer-de-1\n"
                . "periodic-announce-frequency=45\nperiodic-announce-startdelay=45\n",
            $conf,
        );
        $plan = $files['extensions.conf'];
        // Ein einziges Queue(), Rückkehr an den alten Platz über die Marke wait
        self::assertStringContainsString(
            " same => n(wait),Set(TX9_QLEFT=\$[300 - (\${EPOCH} - \${TX9_QSTART})])\n"
                . " same => n,GotoIf(\$[\${TX9_QLEFT} < 1]?timeout)\n"
                . " same => n,Queue(tx9-queue-3,t,,,\${TX9_QLEFT},,,,,\${TX9_QPOS})\n"
                . " same => n(timeout),NoOp(Warteschlange verlassen: \${QUEUESTATUS})\n",
            $plan,
        );
        self::assertStringContainsString(
            "[tx9-qcb-key-3] ; Kundendienst\nexten => 1,1,Set(TX9_QPOS=\${QUEUEPOSITION})\n"
                . " same => n,Goto(tx9-qcb-3,s,1)\n",
            $plan,
        );
    }

    public function testRequestIsWrittenAsOneLineWithPositionAndConfirmation(): void
    {
        $plan = self::generate(self::queue())['extensions.conf'];

        self::assertStringContainsString(
            'Set(FILE(/var/spool/asterisk/tx9-callback/req-${TX9_CBUID}.txt)=queue=3|number=${TX9_CBNUM}'
                . '|caller=${FILTER(0123456789+,${CALLERID(num)})}|position=${FILTER(0123456789,${TX9_QPOS})}'
                . '|waited=${TX9_QWAITED}|uniqueid=${TX9_CBUID}|end=1)',
            $plan,
        );
        // Anonyme Anrufer tippen ihre Nummer ein; nach zwei Fehlversuchen zurück an den Platz
        self::assertStringContainsString('GotoIf($[${LEN(${TX9_CBNUM})} < 3]?enter)', $plan);
        self::assertStringContainsString('GotoIf($[${TX9_CBTRIES} > 2]?tx9-queue-3,s,wait)', $plan);
        self::assertStringContainsString(' same => n,Playback(auth-thankyou&vm-goodbye)', $plan);
    }

    public function testPlaceholderKeepsPositionAndAgentDialsTheCaller(): void
    {
        $plan = self::generate(self::queue())['extensions.conf'];

        self::assertStringContainsString(
            "Queue(tx9-queue-3,,,,5400,,,tx9-qcb-agent,,\${IF(\$[0\${TX9_CBPOS} > 0]?\${TX9_CBPOS}:)})",
            $plan,
        );
        self::assertStringContainsString('Set(__TX9_CBID=', $plan);
        self::assertStringContainsString('Set(CALLERID(name)=Rückruf ${CALLERID(num)})', $plan);
        self::assertStringContainsString(
            'Dial(Local/${TX9_CBID}-${TX9_CBNUM}@tx9-qcb-out-3/n,45,r(ring))',
            $plan,
        );
        // Nach außen mit eigener Berechtigung und Rufnummer, intern direkt
        self::assertStringContainsString(
            "[tx9-qcb-out-3]\nexten => _X.,1,Set(TX9_CBNUM=\${FILTER(0123456789,\${CUT(EXTEN,-,2)})})\n"
                . " same => n,GotoIf(\$[\"\${TX9_CBNUM:0:1}\" != \"0\"]?tx9-local,\${TX9_CBNUM},1)\n"
                . " same => n,Set(TX9_PERM=2)\n same => n,Set(TX9_OUTBOUND_CID=+4312345678)\n",
            $plan,
        );
        self::assertStringContainsString(
            "[tx9-qcb-dialend]\nexten => s,1,Set(FILE(/var/spool/asterisk/tx9-callback/dial-\${TX9_CBID}.txt)"
                . '=answered=1|agent=${TX9_CBAGENT}|dialstatus=${DIALSTATUS}|end=1)',
            $plan,
        );
    }

    public function testOwnPromptsAndOtherKeys(): void
    {
        $prompts = [
            11 => ['kind' => 'prompt', 'rate' => 8000],
            12 => ['kind' => 'prompt', 'rate' => 8000],
            13 => ['kind' => 'prompt', 'rate' => 8000],
        ];
        $files = self::generate(self::queue([
            'callback_key' => '*',
            'callback_prompt_id' => 11,
            'callback_confirm_prompt_id' => 12,
            'periodic_prompt_id' => 13,
        ]), [], $prompts);

        self::assertStringContainsString(
            "periodic-announce=/var/lib/tx9/sounds/prompt-13,/var/lib/tx9/sounds/prompt-11\n",
            $files['queues.conf'],
        );
        self::assertStringContainsString("exten => *,1,Set(TX9_QPOS=\${QUEUEPOSITION})\n", $files['extensions.conf']);
        self::assertStringContainsString('Playback(/var/lib/tx9/sounds/prompt-12)', $files['extensions.conf']);
        self::assertSame('callback-offer-en-star', QueueCallbackGenerator::offerSoundName('en', '*'));
        self::assertSame('1', QueueCallbackGenerator::key(['callback_key' => 'x']));
    }

    public function testOfferSoundIsConcatenatedFromSystemPrompts(): void
    {
        $base = sys_get_temp_dir() . '/tx9-offer-' . bin2hex(random_bytes(4));
        mkdir($base . '/en/digits', 0777, true);
        mkdir($base . '/out');
        file_put_contents($base . '/en/to-call-this-number.gsm', 'AAA');
        file_put_contents($base . '/en/vm-press.gsm', 'BBB');
        file_put_contents($base . '/en/digits/2.gsm', 'CC');

        self::assertTrue(QueueCallbackGenerator::buildOfferSound([$base], 'de', '2', $base . '/out'));
        self::assertSame('AAABBBCC', file_get_contents($base . '/out/callback-offer-de-2.gsm'));
        // Fehlt ein Teil, gibt es keine Datei
        self::assertFalse(QueueCallbackGenerator::buildOfferSound([$base], 'de', '5', $base . '/out'));
        self::assertFileDoesNotExist($base . '/out/callback-offer-de-5.gsm');
        array_map('unlink', [...glob($base . '/en/digits/*'), ...glob($base . '/en/*.gsm'), ...glob($base . '/out/*')]);
        rmdir($base . '/en/digits');
        rmdir($base . '/en');
        rmdir($base . '/out');
        rmdir($base);
    }

    public function testCallerNumbersBecomeDialable(): void
    {
        self::assertSame('06641234567', QueueCallbacks::dialable('+43 664 1234567'));
        self::assertSame('06641234567', QueueCallbacks::dialable('00436641234567'));
        self::assertSame('06641234567', QueueCallbacks::dialable('436641234567'));
        self::assertSame('0049301234567', QueueCallbacks::dialable('+49301234567'));
        self::assertSame('201', QueueCallbacks::dialable('201'));
        self::assertNull(QueueCallbacks::dialable('anonymous'));
        self::assertSame(['a' => '1', 'end' => '1'], QueueCallbacks::parseLine("a=1|end=1\n"));
        self::assertSame('5-2-0664', QueueCallbacks::placeholderExten(['id' => 5, 'attempts' => 1, 'position' => 2, 'number' => '0664']));
        self::assertSame('5-0-0664', QueueCallbacks::placeholderExten(['id' => 5, 'attempts' => 2, 'position' => 2, 'number' => '0664']));
    }
}
