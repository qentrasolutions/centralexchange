<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Asterisk\ConfigValue;
use Cenx\Http\Request;
use Cenx\Telephony\Destination;
use InvalidArgumentException;

/**
 * Eingehende Regeln (F-TEL-03, F-ACD-03): Rufnummer des Anschlusses auf ein
 * Ziel, optional abhängig von einem Zeitplan mit eigenem Ziel außerhalb der Bürozeiten.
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
            'Jede Rufnummer des Anschlusses führt auf ein Ziel. Mit einem Zeitplan gehen Anrufe außerhalb der '
                . 'Bürozeiten an ein anderes Ziel. Unbekannte Nummern werden abgewiesen.',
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
            '/schedules' => t('Zeitpläne'),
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
        $schedules = ['' => t('– immer erreichbar –')];
        foreach ($this->pdo->query('SELECT id, name FROM schedules ORDER BY name')->fetchAll() as $s) {
            $schedules[(string) $s['id']] = (string) $s['name'];
        }
        $routing = t('Ziel');

        return [
            new Field('number', t('Rufnummer'), required: true, max: 32, placeholder: '+43 1 2345678'),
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
                'greeting_prompt_id',
                t('Begrüßung'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                section: $routing,
                hint: t('Wird abgespielt, bevor der Anruf zum Ziel geht.')
            ),
            new Field('destination', t('Ziel'), 'destination', section: $routing),
            new Field('schedule_id', t('Zeitplan'), 'select', options: $schedules, nullable: true, section: $routing),
            new Field(
                'closed_prompt_id',
                t('Ansage außerhalb der Bürozeiten'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                section: $routing,
                hint: t('Gilt auch im Nachtmodus (Tag/Nacht-Umschaltung).')
            ),
            new Field('closed', t('Ziel außerhalb der Bürozeiten'), 'destination', section: $routing),
        ];
    }

    public function columns(): array
    {
        return [
            'number' => t('Rufnummer'),
            'description' => t('Beschreibung'),
            'trunk' => t('Trunk'),
            'destination' => t('Ziel'),
            'schedule' => t('Zeitplan'),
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

    public function cell(string $column, array $row): string
    {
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
