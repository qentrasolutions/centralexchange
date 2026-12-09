<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Asterisk\ConfigValue;
use Tx9\Http\Request;
use Tx9\Telephony\Destination;
use InvalidArgumentException;

/**
 * Eingehende Regeln (F-TEL-03, F-ACD-03): Rufnummer des Anschlusses auf ein
 * Ziel, optional abhängig von Geschäftszeiten mit eigenem Ziel außerhalb der Geschäftszeiten.
 */
final class InboundRulesModule extends Module
{
    public function path(): string
    {
        return '/inbound-rules';
    }

    public function title(): string
    {
        return t('Eingehende Regeln');
    }

    public function singular(): string
    {
        return t('Eingehende Regel');
    }

    public function table(): string
    {
        return 'dids';
    }

    public function auditType(): string
    {
        return 'did';
    }

    public function description(): string
    {
        return t(
            'Jede Rufnummer des Anschlusses führt auf ein Ziel. Ein Durchwahlblock deckt alle Nummern einer '
                . 'Stammnummer ab: die Durchwahl wählt die Nebenstelle mit derselben Nummer. Mit Geschäftszeiten gehen '
                . 'Anrufe außerhalb der Geschäftszeiten an ein anderes Ziel. Unbekannte Nummern werden abgewiesen.',
        );
    }

    public function tabs(): array
    {
        return self::sectionTabs();
    }

    /**
     * @return array<string, string>
     */
    public static function sectionTabs(): array
    {
        return [
            '/inbound-rules' => t('Rufnummern'),
            '/schedules' => t('Geschäftszeiten'),
            '/blocked-numbers' => t('Sperrliste'),
        ];
    }

    protected function searchColumns(): array
    {
        return ['number', 'description'];
    }

    protected function orderBy(): string
    {
        return 'number';
    }

    public function fields(): array
    {
        $trunks = [];
        foreach ($this->pdo->query('SELECT id, name FROM trunks ORDER BY priority, name')->fetchAll() as $t) {
            $trunks[(string) $t['id']] = (string) $t['name'];
        }
        $schedules = ['' => t('– immer geöffnet –')];
        foreach ($this->pdo->query('SELECT id, name FROM schedules ORDER BY name')->fetchAll() as $s) {
            $schedules[(string) $s['id']] = (string) $s['name'];
        }
        $routing = t('Ziel');
        $block = t('Durchwahlen im Block');

        return [
            new Field(
                'number',
                t('Rufnummer'),
                required: true,
                max: 32,
                placeholder: '+43 1 2345678',
                hint: t('Bei einem Durchwahlblock die Stammnummer ohne Durchwahl.'),
            ),
            new Field('block_digits', t('Durchwahlblock'), 'select', options: self::blockOptions(), default: '0'),
            new Field('description', t('Beschreibung'), max: 128, placeholder: t('z. B. Zentrale')),
            new Field('trunk_id', t('Trunk'), 'select', required: true, options: $trunks),
            new Field(
                'cid_name_prefix',
                t('Namenszusatz für Anrufer'),
                max: 32,
                hint: t('Wird dem Anrufernamen vorangestellt, z. B. „Support: “')
            ),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1'),
            new Field(
                'block_prefix',
                t('Präfix für Nebenstellen'),
                max: 8,
                section: $block,
                placeholder: t('z. B. 1'),
                hint: t('Nur für Blöcke: wird der Durchwahl vorangestellt, z. B. Durchwahl 20 → Nebenstelle 120.'),
            ),
            new Field('block_unknown', t('Durchwahl ohne Nebenstelle'), 'select', options: [
                'destination' => t('an das Ziel der Regel (z. B. Zentrale)'),
                'reject' => t('abweisen'),
            ], default: 'destination', section: $block),
            new Field(
                'block_caller_id',
                t('Durchwahl als Anrufer-ID nach außen'),
                'checkbox',
                default: '1',
                section: $block,
                hint: t('Nebenstellen ohne eigene Anrufer-ID rufen mit Stammnummer und Durchwahl hinaus. '
                    . 'Manche Anbieter erlauben das nur mit „CLIP no screening“.'),
            ),
            new Field(
                'greeting_prompt_id',
                t('Begrüßung'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                section: $routing,
                hint: t('Wird abgespielt, bevor der Anruf zum Ziel geht.')
            ),
            new Field('destination', t('Ziel'), 'destination', section: $routing),
            new Field(
                'schedule_id',
                t('Geschäftszeiten'),
                'select',
                options: $schedules,
                nullable: true,
                section: $routing,
            ),
            new Field(
                'closed_prompt_id',
                t('Ansage außerhalb der Geschäftszeiten'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                section: $routing,
                hint: t('Gilt auch im Nachtmodus (Tag/Nacht-Umschaltung).')
            ),
            new Field('closed', t('Ziel außerhalb der Geschäftszeiten'), 'destination', section: $routing),
        ];
    }

    public function columns(): array
    {
        return [
            'number' => t('Rufnummer'),
            'description' => t('Beschreibung'),
            'trunk' => t('Trunk'),
            'destination' => t('Ziel'),
            'schedule' => t('Geschäftszeiten'),
            'enabled' => t('Aktiv'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT name FROM trunks WHERE id = ?');
        $stmt->execute([(int) $row['trunk_id']]);
        $row['trunk'] = (string) $stmt->fetchColumn();
        $row['schedule'] = '';
        if ($row['schedule_id'] !== null) {
            $stmt = $this->pdo->prepare('SELECT name FROM schedules WHERE id = ?');
            $stmt->execute([(int) $row['schedule_id']]);
            $row['schedule'] = (string) $stmt->fetchColumn();
        }

        return $row;
    }

    /**
     * @return array<string, string>
     */
    public static function blockOptions(): array
    {
        $options = ['0' => t('Nein, einzelne Rufnummer')];
        for ($digits = 1; $digits <= 7; $digits++) {
            $options[(string) $digits] = t('Ja, {n}-stellige Durchwahl', ['n' => $digits]);
        }
        $options['99'] = t('Ja, Durchwahl beliebig lang');

        return $options;
    }

    /**
     * Anzeige wie im Telefonbuch: +4312345678-XX für einen Block.
     *
     * @param array<string, mixed> $row
     */
    public static function displayNumber(array $row): string
    {
        $digits = (int) ($row['block_digits'] ?? 0);
        if ($digits <= 0) {
            return (string) $row['number'];
        }

        return $row['number'] . '-' . ($digits <= 7 ? str_repeat('X', $digits) : '…');
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'number') {
            return self::displayNumber($row);
        }
        if ($column === 'schedule' && $row['schedule'] !== '') {
            return $row['schedule'] . ' · ' . t('sonst') . ' '
                . Destination::describe(Destination::fromRow($row, 'closed'), $this->pdo);
        }

        return parent::cell($column, $row);
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['number'] = self::normalize((string) $values['number']);
        $values['trunk_id'] = (int) $values['trunk_id'];
        if ($values['schedule_id'] !== null) {
            $values['schedule_id'] = (int) $values['schedule_id'];
        }
        $values['block_digits'] = (int) $values['block_digits'];
        if (!array_key_exists((string) $values['block_digits'], self::blockOptions())) {
            $values['block_digits'] = 0;
        }
        $values['block_prefix'] = trim((string) $values['block_prefix']);
        if ($values['block_digits'] === 0) {
            $values['block_prefix'] = '';
            $values['block_unknown'] = 'destination';
            $values['block_caller_id'] = 0;
        } elseif (!preg_match('/^[0-9]{0,8}$/', $values['block_prefix'])) {
            throw new InvalidArgumentException(t('Das Präfix für Nebenstellen darf nur Ziffern enthalten.'));
        }
        if ($values['block_unknown'] !== 'reject') {
            $values['block_unknown'] = 'destination';
        }
        $length = strlen(ltrim((string) $values['number'], '+'));
        if ($values['block_digits'] > 0 && $values['block_digits'] <= 7 && $length + $values['block_digits'] > 16) {
            throw new InvalidArgumentException(
                t('Stammnummer und Durchwahl sind zusammen länger als 16 Ziffern.'),
            );
        }
        if (preg_match('/[;\[\]]/', (string) $values['cid_name_prefix'])) {
            throw new InvalidArgumentException(t('Der Namenszusatz enthält unzulässige Zeichen.'));
        }

        return $values;
    }

    /**
     * Rufnummer in E.164: 01 2345678 → +4312345678, 0043… → +43…
     */
    public static function normalize(string $number): string
    {
        $number = (string) preg_replace('/[\s\/()-]/', '', $number);
        if (str_starts_with($number, '00')) {
            $number = '+' . substr($number, 2);
        } elseif (str_starts_with($number, '0')) {
            $number = '+43' . substr($number, 1);
        }
        try {
            return ConfigValue::number($number);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $number]));
        }
    }
}
