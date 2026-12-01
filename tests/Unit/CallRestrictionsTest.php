<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\CallRestrictions;
use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\PbxData;
use Cenx\Telephony\BlocklistImport;
use Cenx\Telephony\CountryCodes;
use Cenx\Telephony\RestrictionPresets;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Zentrale Anrufbeschränkungen, Sperrliste in beide Richtungen und Import.
 */
final class CallRestrictionsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function extension(int $id, string $number): array
    {
        return [
            'id' => $id,
            'number' => $number,
            'display_name' => 'Nebenstelle ' . $number,
            'email' => null,
            'sip_username' => 'ext' . $number,
            'sip_secret' => 'GeheimGeheimGeheim1234',
            'max_contacts' => 1,
            'outbound_caller_id' => null,
            'caller_id_restricted' => 0,
            'outbound_permission' => 'premium',
            'voicemail_enabled' => 0,
            'voicemail_pin' => '1234',
            'do_not_disturb' => 0,
            'forward_always' => null,
            'forward_busy' => null,
            'forward_no_answer' => null,
            'forward_unavailable' => null,
            'ring_timeout_seconds' => 20,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function generate(PbxData $data): array
    {
        return (new ConfigGenerator())->generate(
            [self::extension(1, '100'), self::extension(2, '101'), self::extension(3, '102')],
            [[
                'id' => 1, 'name' => 'Provider', 'host' => 'sip.provider.at', 'port' => 5060, 'transport' => 'udp',
                'auth_mode' => 'ip', 'username' => null, 'secret' => null, 'from_user' => null,
                'from_domain' => null, 'outbound_proxy' => null, 'caller_id_number' => null, 'codecs' => 'alaw',
                'is_emergency_trunk' => 1,
            ]],
            [],
            ['outbound_prefix' => '0'],
            $data,
        );
    }

    public function testWithoutRestrictionsDialplanIsUnchanged(): void
    {
        $files = $this->generate(new PbxData());

        self::assertStringNotContainsString('restricted', $files['extensions.conf']);
        self::assertStringNotContainsString('CENX_EXEMPT', $files['extensions.conf']);
        self::assertStringNotContainsString('CENX_EXEMPT', $files['pjsip.conf']);
    }

    public function testOutboundRestrictionWithExceptionsForExtensionAndGroup(): void
    {
        $files = $this->generate(new PbxData(
            groups: [['id' => 9, 'name' => 'Geschäftsführung', 'members' => [3], 'pickup_enabled' => 1,
                'paging_number' => null]],
            restrictions: [
                [
                    'id' => 4, 'name' => 'Mehrwert', 'prefixes' => '0900,0930', 'direction' => 'outbound',
                    'exempt_extensions' => [2], 'exempt_groups' => [9],
                ],
                ['id' => 5, 'name' => 'Satellit', 'prefixes' => '00870,00881', 'direction' => 'both'],
            ],
        ));
        $plan = $files['extensions.conf'];
        $pjsip = $files['pjsip.conf'];

        // Nach der Berechtigungsstufe, vor dem Wählen
        $route = substr($plan, (int) strpos($plan, '[cenx-route]'));
        $denied = strpos($route, '?denied)');
        $restricted = strpos($route, 'REGEX("^(0900|0930)" ${EXTEN})} & ${REGEX("-4-" ${CENX_EXEMPT})} = 0]?restricted)');
        self::assertNotFalse($restricted);
        self::assertLessThan($restricted, $denied);
        self::assertLessThan(strpos($route, 'Dial(PJSIP/'), $restricted);
        self::assertStringContainsString('REGEX("^(00870|00881)" ${EXTEN})} & ${REGEX("-5-" ${CENX_EXEMPT})} = 0]?restricted)', $route);
        self::assertStringContainsString(' same => n(restricted),NoOp(Gesperrte Rufnummer ${EXTEN})', $route);

        // 101 ist selbst ausgenommen, 102 über die Gruppe, 100 gar nicht
        self::assertStringContainsString('set_var=CENX_EXEMPT=-4-', $pjsip);
        self::assertSame(4, substr_count($pjsip, 'set_var=CENX_EXEMPT=-4-'), 'Telefon und Browser je Nebenstelle');
        self::assertStringContainsString("[cenx-forward-100]\nexten => _X.,1,Set(CENX_PERM=4)\n same => n,Set(CENX_OUTBOUND_CID=)\n"
            . " same => n,Set(CENX_EXEMPT=)\n", $plan);
        self::assertStringContainsString(" same => n,Set(CENX_EXEMPT=-4-)\n same => n,Goto(cenx-internal,\${EXTEN},1)", $plan);

        // Notrufe laufen nicht über cenx-route
        self::assertStringContainsString("exten => 112,1,Goto(cenx-emergency,112,1)\n", $plan);

        // "both" prüft auch eingehende Anrufer
        self::assertStringContainsString('GotoIf(${REGEX("^(00870|00881)" ${CENX_CALLER})}?block)', $plan);
        self::assertStringNotContainsString('REGEX("^(0900|0930)" ${CENX_CALLER})', $plan);
    }

    public function testInboundOnlyRestrictionDoesNotTouchOutboundRoute(): void
    {
        $plan = $this->generate(new PbxData(restrictions: [
            ['id' => 1, 'name' => 'Nigeria', 'prefixes' => '00234', 'direction' => 'inbound'],
        ]))['extensions.conf'];

        self::assertStringNotContainsString('?restricted)', $plan);
        self::assertStringContainsString('Set(CENX_CALLER=00${CENX_CALLER:1})', $plan);
        self::assertStringContainsString('GotoIf(${REGEX("^(00234)" ${CENX_CALLER})}?block)', $plan);
    }

    public function testBlockedNumbersPerDirection(): void
    {
        $plan = $this->generate(new PbxData(
            blockedNumbers: ['+4312345678'],
            blockedOutbound: ['+436641234567', '0049301234567'],
        ))['extensions.conf'];

        self::assertStringContainsString('GotoIf($[${DIALPLAN_EXISTS(cenx-blocked-out,${EXTEN},1)}]?restricted)', $plan);
        $out = substr($plan, (int) strpos($plan, '[cenx-blocked-out]'));
        $out = substr($out, 0, (int) strpos($out, "\n\n"));
        self::assertStringContainsString("exten => 06641234567,1,Return()\n", $out);
        self::assertStringContainsString("exten => 00436641234567,1,Return()\n", $out);
        self::assertStringContainsString('exten => 0049301234567,1,Return()', $out);
        self::assertStringNotContainsString('exten => 49301234567', $out);
        self::assertStringNotContainsString('+', $out);
        self::assertStringNotContainsString('12345678,', $out, 'nur eingehend gesperrt');

        $in = substr($plan, (int) strpos($plan, '[cenx-blocked]'));
        self::assertStringContainsString("exten => 012345678,1,Hangup(21)\n", $in);
        self::assertStringNotContainsString('06641234567', substr($in, 0, (int) strpos($in, "\n\n")));
    }

    public function testPrefixesAreNormalised(): void
    {
        self::assertSame(['0900', '0049', '00870'], CallRestrictions::normalizePrefixes("0900, +49\n00 870;0900"));
        self::assertSame(['1', '00'], CallRestrictions::parsePrefixes('1,x,00,;1'));

        $this->expectException(InvalidArgumentException::class);
        CallRestrictions::normalizePrefixes('09*0');
    }

    public function testPresetsAndCountriesAreValidPrefixes(): void
    {
        foreach (RestrictionPresets::all() as $key => $preset) {
            self::assertNotSame([], $preset['prefixes'], $key);
            self::assertSame($preset['prefixes'], CallRestrictions::parsePrefixes(implode(',', $preset['prefixes'])), $key);
            self::assertLessThanOrEqual(32, strlen($key));
        }
        $countries = CountryCodes::all();
        self::assertGreaterThan(180, count($countries));
        self::assertSame('Kuba', CountryCodes::name('53'));
        self::assertSame(['001876', '001658'], CountryCodes::prefixes('1876,1658'));
        foreach (array_keys($countries) as $codes) {
            self::assertLessThanOrEqual(32, strlen('country:' . $codes));
            foreach (CountryCodes::prefixes((string) $codes) as $prefix) {
                self::assertMatchesRegularExpression('/^00[1-9][0-9]{0,3}$/', $prefix);
            }
        }
    }

    public function testImportReadsCsvWithHeader(): void
    {
        $csv = "\xEF\xBB\xBFRufnummer;Richtung;Grund\n+43 664 123 4567;ausgehend;Kostenfalle\n"
            . "0900 123456;;Mehrwert\nanonym;both;\nkaputt;;\n";
        $result = BlocklistImport::parse($csv, 'inbound');

        self::assertSame([
            '+436641234567' => ['number' => '+436641234567', 'direction' => 'outbound', 'description' => 'Kostenfalle'],
            '0900123456' => ['number' => '0900123456', 'direction' => 'inbound', 'description' => 'Mehrwert'],
            'anonymous' => ['number' => 'anonymous', 'direction' => 'inbound', 'description' => ''],
        ], $result['entries']);
        self::assertCount(1, $result['errors']);
        self::assertStringContainsString('Zeile 5', $result['errors'][0]);
    }

    public function testImportReadsPlainList(): void
    {
        $text = "# Sperrliste\n06641234567\n+49 30 1234567; Werbung, lästig\n0043 1 999999\toutbound\n\n06641234567\n";
        $result = BlocklistImport::parse($text);

        self::assertSame([], $result['errors']);
        self::assertSame(['06641234567', '+49301234567', '00431999999'], array_keys($result['entries']));
        self::assertSame('Werbung, lästig', $result['entries']['+49301234567']['description']);
        self::assertSame('both', $result['entries']['+49301234567']['direction']);
        self::assertSame('outbound', $result['entries']['00431999999']['direction']);
    }

    public function testImportRejectsEmptyFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BlocklistImport::parse("  \n");
    }
}
