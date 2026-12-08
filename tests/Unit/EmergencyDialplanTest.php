<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Asterisk\ConfigGenerator;
use Tx9\Asterisk\PbxData;
use Tx9\Mail\EmergencyNotifier;
use Tx9\Telephony\EmergencyNumbers;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Frei einrichtbare Notrufnummern im Wählplan (F-TEL-07).
 */
final class EmergencyDialplanTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function trunk(array $overrides): array
    {
        return $overrides + [
            'name' => 'Provider',
            'host' => 'sip.provider.at',
            'port' => 5060,
            'transport' => 'udp',
            'auth_mode' => 'ip',
            'username' => null,
            'secret' => null,
            'from_user' => null,
            'from_domain' => null,
            'outbound_proxy' => null,
            'caller_id_number' => '+4312345678',
            'codecs' => 'alaw',
            'is_emergency_trunk' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function emergency(array $overrides): array
    {
        return $overrides + [
            'id' => 1,
            'name' => 'Rettung',
            'number' => '144',
            'trunk1_id' => null,
            'trunk2_id' => null,
            'trunk3_id' => null,
            'trunk4_id' => null,
            'trunk5_id' => null,
            'caller_id' => '',
            'notify' => 1,
        ];
    }

    /**
     * @param list<array<string, mixed>>|null $numbers
     * @param array<string, string> $settings
     */
    private function plan(?array $numbers, array $settings = []): string
    {
        $extension = [
            'id' => 1, 'number' => '100', 'display_name' => 'Empfang', 'email' => '', 'sip_username' => 'ext100',
            'sip_secret' => 'GeheimGeheimGeheim1234', 'max_contacts' => 3, 'outbound_caller_id' => null,
            'caller_id_restricted' => 1, 'outbound_permission' => 'internal', 'voicemail_enabled' => 0,
            'voicemail_pin' => '', 'do_not_disturb' => 0, 'forward_always' => null, 'forward_busy' => null,
            'forward_no_answer' => null, 'forward_unavailable' => null, 'ring_timeout_seconds' => 20,
        ];
        $trunks = [
            self::trunk(['id' => 1, 'name' => 'A1']),
            self::trunk(['id' => 2, 'name' => 'Magenta']),
            self::trunk(['id' => 3, 'name' => 'Netplanet', 'is_emergency_trunk' => 1]),
        ];

        return (new ConfigGenerator())->generate(
            [$extension],
            $trunks,
            [],
            $settings + ['outbound_prefix' => '0'],
            new PbxData(emergencyNumbers: $numbers),
        )['extensions.conf'];
    }

    private static function section(string $plan, string $context): string
    {
        $start = strpos($plan, "[{$context}]");
        self::assertNotFalse($start, "Kontext {$context} fehlt");
        $end = strpos($plan, "\n[", $start + 1);

        return substr($plan, $start, $end === false ? null : $end - $start);
    }

    public function testConfiguredNumbersReplaceTheBuiltInList(): void
    {
        $plan = $this->plan([
            self::emergency(['id' => 1, 'number' => '144']),
            self::emergency(['id' => 2, 'name' => 'Gesundheitsberatung', 'number' => '1450']),
        ]);
        $internal = self::section($plan, 'tx9-internal');

        self::assertStringContainsString("exten => 144,1,Goto(tx9-emergency,144,1)\n", $internal);
        self::assertStringContainsString("exten => 0144,1,Goto(tx9-emergency,144,1)\n", $internal);
        self::assertStringContainsString("exten => 1450,1,Goto(tx9-emergency,1450,1)\n", $internal);
        self::assertStringContainsString("exten => 01450,1,Goto(tx9-emergency,1450,1)\n", $internal);
        // 112 ist nicht eingerichtet und wird wie eine normale Nummer gewählt
        self::assertStringNotContainsString('exten => 112,', $internal);
    }

    public function testWithoutListTheBuiltInNumbersStay(): void
    {
        $internal = self::section($this->plan(null), 'tx9-internal');

        self::assertStringContainsString("exten => 112,1,Goto(tx9-emergency,112,1)\n", $internal);
        self::assertStringContainsString("exten => 0133,1,Goto(tx9-emergency,133,1)\n", $internal);
    }

    public function testRoutesFollowTheConfiguredOrder(): void
    {
        $plan = $this->plan([self::emergency(['trunk1_id' => 2, 'trunk2_id' => 1, 'trunk3_id' => 99])]);
        $emergency = self::section($plan, 'tx9-emergency');
        $own = substr($emergency, 0, (int) strpos($emergency, 'exten => _X.'));

        self::assertStringContainsString('exten => 144,1,NoOp(NOTRUF 144 Rettung', $own);
        self::assertLessThan(strpos($own, '@tx9-trunk-1,'), strpos($own, '@tx9-trunk-2,'));
        // Netplanet ist nicht eingestellt, unbekannte Trunks werden übergangen
        self::assertStringNotContainsString('@tx9-trunk-3,', $own);
        // Ausweichen nur bei technischem Fehler
        self::assertStringContainsString('"${DIALSTATUS}" != "CHANUNAVAIL"', $own);
        // Notrufe laufen nie über Berechtigung, Sperren oder Limit
        self::assertStringNotContainsString('TX9_PERM', $emergency);
        self::assertStringNotContainsString('GROUP_COUNT', $emergency);
    }

    public function testAutomaticRouteUsesEmergencyTrunkFirst(): void
    {
        $own = self::section($this->plan([self::emergency([])]), 'tx9-emergency');

        self::assertLessThan(strpos($own, '@tx9-trunk-1,'), strpos($own, '@tx9-trunk-3,'));
        self::assertStringContainsString('@tx9-trunk-2,', $own);
    }

    public function testCallerIdForTheControlCentreAndNoSuppression(): void
    {
        $emergency = self::section($this->plan([self::emergency(['caller_id' => '+43123456'])]), 'tx9-emergency');

        self::assertStringContainsString(" same => n,Set(TX9_OUTBOUND_CID=+43123456)\n", $emergency);
        self::assertStringContainsString('Set(CALLERID(num)=${TX9_OUTBOUND_CID})', $emergency);
        self::assertStringContainsString(" same => n,Set(CALLERID(pres)=allowed)\n", $emergency);
        // Die eigene Rufnummer kommt vor dem Trunk-Standard (der nur greift, wenn keine gesetzt ist)
        self::assertLessThan(strpos($emergency, 'Dial('), strpos($emergency, 'TX9_OUTBOUND_CID=+43123456'));
    }

    public function testNotificationFileOnlyWithSpool(): void
    {
        $without = $this->plan([self::emergency(['id' => 7])]);
        self::assertStringNotContainsString('tx9-emergency-notify', $without);

        $plan = $this->plan([self::emergency(['id' => 7])], ['emergency_spool' => '/var/spool/tx9-mail']);
        self::assertStringContainsString(" same => n,Gosub(tx9-emergency-notify,s,1(7))\n", $plan);
        $notify = self::section($plan, 'tx9-emergency-notify');
        self::assertStringContainsString('System(echo "1|${EPOCH}|${FILTER(0-9,${ARG1})}|', $notify);
        self::assertStringContainsString('/var/spool/tx9-mail/emergency-${TX9_EUID}.call)', $notify);
        // Gemeldet wird vor dem Wählen, mit der Rufnummer der Nebenstelle
        $emergency = self::section($plan, 'tx9-emergency');
        self::assertLessThan(strpos($emergency, 'TX9_OUTBOUND_CID'), strpos($emergency, 'Gosub(tx9-emergency-notify'));

        // Unsicherer Pfad: keine Meldung statt Shell-Einschleusung
        $bad = $this->plan([self::emergency([])], ['emergency_spool' => '/tmp/x; rm -rf /']);
        self::assertStringNotContainsString('tx9-emergency-notify', $bad);
    }

    public function testNamesCannotInjectDialplanCode(): void
    {
        $emergency = self::section(
            $this->plan([self::emergency(['name' => 'Böse ${SHELL(id)}; [x]'])]),
            'tx9-emergency',
        );

        self::assertStringNotContainsString('${SHELL', $emergency);
        self::assertStringNotContainsString('[x]', $emergency);
    }

    public function testNotifierParsesOnlyWellFormedLines(): void
    {
        self::assertSame(
            ['time' => 1765141200, 'id' => 7, 'extension' => '201', 'caller' => '+43123', 'uniqueid' => '1765141200.42'],
            EmergencyNotifier::parse("1|1765141200|7|201|+43123|1765141200.42\n"),
        );
        self::assertSame('', EmergencyNotifier::parse('1|1765141200|0|||1.2')['extension'] ?? null);
        self::assertNull(EmergencyNotifier::parse('2|1765141200|7|201|+43123|1.2'));
        self::assertNull(EmergencyNotifier::parse('1|jetzt|7|201|+43123|1.2'));
        self::assertNull(EmergencyNotifier::parse(''));
    }

    public function testNumberFormat(): void
    {
        self::assertSame('1450', EmergencyNumbers::normalize(' 14 50 '));
        self::assertSame('116117', EmergencyNumbers::normalize('116117'));
        foreach (['0112', '1', '12a', '1234567890123456'] as $bad) {
            try {
                EmergencyNumbers::normalize($bad);
                self::fail("{$bad} wurde angenommen");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
