<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Http\Request;
use InvalidArgumentException;

/**
 * Ausgehende Regeln (F-TEL-08): welche Nummern über welche Trunks gewählt
 * werden, mit Umschreibung und eigener Anrufer-ID. Die Berechtigung der
 * Nebenstelle (Inland, Mobil, Ausland, Mehrwert) wird vorher geprüft.
 */
final class OutboundRulesModule extends Module
{
    public function path(): string
    {
        return '/outbound-rules';
    }

    public function title(): string
    {
        return t('Ausgehende Regeln');
    }

    public function singular(): string
    {
        return t('Ausgehende Regel');
    }

    public function table(): string
    {
        return 'outbound_rules';
    }

    public function auditType(): string
    {
        return 'outbound_rule';
    }

    public function description(): string
    {
        return t(
            'Regeln werden von oben nach unten geprüft; die erste passende entscheidet. Gewählt wird ohne Amtsholung, '
                . 'also z. B. 0664… oder 0049…. Ohne Regel gehen alle Gespräche über alle aktiven Trunks nach '
                . 'Priorität. Notrufe sind davon nicht betroffen.',
        );
    }

    protected function orderBy(): string
    {
        return 'position, id';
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
            '/outbound-rules' => t('Wegewahl'),
            '/call-restrictions' => t('Beschränkungen'),
            '/emergency-numbers' => t('Notrufnummern'),
        ];
    }

    public function fields(): array
    {
        $trunks = ['' => t('– keiner –')];
        foreach ($this->pdo->query('SELECT id, name FROM trunks ORDER BY priority, name')->fetchAll() as $t) {
            $trunks[(string) $t['id']] = (string) $t['name'];
        }
        $match = t('Welche Nummern');
        $route = t('Wie wählen');

        return [
            new Field('name', t('Name'), required: true, max: 64, section: $match),
            new Field('position', t('Reihenfolge'), 'number', default: '10', min: 1, max: 999, section: $match),
            new Field(
                'prefixes',
                t('Beginnt mit'),
                max: 255,
                section: $match,
                placeholder: '06, 0043 6',
                hint: t('Mehrere durch Komma getrennt; leer = alle Nummern')
            ),
            new Field(
                'min_length',
                t('Mindestlänge'),
                'number',
                default: '0',
                min: 0,
                max: 32,
                section: $match,
                hint: t('0 = beliebig')
            ),
            new Field('max_length', t('Höchstlänge'), 'number', default: '0', min: 0, max: 32, section: $match),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1', section: $match),
            new Field(
                'strip_digits',
                t('Ziffern vorne entfernen'),
                'number',
                default: '0',
                min: 0,
                max: 10,
                section: $route,
            ),
            new Field('prepend', t('Vorne anfügen'), max: 16, section: $route, placeholder: '+43'),
            new Field(
                'caller_id',
                t('Anrufer-ID'),
                max: 32,
                section: $route,
                hint: t('Leer = Anrufer-ID der Nebenstelle bzw. des Trunks')
            ),
            new Field(
                'trunk1_id',
                t('Trunk'),
                'select',
                required: true,
                options: $trunks,
                nullable: true,
                section: $route,
            ),
            new Field('trunk2_id', t('Ausweich-Trunk 1'), 'select', options: $trunks, nullable: true, section: $route),
            new Field('trunk3_id', t('Ausweich-Trunk 2'), 'select', options: $trunks, nullable: true, section: $route),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'position' => t('Reihenfolge'),
            'prefixes' => t('Beginnt mit'),
            'trunks' => t('Trunks'),
            'enabled' => t('Aktiv'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'prefixes') {
            return $row['prefixes'] === '' ? t('alle Nummern') : (string) $row['prefixes'];
        }
        if ($column === 'trunks') {
            $names = [];
            foreach (['trunk1_id', 'trunk2_id', 'trunk3_id'] as $key) {
                if ($row[$key] !== null) {
                    $stmt = $this->pdo->prepare('SELECT name FROM trunks WHERE id = ?');
                    $stmt->execute([(int) $row[$key]]);
                    $names[] = (string) $stmt->fetchColumn();
                }
            }

            return implode(' → ', $names);
        }

        return parent::cell($column, $row);
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $prefixes = [];
        foreach (explode(',', (string) $values['prefixes']) as $prefix) {
            $prefix = (string) preg_replace('/[\s\/()-]/', '', $prefix);
            if ($prefix === '') {
                continue;
            }
            if (!preg_match('/^\+?[0-9]{1,15}$/', $prefix)) {
                throw new InvalidArgumentException(t('Ungültiger Präfix: {prefix}', ['prefix' => $prefix]));
            }
            $prefixes[] = str_starts_with($prefix, '+') ? '00' . substr($prefix, 1) : $prefix;
        }
        $values['prefixes'] = implode(',', array_unique($prefixes));
        if ($values['max_length'] > 0 && $values['max_length'] < $values['min_length']) {
            throw new InvalidArgumentException(t('Die Höchstlänge ist kleiner als die Mindestlänge.'));
        }
        if ($values['prepend'] !== '' && !preg_match('/^\+?[0-9]{1,15}$/', (string) $values['prepend'])) {
            throw new InvalidArgumentException(t('„Vorne anfügen“ darf nur Ziffern und ein führendes + enthalten.'));
        }
        if ($values['caller_id'] !== '') {
            $values['caller_id'] = (string) preg_replace('/[\s\/()-]/', '', (string) $values['caller_id']);
            if (!preg_match('/^\+?[0-9]{2,32}$/', $values['caller_id'])) {
                throw new InvalidArgumentException(
                    t('Ungültige Rufnummer: {number}', ['number' => $values['caller_id']]),
                );
            }
        }
        foreach (['trunk1_id', 'trunk2_id', 'trunk3_id'] as $key) {
            $values[$key] = $values[$key] === null ? null : (int) $values[$key];
        }

        return $values;
    }
}
