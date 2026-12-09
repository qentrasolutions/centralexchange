<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Asterisk\ConfigGenerator;
use Tx9\Asterisk\PbxData;
use Tx9\Telephony\BusinessHours;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Geschäftszeiten wie bei 3CX: Pausen, eigene Feiertage mit Datum, Uhrzeit,
 * jährlicher Wiederholung und eigener Ansage.
 */
final class BusinessHoursTest extends TestCase
{
    private const SOUNDS = '/var/lib/tx9/sounds';

    public function testHolidayIsNormalized(): void
    {
        self::assertSame([
            'name' => 'Heiliger Abend',
            'date_from' => '2026-12-24',
            'date_to' => '2026-12-24',
            'time_from' => '12:00',
            'time_to' => null,
            'yearly' => 1,
            'prompt_id' => 7,
        ], BusinessHours::holiday([
            'name' => ' Heiliger Abend ', 'date_from' => '24.12.2026', 'date_to' => '', 'time_from' => '12.00',
            'time_to' => '', 'yearly' => '1', 'prompt_id' => '7',
        ]));
        // 00:00 und 24:00 bedeuten ganztägig
        $holiday = BusinessHours::holiday([
            'name' => 'Betriebsurlaub', 'date_from' => '2026-08-03', 'date_to' => '2026-08-14',
            'time_from' => '00:00', 'time_to' => '24:00',
        ]);
        self::assertNull($holiday['time_from']);
        self::assertNull($holiday['time_to']);
        self::assertSame(0, $holiday['yearly']);
        self::assertNull($holiday['prompt_id']);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidHolidays(): iterable
    {
        yield 'ohne Bezeichnung' => [['name' => '', 'date_from' => '2026-12-24']];
        yield 'ohne Datum' => [['name' => 'X', 'date_from' => '']];
        yield 'falsches Datum' => [['name' => 'X', 'date_from' => '31.02.2026']];
        yield 'Ende vor Beginn' => [['name' => 'X', 'date_from' => '2026-12-24', 'date_to' => '2026-12-23']];
        yield 'Uhrzeit verkehrt' => [['name' => 'X', 'date_from' => '2026-12-24', 'time_from' => '14:00',
            'time_to' => '12:00']];
        yield 'jährlich zu lang' => [['name' => 'X', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
            'yearly' => '1']];
        yield 'Uhrzeit ungültig' => [['name' => 'X', 'date_from' => '2026-12-24', 'time_from' => '25:00']];
    }

    /**
     * @param array<string, string> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidHolidays')]
    public function testInvalidHolidaysAreRejected(array $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        BusinessHours::holiday($input);
    }

    public function testWindows(): void
    {
        self::assertSame(
            [['2026-12-24 12:00', '2026-12-26 24:00']],
            BusinessHours::holidayWindows(
                ['date_from' => '2026-12-24', 'date_to' => '2026-12-26', 'time_from' => '12:00', 'yearly' => 0],
                2026,
            ),
        );
        // Jährlich über den Jahreswechsel: das Vorjahr reicht ins aktuelle Jahr
        self::assertSame([
            ['2025-12-31 00:00', '2026-01-01 24:00'],
            ['2026-12-31 00:00', '2027-01-01 24:00'],
            ['2027-12-31 00:00', '2028-01-01 24:00'],
            ['2028-12-31 00:00', '2029-01-01 24:00'],
        ], BusinessHours::holidayWindows(
            ['date_from' => '2024-12-31', 'date_to' => '2025-01-01', 'yearly' => 1],
            2026,
        ));
        // 29. Februar nur in Schaltjahren
        self::assertSame(
            [['2028-02-29 00:00', '2028-02-29 24:00']],
            BusinessHours::holidayWindows(['date_from' => '2024-02-29', 'date_to' => '2024-02-29', 'yearly' => 1], 2026),
        );
    }

    public function testDescription(): void
    {
        self::assertSame(['date' => '24.12.', 'time' => 'ab 12:00'], BusinessHours::describeHoliday([
            'date_from' => '2026-12-24', 'date_to' => '2026-12-24', 'time_from' => '12:00', 'yearly' => 1,
        ]));
        self::assertSame(['date' => '03.08.2026 – 14.08.2026', 'time' => 'ganztägig'], BusinessHours::describeHoliday([
            'date_from' => '2026-08-03', 'date_to' => '2026-08-14', 'yearly' => 0,
        ]));
    }

    public function testDialplanWithBreaksAndHolidays(): void
    {
        $data = new PbxData(
            schedules: [[
                'id' => 2, 'name' => 'Büro', 'hours' => '{"1":[["08:00","17:00"]]}',
                'breaks' => '{"1":[["12:00","13:00"]]}', 'austrian_holidays' => 0, 'closed_dates' => '',
                'holidays' => [
                    ['id' => 5, 'name' => 'Heiliger Abend', 'date_from' => '2026-12-24', 'date_to' => '2026-12-24',
                        'time_from' => '12:00', 'time_to' => null, 'yearly' => 0, 'prompt_id' => 9],
                    ['id' => 6, 'name' => 'Betriebsurlaub', 'date_from' => '2026-08-03', 'date_to' => '2026-08-14',
                        'time_from' => null, 'time_to' => null, 'yearly' => 0, 'prompt_id' => null],
                ],
            ]],
            prompts: [9 => ['kind' => 'prompt', 'rate' => 8000]],
        );
        $plan = (new ConfigGenerator())->generate(
            [[
                'id' => 1, 'number' => '8000', 'display_name' => 'Office', 'sip_username' => 'ext8000',
                'sip_secret' => 'GeheimGeheimGeheim1234', 'max_contacts' => 3, 'outbound_permission' => 'mobile',
                'voicemail_enabled' => 0, 'ring_timeout_seconds' => 20,
            ]],
            [],
            [[
                'number' => '+43720343333', 'description' => 'Zentrale', 'trunk_id' => null,
                'destination_type' => 'extension', 'destination_id' => 1, 'schedule_id' => 2,
                'closed_type' => 'hangup',
            ]],
            ['outbound_prefix' => '0', 'sounds_dir' => self::SOUNDS],
            $data,
        )['extensions.conf'];

        self::assertStringContainsString(
            "[tx9-sched-2] ; Büro\n"
                . "exten => s,1,Set(TX9_MODE=)\n"
                . " same => n,Set(TX9_HOLIDAY=0)\n"
                . " same => n,Set(TX9_HOLIDAY_PROMPT=)\n"
                . " same => n,ExecIf(\$[\${DB_EXISTS(tx9/sched2)}]?Set(TX9_MODE=\${DB_RESULT}))\n"
                . " same => n,GotoIf(\$[\"\${TX9_MODE}\" = \"day\"]?open)\n"
                . " same => n,GotoIf(\$[\"\${TX9_MODE}\" = \"night\"]?closed)\n"
                . " same => n,Set(TX9_NOW=\${STRFTIME(\${EPOCH},,%Y-%m-%d %H:%M)})\n"
                . " ; Heiliger Abend\n"
                . " same => n,GotoIf(\$[\$[\"\${TX9_NOW}\" >= \"2026-12-24 12:00\"] & \$[\"\${TX9_NOW}\" < \"2026-12-24 24:00\"]]?hol5)\n"
                . " ; Betriebsurlaub\n"
                . " same => n,GotoIf(\$[\$[\"\${TX9_NOW}\" >= \"2026-08-03 00:00\"] & \$[\"\${TX9_NOW}\" < \"2026-08-14 24:00\"]]?holiday)\n"
                . " same => n,GotoIfTime(12:00-13:00,mon,*,*?closed)\n"
                . " same => n,GotoIfTime(08:00-17:00,mon,*,*?open)\n"
                . " same => n,Goto(closed)\n"
                . " same => n(hol5),Set(TX9_HOLIDAY_PROMPT=" . self::SOUNDS . "/prompt-9)\n"
                . " same => n,Goto(holiday)\n"
                . " same => n(holiday),Set(TX9_HOLIDAY=1)\n"
                . " same => n(closed),Set(TX9_OPEN=0)\n same => n,Return()\n"
                . " same => n(open),Set(TX9_OPEN=1)\n same => n,Return()\n",
            $plan,
        );
        // Eigene Feiertagsansage, sonst wie außerhalb der Geschäftszeiten
        self::assertStringContainsString(
            " same => n,Gosub(tx9-sched-2,s,1)\n"
                . " same => n,GotoIf(\$[\"\${TX9_HOLIDAY}\" = \"1\"]?holiday)\n"
                . " same => n,GotoIf(\$[\"\${TX9_OPEN}\" = \"0\"]?closed)\n",
            $plan,
        );
        self::assertStringContainsString(
            " same => n(holiday),GotoIf(\$[\"\${TX9_HOLIDAY_PROMPT}\" = \"\"]?closed)\n"
                . " same => n,Answer()\n same => n,Playback(\${TX9_HOLIDAY_PROMPT})\n same => n,Hangup(",
            $plan,
        );
    }
}
