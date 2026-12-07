<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Asterisk\ConfigGenerator;
use Tx9\Provisioning\MobileProvisioning;
use Tx9\Provisioning\PhoneConfig;
use Tx9\Telephony\Codecs;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Codecs je Gerätetyp und Nebenstelle: Listen, Asterisk-Konfiguration, Provisionierung.
 */
final class CodecsTest extends TestCase
{
    public function testDefaultsKeepPreviousBehaviour(): void
    {
        $codecs = Codecs::fromSettings([]);

        self::assertSame(['g722', 'alaw', 'ulaw'], $codecs->desk([]));
        self::assertSame(['opus', 'g722', 'alaw', 'ulaw'], $codecs->mobile([]));
        self::assertSame(['opus', 'g722', 'alaw', 'ulaw'], $codecs->webrtc());
        self::assertTrue($codecs->inherits(Codecs::DESK));
    }

    public function testParseAcceptsCommonSpellingsAndRejectsUnknown(): void
    {
        self::assertSame(['g729', 'alaw', 'ulaw'], Codecs::parse('G.729a, PCMA ,g711u,alaw'));
        self::assertSame([], Codecs::parse(' , ', allowEmpty: true));

        $this->expectException(InvalidArgumentException::class);
        Codecs::parse('g723');
    }

    public function testTypeAndExtensionOverrides(): void
    {
        $codecs = Codecs::fromSettings([
            'codecs_default' => 'alaw,g722',
            'codecs_desk' => '',
            'codecs_mobile' => 'g729,alaw',
            'codecs_webrtc' => '',
        ]);

        self::assertSame(['alaw', 'g722'], $codecs->desk(['codecs' => null]));
        self::assertSame(['ulaw'], $codecs->desk(['codecs' => 'ulaw']));
        self::assertSame(['g729', 'alaw'], $codecs->mobile([]));
        self::assertSame(['opus', 'alaw'], $codecs->mobile(['mobile_codecs' => 'opus,alaw']));
        // Webclient übernimmt den Standard, aber nur browsertaugliche Codecs
        self::assertSame(['alaw', 'g722'], $codecs->webrtc());
    }

    public function testWebrtcNeverGetsG729AndKeepsG711(): void
    {
        $codecs = Codecs::fromSettings(['codecs_default' => 'g729,gsm', 'codecs_webrtc' => '']);

        self::assertSame(['alaw', 'ulaw'], $codecs->webrtc());
        self::assertSame(['g722', 'alaw', 'ulaw'], Codecs::webrtcSafe(['g729', 'g722']));

        $this->expectException(InvalidArgumentException::class);
        Codecs::fromInput(['default' => 'alaw', 'webrtc' => 'opus,g729']);
    }

    public function testInvalidStoredValueFallsBackToDefault(): void
    {
        $codecs = Codecs::fromSettings(['codecs_mobile' => 'g723;x', 'codecs_default' => '']);

        self::assertSame(Codecs::DEFAULTS['default'], $codecs->raw()['default']);
        self::assertSame(['opus', 'g722', 'alaw', 'ulaw'], $codecs->mobile([]));
    }

    public function testChecklistOrdersByPositionThenCatalog(): void
    {
        self::assertSame(
            'g729,alaw,opus,ulaw',
            Codecs::fromChecklist(['alaw', 'ulaw', 'g729', 'opus', 'bogus'], ['alaw' => '2', 'g729' => '1', 'ulaw' => '']),
        );
        self::assertSame('', Codecs::fromChecklist([], []));
    }

    public function testAvailabilityKnowsOpenSourceOpus(): void
    {
        self::assertTrue(Codecs::available('opus', ['codec_opus' => false, 'codec_opus_open_source' => true]));
        self::assertFalse(Codecs::available('g729', ['codec_g729' => false]));
        self::assertNull(Codecs::available('g729', null));
        self::assertContains('codec_opus_open_source', Codecs::modules());
        self::assertContains('codec_g729', Codecs::modules());
    }

    public function testPathShowsDirectTranscodeAndMissingModule(): void
    {
        $loaded = ['codec_alaw' => true, 'codec_ulaw' => true, 'codec_g722' => true, 'codec_g729' => false];

        self::assertSame('direct', Codecs::path(['alaw', 'g722'], ['alaw'], $loaded)['kind']);

        $g729 = Codecs::path(['g729', 'alaw'], ['alaw', 'g722'], $loaded);
        self::assertSame('missing', $g729['kind']);
        self::assertSame(['g729', 'alaw'], [$g729['from'], $g729['to']]);
        self::assertSame(['codec_g729'], $g729['missing']);

        $loaded['codec_g729'] = true;
        self::assertSame('transcode', Codecs::path(['g729', 'alaw'], ['alaw'], $loaded)['kind']);
        self::assertSame('unknown', Codecs::path(['g729'], ['alaw'], null)['kind']);
        self::assertSame('g722', Codecs::path(['opus', 'g722'], ['alaw', 'g722'], $loaded)['to']);
    }

    public function testAsteriskEndpointsUseConfiguredCodecs(): void
    {
        $ext = [
            'id' => 1,
            'number' => '100',
            'display_name' => 'Empfang',
            'sip_username' => 'ext100',
            'sip_secret' => 'GeheimGeheimGeheim1234',
            'max_contacts' => 3,
            'outbound_permission' => 'mobile',
            'voicemail_enabled' => 0,
            'ring_timeout_seconds' => 20,
            'mobile_devices' => [['id' => 7, 'secret' => 'MobilGeheim1234567890ab']],
        ];
        $other = ['id' => 2, 'number' => '101', 'sip_username' => 'ext101', 'codecs' => 'alaw',
            'mobile_codecs' => 'opus,alaw', 'mobile_devices' => [['id' => 8, 'secret' => 'MobilGeheim1234567890cd']]] + $ext;
        $settings = ['codecs_mobile' => 'g729,alaw', 'codecs_default' => 'g722,alaw,ulaw,g729', 'codecs_webrtc' => ''];
        $sections = self::sections((new ConfigGenerator())->generate([$ext, $other], [], [], $settings)['pjsip.conf']);

        self::assertSame('g722,alaw,ulaw,g729', $sections['ext100']['allow']);
        self::assertSame('g729,alaw', $sections['ext100-m7']['allow']);
        self::assertSame('g722,alaw,ulaw', $sections['ext100-web']['allow']);
        self::assertSame('alaw', $sections['ext101']['allow']);
        self::assertSame('opus,alaw', $sections['ext101-m8']['allow']);
    }

    public function testDeskPhonesGetCodecsPerVendor(): void
    {
        $config = new PhoneConfig(
            mac: '001565000001',
            host: 'pbx.example.at',
            transport: 'udp',
            number: '100',
            displayName: 'Empfang',
            username: 'ext100',
            secret: 's',
            keys: [],
            phonebookBase: 'https://pbx/',
            provisioningHost: 'pbx',
            codecs: ['g729', 'alaw', 'gsm'],
        );

        $yealink = $config->yealink();
        self::assertStringContainsString("account.1.codec.g729.enable = 1\naccount.1.codec.g729.priority = 1", $yealink);
        self::assertStringContainsString("account.1.codec.pcma.enable = 1\naccount.1.codec.pcma.priority = 2", $yealink);
        self::assertStringContainsString('account.1.codec.g722.enable = 0', $yealink);
        self::assertStringContainsString('account.1.codec.opus.enable = 0', $yealink);

        self::assertStringContainsString(
            '<codec_priority_list idx="1" perm="">g729,pcma,gsm,telephone-event</codec_priority_list>',
            $config->snom(),
        );

        $gs = $config->grandstream();
        self::assertStringContainsString('<P57>18</P57>', $gs);
        self::assertStringContainsString('<P58>8</P58>', $gs);
        self::assertStringContainsString('<P59>3</P59>', $gs);
        self::assertStringContainsString('<P98>3</P98>', $gs);

        // Ohne Liste bleibt die Werkseinstellung des Telefons
        $plain = new PhoneConfig('001565000001', 'pbx', 'udp', '100', 'A', 'u', 's', [], 'https://x/', 'pbx');
        self::assertStringNotContainsString('account.1.codec.', $plain->yealink());
        self::assertStringNotContainsString('<P57>', $plain->grandstream());
    }

    public function testLinphoneGetsCodecOrder(): void
    {
        $account = [
            'display_name' => 'Anna',
            'extension' => '100',
            'username' => 'ext100-m7',
            'password' => 'x',
            'domain' => 'pbx.example.at',
            'transport' => 'tcp',
            'port' => 5060,
            'srtp' => false,
            'server' => 'https://pbx.example.at',
            'label' => 'Handy',
            'carddav' => 'https://pbx.example.at/carddav/',
            'carddav_realm' => 'TX9',
            'codecs' => ['g729', 'alaw'],
        ];
        $xml = MobileProvisioning::linphoneXml($account);

        self::assertMatchesRegularExpression(
            '#<section name="audio_codec_0">\s*<entry name="mime" overwrite="true">G729</entry>\s*'
                . '<entry name="rate" overwrite="true">8000</entry>\s*<entry name="channels" overwrite="true">1</entry>\s*'
                . '<entry name="enabled" overwrite="true">1</entry>#',
            $xml,
        );
        self::assertMatchesRegularExpression('#name="audio_codec_1">\s*<entry name="mime" overwrite="true">PCMA</entry>#', $xml);
        self::assertMatchesRegularExpression(
            '#<entry name="mime" overwrite="true">opus</entry>\s*<entry name="rate" overwrite="true">48000</entry>'
                . '\s*<entry name="channels" overwrite="true">2</entry>\s*<entry name="enabled" overwrite="true">0</entry>#',
            $xml,
        );
        self::assertSame(['g729', 'alaw'], MobileProvisioning::json($account)['sip']['codecs']);
    }

    /**
     * @return array<string, array<string, string>> nur Endpunkte
     */
    private static function sections(string $conf): array
    {
        $out = [];
        foreach (preg_split('/^\[/m', $conf) ?: [] as $block) {
            if (!preg_match('/^([^\]]+)\]\n(.*)$/s', $block, $m) || !str_contains($m[2], "type=endpoint\n")) {
                continue;
            }
            foreach (explode("\n", $m[2]) as $line) {
                if (str_contains($line, '=') && !str_starts_with($line, ';')) {
                    [$k, $v] = explode('=', $line, 2);
                    $out[$m[1]][$k] ??= $v;
                }
            }
        }

        return $out;
    }
}
