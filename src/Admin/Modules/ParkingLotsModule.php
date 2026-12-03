<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Http\Request;
use Cenx\Telephony\Destination;
use Cenx\Telephony\FeatureCodes;
use Cenx\Telephony\InternalNumbers;
use InvalidArgumentException;

/**
 * Parkplätze für Anrufe: Gespräch an die Parknummer (oder den Funktionscode)
 * weiterverbinden, der Anrufer wartet mit Musik auf einer Parkposition, jemand
 * anderes holt ihn durch Wählen der Position ab. Die Positionen leuchten an
 * Besetztlampen (BLF) der Telefone und erscheinen im Webclient.
 */
final class ParkingLotsModule extends Module
{
    public function path(): string
    {
        return '/parking';
    }

    public function title(): string
    {
        return t('Parken');
    }

    public function singular(): string
    {
        return t('Parkplatz');
    }

    public function table(): string
    {
        return 'parking_lots';
    }

    public function auditType(): string
    {
        return 'parking_lot';
    }

    protected function orderBy(): string
    {
        return 'id';
    }

    public function description(): string
    {
        return t(
            'Gespräch an die Parknummer weiterverbinden (oder an {code} für den ersten Parkplatz): Der Anrufer '
                . 'wartet mit Musik auf der ersten freien Parkposition. Wer die Position wählt, übernimmt das '
                . 'Gespräch. Positionen als Funktionstaste am Telefon zeigen, ob dort jemand wartet.',
            ['code' => $this->featureCode(FeatureCodes::PARK)],
        );
    }

    public function fields(): array
    {
        $general = t('Allgemein');
        $timeout = t('Nicht abgeholt');

        return [
            new Field('name', t('Name'), required: true, max: 64, section: $general),
            new Field(
                'number',
                t('Parknummer'),
                required: true,
                max: 6,
                placeholder: '700',
                section: $general,
                hint: t('Hierhin weiterverbinden, um zu parken.')
            ),
            new Field(
                'slot_start',
                t('Erste Parkposition'),
                required: true,
                max: 6,
                placeholder: '701',
                section: $general
            ),
            new Field(
                'slot_count',
                t('Anzahl Parkpositionen'),
                'number',
                default: '10',
                min: 1,
                max: 100,
                section: $general
            ),
            new Field(
                'music_prompt_id',
                t('Wartemusik'),
                'select',
                options: PromptsModule::choices($this->pdo, 'moh', t('Standard')),
                nullable: true,
                section: $general
            ),
            new Field(
                'timeout_seconds',
                t('Parkdauer in Sekunden'),
                'number',
                default: '120',
                min: 10,
                max: 3600,
                section: $timeout,
                hint: t('Danach kommt der Anrufer zurück.')
            ),
            new Field(
                'return_to_parker',
                t('Zurück zu dem, der geparkt hat'),
                'checkbox',
                default: '1',
                section: $timeout
            ),
            new Field(
                'return_ring_seconds',
                t('Dort klingeln (Sekunden)'),
                'number',
                default: '30',
                min: 5,
                max: 120,
                section: $timeout
            ),
            new Field(
                'fallback',
                t('Danach an'),
                'destination',
                section: $timeout,
                hint: t('Wenn niemand abhebt oder „zurück“ aus ist.')
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Parknummer'),
            'slots' => t('Parkpositionen'),
            'timeout_seconds' => t('Parkdauer'),
            'fallback' => t('Danach'),
        ];
    }

    protected function decorate(array $row): array
    {
        $row['slots'] = self::slotRange($row);

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function slotRange(array $row): string
    {
        $start = (int) $row['slot_start'];

        return $start . '–' . ($start + max(1, (int) $row['slot_count']) - 1);
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $own = $existing === null ? null : (int) $existing['id'];
        $numbers = new InternalNumbers($this->pdo);
        $values['number'] = $numbers->assertFree((string) $values['number'], 'parking_lots', $own);
        $values['slot_start'] = $numbers->assertSlotsFree(
            (string) $values['slot_start'],
            (int) $values['slot_count'],
            (string) $values['number'],
            $own,
        );
        if ($values['music_prompt_id'] !== null) {
            $values['music_prompt_id'] = (int) $values['music_prompt_id'];
        }
        if ((int) $values['return_to_parker'] !== 1 && $values['fallback_type'] === Destination::HANGUP) {
            throw new InvalidArgumentException(t(
                'Ohne „Zurück zu dem, der geparkt hat“ braucht es ein Ziel, sonst würde der Anrufer aufgelegt.',
            ));
        }

        return $values;
    }
}
