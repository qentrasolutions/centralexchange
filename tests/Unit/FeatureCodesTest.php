<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PbxData;
use Cenx\Provisioning\PhoneConfig;
use Cenx\Telephony\FeatureCodes;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Funktionscodes: Prüfung der Eingabe und Verwendung im Wählplan.
 */
final class FeatureCodesTest extends TestCase
{
    public function testDefaultsAreValidAndUsedWhenNothingIsStored(): void
    {
        self::assertSame(FeatureCodes::DEFAULTS, FeatureCodes::fromSettings([])->all());
        self::assertSame(FeatureCodes::DEFAULTS, FeatureCodes::fromInput([])->all());
    }

    public function testStoredCodesWin(): void
    {
        $codes = FeatureCodes::fromSettings(['feature_code_voicemail' => '*98', 'feature_code_pickup' => '#5']);

        self::assertSame('*98', $codes->get(FeatureCodes::VOICEMAIL));
        self::assertSame('#5', $codes->get(FeatureCodes::PICKUP));
        self::assertSame('*77', $codes->get(FeatureCodes::PROMPT_RECORD));
        self::assertSame('*98', $codes->toSettings()['feature_code_voicemail']);
    }

    public function testBrokenStoredValuesFallBackToDefaults(): void
    {
        $codes = FeatureCodes::fromSettings(['feature_code_voicemail' => '*8']);

        self::assertSame(FeatureCodes::DEFAULTS, $codes->all());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidInput(): iterable
    {
        yield 'ohne Stern' => [[FeatureCodes::VOICEMAIL => '97']];
        yield 'Buchstaben' => [[FeatureCodes::VOICEMAIL => '*9a']];
        yield 'zu lang' => [[FeatureCodes::VOICEMAIL => '*123456']];
        yield 'nur Stern' => [[FeatureCodes::VOICEMAIL => '*']];
        yield 'doppelt' => [[FeatureCodes::DND_ON => '*79']];
        yield 'Anfang eines anderen' => [[FeatureCodes::PICKUP => '*7']];
        yield 'Anlage-Muster' => [[FeatureCodes::FORWARD_ON => '*X.']];
    }

    /**
     * @param array<string, string> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidInput')]
    public function testInvalidInputIsRejected(array $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        FeatureCodes::fromInput($input);
    }

    public function testSpacesAreIgnored(): void
    {
        self::assertSame('*99', FeatureCodes::fromInput([FeatureCodes::VOICEMAIL => ' * 99 '])->get(FeatureCodes::VOICEMAIL));
    }

    public function testDialplanUsesConfiguredCodes(): void
    {
        $settings = [
            'outbound_prefix' => '0',
            'feature_code_voicemail' => '*50',
            'feature_code_pickup' => '#8',
            'feature_code_directed_pickup' => '#9',
            'feature_code_prompt_record' => '*6612',
            'feature_code_queue_login' => '*31',
            'feature_code_queue_logout' => '*32',
            'feature_code_day_night' => '*40',
            'feature_code_dnd_on' => '*21',
            'feature_code_dnd_off' => '*22',
            'feature_code_forward_on' => '*23',
            'feature_code_forward_off' => '*24',
        ];
        $data = new PbxData(
            queues: [['id' => 3, 'name' => 'Support', 'number' => '600', 'strategy' => 'ringall',
                'agent_ring_seconds' => 15, 'max_wait_seconds' => 300, 'wrapup_seconds' => 10,
                'announce_position' => 0, 'announce_frequency' => 60, 'moh_prompt_id' => null,
                'join_prompt_id' => null, 'periodic_prompt_id' => null, 'periodic_seconds' => 45, 'record_calls' => 0,
                'members' => [1], 'fallback_type' => 'hangup', 'fallback_id' => null]],
            schedules: [['id' => 2, 'name' => 'Büro', 'hours' => '{}', 'austrian_holidays' => 0, 'closed_dates' => '']],
        );
        $conf = (new ConfigGenerator())->generate([self::extension()], [], [], $settings, $data)['extensions.conf'];

        self::assertStringContainsString('exten => *50,1,GotoIf', $conf);
        self::assertStringContainsString('exten => #8,1,Pickup()', $conf);
        self::assertStringContainsString('exten => #9100,1,PickupChan(PJSIP/ext100,p)', $conf);
        self::assertStringContainsString('exten => *6612,1,Set(CENX_PROMPT_TARGET=0)', $conf);
        self::assertStringContainsString('exten => _*6612.,1,Set(CENX_PROMPT_TARGET=${FILTER(0123456789,${EXTEN:5})})', $conf);
        self::assertStringContainsString('exten => *31600,1,AddQueueMember', $conf);
        self::assertStringContainsString('exten => *32600,1,RemoveQueueMember', $conf);
        self::assertStringContainsString('exten => *402,1,Answer()', $conf);
        self::assertStringContainsString('exten => *21,1,Answer()', $conf);
        self::assertStringContainsString('Set(DB(cenx/dnd/${FILTER(0123456789,${CENX_EXTENSION})})=1)', $conf);
        self::assertStringContainsString('exten => *22,1,Answer()', $conf);
        self::assertStringContainsString('exten => _*23X.,1,Answer()', $conf);
        self::assertStringContainsString('Set(DB(cenx/cf/${FILTER(0123456789,${CENX_EXTENSION})})=${FILTER(0123456789,${EXTEN:3})})', $conf);
        self::assertStringContainsString('exten => *24,1,Answer()', $conf);
        foreach (['*97,', '*8,', '*77,', '*45600', '*46600', '*282,'] as $old) {
            self::assertStringNotContainsString('exten => ' . $old, $conf);
        }

        // Nebenstelle beachtet Nicht stören und Umleitung vom Telefon
        self::assertStringContainsString('GotoIf($[${DB_EXISTS(cenx/dnd/100)}]?busy)', $conf);
        self::assertStringContainsString('GotoIf($[${DB_EXISTS(cenx/cf/100)}]?phonefwd)', $conf);
        self::assertStringContainsString(
            ' same => n(phonefwd),NoOp(Umleitung per Telefon)' . "\n"
            . ' same => n,Dial(Local/${FILTER(0123456789,${DB_RESULT})}@cenx-forward-100/n,,T)',
            $conf,
        );
    }

    public function testDefaultDialplanKeepsFamiliarCodes(): void
    {
        $conf = (new ConfigGenerator())->generate([self::extension()], [], [], ['outbound_prefix' => '0'])['extensions.conf'];

        foreach (['*97,1,', '*8,1,Pickup', '**100,1,PickupChan', '*77,1,', '*78,1,', '*79,1,', '_*72X.,1,', '*73,1,'] as $code) {
            self::assertStringContainsString('exten => ' . $code, $conf);
        }
    }

    public function testPhoneProvisioningUsesVoicemailCode(): void
    {
        $config = new PhoneConfig(
            mac: '001565000001',
            host: 'pbx.example.at',
            transport: 'udp',
            number: '100',
            displayName: 'Empfang',
            username: 'ext100',
            secret: 'geheim',
            keys: [],
            phonebookBase: 'https://u:p@pbx.example.at/provision/',
            provisioningHost: 'pbx.example.at',
            voicemailCode: '*50',
        );

        self::assertStringContainsString('voice_mail.number.1 = *50', $config->yealink());
        self::assertStringContainsString('>*50</user_mailbox>', $config->snom());
        self::assertStringContainsString('<P33>*50</P33>', $config->grandstream());
        self::assertStringContainsString('account.1.sip_server.1.port = 5060', $config->yealink());

        // Eingestellte SIP-Ports (Einstellungen > Netzwerk) landen in allen Herstellerformaten
        foreach (['udp' => '5070', 'tls' => '5071'] as $transport => $port) {
            $custom = new PhoneConfig(
                mac: '001565000001',
                host: 'pbx.example.at',
                transport: $transport,
                number: '100',
                displayName: 'Empfang',
                username: 'ext100',
                secret: 'geheim',
                keys: [],
                phonebookBase: 'https://u:p@pbx.example.at/provision/',
                provisioningHost: 'pbx.example.at',
                sipPort: 5070,
                sipTlsPort: 5071,
            );
            self::assertStringContainsString('account.1.sip_server.1.port = ' . $port, $custom->yealink());
            self::assertStringContainsString('pbx.example.at:' . $port, $custom->snom());
            self::assertStringContainsString('<P47>pbx.example.at:' . $port . '</P47>', $custom->grandstream());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function extension(): array
    {
        return [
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

    public function testNewCodesAfterUpdateDoNotResetCustomCodes(): void
    {
        // Vor dem Update auf *21 gelegt; Follow Me hätte standardmäßig auch *21
        $codes = FeatureCodes::fromSettings(['feature_code_dnd_on' => '*21', 'feature_code_voicemail' => '*9']);

        self::assertSame('*21', $codes->get(FeatureCodes::DND_ON));
        self::assertSame('*9', $codes->get(FeatureCodes::VOICEMAIL));
        self::assertNotSame('*21', $codes->get(FeatureCodes::FOLLOWME_TOGGLE));
        self::assertStringStartsNotWith('*9', $codes->get(FeatureCodes::SPY_LISTEN));
        self::assertCount(count(FeatureCodes::DEFAULTS), array_unique($codes->all()));
    }

    public function testDeskPhonesGetMandatorySrtpOnlyOverTls(): void
    {
        $config = static fn (string $transport): PhoneConfig => new PhoneConfig(
            mac: '001565000001',
            host: 'pbx.example.at',
            transport: $transport,
            number: '100',
            displayName: 'Empfang',
            username: 'ext100',
            secret: 'geheim',
            keys: [],
            phonebookBase: 'https://u:p@pbx.example.at/provision/',
            provisioningHost: 'pbx.example.at',
        );

        $tls = $config('tls');
        self::assertStringContainsString("account.1.srtp_encryption = 2\n", $tls->yealink());
        self::assertStringContainsString('<user_srtp idx="1" perm="">on</user_srtp>', $tls->snom());
        self::assertStringContainsString('<user_savp idx="1" perm="">mandatory</user_savp>', $tls->snom());
        self::assertStringContainsString('<P183>2</P183>', $tls->grandstream());

        $udp = $config('udp');
        self::assertStringContainsString("account.1.srtp_encryption = 0\n", $udp->yealink());
        self::assertStringContainsString('<user_savp idx="1" perm="">off</user_savp>', $udp->snom());
        self::assertStringContainsString('<P183>0</P183>', $udp->grandstream());
    }
}
