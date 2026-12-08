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
 * Zeitpläne (F-ACD-03) mit manueller Tag/Nacht-Umschaltung im Webinterface
 * und per Kennziffer *28<Nummer> (F-ACD-04).
 */
final class SchedulesModule extends Module
{
    public const MODES = ['auto', 'day', 'night'];

    private ?string $dayNight = null;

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
        return t('Zeitplan');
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
            'Bürozeiten je Wochentag, österreichische Feiertage und eigene Sonderzeiten. Eingehende Regeln mit '
                . 'Zeitplan leiten außerhalb dieser Zeiten an ein anderes Ziel. Mit *28 und der Nummer des Zeitplans '
                . 'schaltet man am Telefon zwischen Automatik und Nachtbetrieb um.',
        );
    }

    public function tabs(): array
    {
        return InboundRulesModule::sectionTabs();
    }

    public function fields(): array
    {
        return [
            new Field('name', t('Name'), required: true, max: 64),
            new Field('hours', t('Bürozeiten'), 'custom', partial: 'hours'),
            new Field('austrian_holidays', t('Österreichische Feiertage sind geschlossen'), 'checkbox', default: '1'),
            new Field(
                'closed_dates',
                t('Sonderzeiten (geschlossen)'),
                'textarea',
                max: 4000,
                placeholder: "24.12.\n31.12.\n2026-12-28",
                hint: t('Ein Datum pro Zeile; ohne Jahr gilt es jedes Jahr.')
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'summary' => t('Bürozeiten'),
            'code' => t('Kennziffer'),
            'mode' => t('Betrieb'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        return match ($column) {
            'summary' => $this->summary($row),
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
        return ['auto' => t('nach Zeitplan'), 'day' => t('immer geöffnet'), 'night' => t('Nachtbetrieb')];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function summary(array $row): string
    {
        $labels = BusinessHours::dayLabels();
        $parts = [];
        foreach (BusinessHours::decode((string) $row['hours']) as $day => $ranges) {
            if ($ranges !== []) {
                $parts[] = mb_substr($labels[$day], 0, 2) . ' ' . BusinessHours::formatRanges($ranges);
            }
        }

        return $parts === [] ? t('immer geschlossen') : implode('; ', $parts);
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
        $hours = [];
        foreach (BusinessHours::decode((string) $row['hours']) as $day => $ranges) {
            $hours[$day] = BusinessHours::formatRanges($ranges);
        }

        return $hours;
    }

    public function formValues(?array $row): array
    {
        $values = parent::formValues($row);
        if ($row === null) {
            $values['hours'] = [
                1 => '08:00-17:00',
                2 => '08:00-17:00',
                3 => '08:00-17:00',
                4 => '08:00-17:00',
                5 => '08:00-14:00',
            ];
        }

        return $values;
    }

    protected function customInput(Field $field, Request $request): mixed
    {
        return $request->inputArray('hours');
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $input = $request->inputArray('hours');
        $hours = [];
        foreach (BusinessHours::DAYS as $day => $_) {
            $hours[(string) $day] = BusinessHours::parseRanges((string) ($input[(string) $day] ?? ''));
        }
        $values['hours'] = BusinessHours::encode($hours);
        BusinessHours::parseDates((string) $values['closed_dates']);

        return $values;
    }

    public function viewData(): array
    {
        return ['dayLabels' => BusinessHours::dayLabels()];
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
