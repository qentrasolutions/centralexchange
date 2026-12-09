<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Pbx\PbxEngine;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\BusinessHours;
use Tx9\Telephony\FeatureCodes;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Geschäftszeiten (F-ACD-03), aufgebaut wie bei 3CX: je Wochentag
 * Öffnungszeiten und Pausen, darunter Feiertage und Schließtage mit
 * Bezeichnung, Datum, Uhrzeit, jährlicher Wiederholung und eigener Ansage.
 * Dazu die manuelle Tag/Nacht-Umschaltung im Webinterface und per Kennziffer
 * *28<Nummer> (F-ACD-04). Intern heißen sie weiter „schedules“.
 */
final class SchedulesModule extends Module
{
    public const MODES = ['auto', 'day', 'night'];

    /** Höchstzahl eigener Feiertage je Geschäftszeiten */
    public const MAX_HOLIDAYS = 100;

    private ?string $dayNight = null;

    /** @var list<array<string, mixed>>|null geprüfte Feiertage aus dem Formular */
    private ?array $holidayInput = null;

    public function __construct(PDO $pdo, private readonly ?PbxEngine $engine = null)
    {
        parent::__construct($pdo);
    }

    public function path(): string
    {
        return '/schedules';
    }

    public function title(): string
    {
        return t('Eingehende Regeln');
    }

    public function singular(): string
    {
        return t('Geschäftszeiten');
    }

    public function table(): string
    {
        return 'schedules';
    }

    public function auditType(): string
    {
        return 'schedule';
    }

    public function description(): string
    {
        return t(
            'Öffnungszeiten und Pausen je Wochentag, gesetzliche Feiertage und eigene Feiertage oder Schließtage. '
                . 'Eingehende Regeln und SIP-Trunks mit Geschäftszeiten leiten außerhalb dieser Zeiten an ein anderes '
                . 'Ziel. Mit *28 und der Nummer der Geschäftszeiten schaltet man am Telefon zwischen Automatik und '
                . 'Nachtbetrieb um.',
        );
    }

    public function tabs(): array
    {
        return InboundRulesModule::sectionTabs();
    }

    public function fields(): array
    {
        $times = t('Geschäftszeiten festlegen');
        $holidays = t('Feiertage und Schließtage');

        return [
            new Field('name', t('Name'), required: true, max: 64, placeholder: t('z. B. Büro Wien')),
            new Field('hours', t('Öffnungszeiten und Pausen'), 'custom', partial: 'business-hours', section: $times),
            new Field(
                'austrian_holidays',
                t('Gesetzliche Feiertage in Österreich automatisch geschlossen'),
                'checkbox',
                default: '1',
                section: $holidays,
                hint: t('Neujahr, Heilige Drei Könige, Ostermontag, Staatsfeiertag, Christi Himmelfahrt, '
                    . 'Pfingstmontag, Fronleichnam, Mariä Himmelfahrt, Nationalfeiertag, Allerheiligen, '
                    . 'Mariä Empfängnis, Christtag, Stefanitag.'),
            ),
            new Field(
                'holidays',
                t('Eigene Feiertage und Schließtage'),
                'custom',
                partial: 'holidays',
                section: $holidays,
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'summary' => t('Öffnungszeiten'),
            'breaks' => t('Pausen'),
            'holiday_count' => t('Feiertage'),
            'code' => t('Kennziffer'),
            'mode' => t('Betrieb'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        return match ($column) {
            'summary' => self::summary((string) $row['hours'], t('immer geschlossen')),
            'breaks' => self::summary((string) ($row['breaks'] ?? ''), t('keine')),
            'holiday_count' => $this->holidayCount($row),
            'code' => $this->dayNightCode() . (int) $row['id'],
            'mode' => self::modeLabels()[$this->mode((int) $row['id']) ?? ''] ?? '–',
            default => parent::cell($column, $row),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function modeLabels(): array
    {
        return ['auto' => t('nach Geschäftszeiten'), 'day' => t('immer geöffnet'), 'night' => t('Nachtbetrieb')];
    }

    /**
     * Kurzfassung je Wochentag, z. B. "Mo 08:00-12:00, 13:00-17:00; Fr 08:00-14:00".
     */
    public static function summary(string $json, string $empty): string
    {
        $labels = BusinessHours::dayLabels();
        $parts = [];
        foreach (BusinessHours::decode($json) as $day => $ranges) {
            if ($ranges !== []) {
                $parts[] = mb_substr($labels[$day], 0, 2) . ' ' . BusinessHours::formatRanges($ranges);
            }
        }

        return $parts === [] ? $empty : implode('; ', $parts);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function holidayCount(array $row): string
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM schedule_holidays WHERE schedule_id = ?');
        $stmt->execute([(int) $row['id']]);
        $count = (int) $stmt->fetchColumn();
        $parts = [];
        if ((int) $row['austrian_holidays'] === 1) {
            $parts[] = t('gesetzliche');
        }
        if ($count > 0) {
            $parts[] = t('{count} eigene', ['count' => $count]);
        }

        return $parts === [] ? '–' : implode(' + ', $parts);
    }

    /** Aktuelle Umschaltung aus Asterisk, null = unbekannt. */
    public function mode(int $id): ?string
    {
        if ($this->engine === null) {
            return null;
        }
        try {
            $value = $this->engine->databaseGet('tx9', 'sched' . $id);
        } catch (RuntimeException) {
            return null;
        }

        return in_array($value, ['day', 'night'], true) ? $value : 'auto';
    }

    public function setMode(int $id, string $mode): void
    {
        if ($this->engine === null) {
            throw new RuntimeException(t('Asterisk ist nicht verbunden.'));
        }
        if ($mode === 'auto') {
            $this->engine->databaseDelete('tx9', 'sched' . $id);
        } else {
            $this->engine->databasePut('tx9', 'sched' . $id, $mode);
        }
    }

    public function rowLinks(array $row, User $user): array
    {
        return [];
    }

    private function dayNightCode(): string
    {
        return $this->dayNight ??= FeatureCodes::fromSettings((new SettingsRepository($this->pdo))->all())
            ->get(FeatureCodes::DAY_NIGHT);
    }

    public function indexExtra(User $user): ?array
    {
        $rows = $this->rows();

        return $rows === [] ? null : ['schedules/modes', [
            'schedules' => array_map(fn (array $r): array => [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'mode' => $this->mode((int) $r['id']),
            ], $rows),
            'modeLabels' => self::modeLabels(),
            'code' => $this->dayNightCode(),
        ]];
    }

    protected function loadCustom(Field $field, array $row): mixed
    {
        if ($field->name === 'holidays') {
            $stmt = $this->pdo->prepare('SELECT * FROM schedule_holidays WHERE schedule_id = ? ORDER BY date_from, id');
            $stmt->execute([(int) $row['id']]);

            return array_map(static fn (array $h): array => [
                'name' => (string) $h['name'],
                'date_from' => (string) $h['date_from'],
                'date_to' => (string) $h['date_to'] === (string) $h['date_from'] ? '' : (string) $h['date_to'],
                'time_from' => (string) ($h['time_from'] ?? ''),
                'time_to' => (string) ($h['time_to'] ?? ''),
                'yearly' => (string) $h['yearly'],
                'prompt_id' => (string) ($h['prompt_id'] ?? ''),
            ], $stmt->fetchAll());
        }
        $value = ['hours' => [], 'breaks' => []];
        foreach (['hours', 'breaks'] as $key) {
            foreach (BusinessHours::decode((string) ($row[$key] ?? '')) as $day => $ranges) {
                $value[$key][$day] = BusinessHours::formatRanges($ranges);
            }
        }

        return $value;
    }

    public function formValues(?array $row): array
    {
        $values = parent::formValues($row);
        if ($row === null) {
            $values['hours'] = [
                'hours' => [
                    1 => '08:00-17:00',
                    2 => '08:00-17:00',
                    3 => '08:00-17:00',
                    4 => '08:00-17:00',
                    5 => '08:00-14:00',
                ],
                'breaks' => [1 => '12:00-13:00', 2 => '12:00-13:00', 3 => '12:00-13:00', 4 => '12:00-13:00'],
            ];
            $values['holidays'] = [];
        }

        return $values;
    }

    protected function customInput(Field $field, Request $request): mixed
    {
        if ($field->name === 'holidays') {
            return $request->inputRows('holidays');
        }

        return ['hours' => $request->inputArray('hours'), 'breaks' => $request->inputArray('breaks')];
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $labels = BusinessHours::dayLabels();
        foreach (['hours' => t('Öffnungszeiten'), 'breaks' => t('Pausen')] as $key => $what) {
            $input = $request->inputArray($key);
            $ranges = [];
            foreach (BusinessHours::DAYS as $day => $_) {
                try {
                    $ranges[(string) $day] = BusinessHours::parseRanges((string) ($input[(string) $day] ?? ''));
                } catch (InvalidArgumentException $e) {
                    throw new InvalidArgumentException($what . ' ' . $labels[$day] . ': ' . $e->getMessage());
                }
            }
            $values[$key] = BusinessHours::encode($ranges);
        }
        if ($existing === null) {
            $values['closed_dates'] = '';
        }
        $this->holidayInput = $this->holidays($request);

        return $values;
    }

    /**
     * Feiertage aus dem Formular, geprüft.
     *
     * @return list<array<string, mixed>>
     */
    private function holidays(Request $request): array
    {
        $prompts = PromptsModule::choices($this->pdo, 'prompt', '');
        $holidays = [];
        foreach ($request->inputRows('holidays') as $input) {
            $holiday = BusinessHours::holiday($input);
            if ($holiday['prompt_id'] !== null && !isset($prompts[(string) $holiday['prompt_id']])) {
                throw new InvalidArgumentException(
                    t('{name}: Die gewählte Ansage gibt es nicht mehr.', ['name' => $holiday['name']]),
                );
            }
            $holidays[] = $holiday;
        }
        if (count($holidays) > self::MAX_HOLIDAYS) {
            throw new InvalidArgumentException(
                t('Höchstens {max} eigene Feiertage und Schließtage.', ['max' => self::MAX_HOLIDAYS]),
            );
        }

        return $holidays;
    }

    protected function saveCustom(Field $field, int $id, Request $request): void
    {
        if ($field->name !== 'holidays') {
            return;
        }
        $this->pdo->prepare('DELETE FROM schedule_holidays WHERE schedule_id = ?')->execute([$id]);
        $insert = $this->pdo->prepare(
            'INSERT INTO schedule_holidays (schedule_id, name, date_from, date_to, time_from, time_to, yearly,'
                . ' prompt_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        );
        foreach ($this->holidayInput ?? $this->holidays($request) as $h) {
            $insert->execute([
                $id,
                $h['name'],
                $h['date_from'],
                $h['date_to'],
                $h['time_from'],
                $h['time_to'],
                $h['yearly'],
                $h['prompt_id'],
            ]);
        }
    }

    public function viewData(): array
    {
        return [
            'dayLabels' => BusinessHours::dayLabels(),
            'promptChoices' => PromptsModule::choices($this->pdo, 'prompt', t('– Standardansage –')),
        ];
    }

    public function auditValues(array $row): array
    {
        $row = parent::auditValues($row);
        unset($row['closed_dates']);

        return $row;
    }

    protected function assertDeletable(int $id): void
    {
        $stmt = $this->pdo->prepare('SELECT number FROM dids WHERE schedule_id = ?');
        $stmt->execute([$id]);
        $used = array_map(
            static fn (string $n): string => t('Eingehende Regel') . ' ' . $n,
            $stmt->fetchAll(PDO::FETCH_COLUMN),
        );
        $stmt = $this->pdo->prepare('SELECT name FROM trunks WHERE inbound_schedule_id = ?');
        $stmt->execute([$id]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $used[] = t('SIP-Trunk') . ' ' . $name;
        }
        self::failIfUsed($used);
    }
}
