<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Asterisk\CallRestrictions;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Telephony\CountryCodes;
use Cenx\Telephony\RestrictionPresets;
use InvalidArgumentException;
use PDO;

/**
 * Zentrale Anrufbeschränkungen (NF-SEC-05): Länder, Mehrwertnummern,
 * Satellitennetze und eigene Präfixe für alle Nebenstellen sperren, mit
 * Ausnahmen für einzelne Nebenstellen oder Gruppen. Gilt zusätzlich zur
 * Berechtigungsstufe der Nebenstelle; Notrufe sind nie betroffen.
 */
final class CallRestrictionsModule extends Module
{
    private const MAX_PREFIXES = 300;

    public function path(): string
    {
        return '/call-restrictions';
    }

    public function title(): string
    {
        return t('Ausgehende Regeln');
    }

    public function singular(): string
    {
        return t('Anrufbeschränkung');
    }

    public function table(): string
    {
        return 'call_restrictions';
    }

    public function auditType(): string
    {
        return 'call_restriction';
    }

    public function description(): string
    {
        return t(
            'Gesperrte Nummernbereiche gelten für alle Nebenstellen, auch wenn deren Berechtigung mehr erlaubt, '
                . 'und für Weiterleitungen nach außen. Ausnahmen lassen sich je Nebenstelle oder Gruppe festlegen. '
                . 'Präfixe ohne Amtsholung, international mit 00 (z. B. 0900 oder 0053). Notrufe sind nie betroffen.',
        );
    }

    public function tabs(): array
    {
        return OutboundRulesModule::sectionTabs();
    }

    protected function searchColumns(): array
    {
        return ['name', 'prefixes'];
    }

    public function headerLinks(User $user): array
    {
        $links = [t('Einzelne Nummern sperren') => '/blocked-numbers'];
        if ($this->canEdit($user)) {
            $links = [t('Vorlagen und Länder') => '/call-restrictions/presets'] + $links;
        }

        return $links;
    }

    /**
     * @return array<string, string>
     */
    public static function directionLabels(): array
    {
        return [
            'outbound' => t('ausgehend'),
            'inbound' => t('eingehend'),
            'both' => t('ein- und ausgehend'),
        ];
    }

    public function fields(): array
    {
        return [
            new Field('name', t('Name'), required: true, max: 64, placeholder: t('z. B. Mehrwertnummern')),
            new Field(
                'direction',
                t('Richtung'),
                'select',
                options: self::directionLabels(),
                default: 'outbound',
                hint: t('Eingehend: Anrufer mit diesen Vorwahlen werden abgewiesen.'),
            ),
            new Field(
                'prefixes',
                t('Gesperrte Präfixe'),
                'textarea',
                required: true,
                max: 2048,
                placeholder: "0900, 0930\n0053\n+882",
                hint: t('Durch Komma oder Zeilenumbruch getrennt. +49 wird als 0049 gespeichert.'),
            ),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1'),
            new Field(
                'exempt_extensions',
                t('Ausnahmen: Nebenstellen'),
                'members',
                options: ['table' => 'call_restriction_extensions', 'key' => 'restriction_id'],
                hint: t(
                    'Diese Nebenstellen dürfen trotzdem wählen (nur ausgehend; die Berechtigung der Nebenstelle '
                        . 'gilt weiter).',
                ),
            ),
            new Field('exempt_groups', t('Ausnahmen: Gruppen'), 'custom', partial: 'group-checklist'),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'prefixes' => t('Gesperrte Präfixe'),
            'direction' => t('Richtung'),
            'exemptions' => t('Ausnahmen'),
            'enabled' => t('Aktiv'),
        ];
    }

    protected function decorate(array $row): array
    {
        $id = (int) $row['id'];
        $count = function (string $table) use ($id): int {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE restriction_id = ?");
            $stmt->execute([$id]);

            return (int) $stmt->fetchColumn();
        };
        $row['exempt_extension_count'] = $count('call_restriction_extensions');
        $row['exempt_group_count'] = $count('call_restriction_groups');

        return $row;
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'prefixes') {
            $prefixes = CallRestrictions::parsePrefixes((string) $row['prefixes']);
            $shown = implode(', ', array_slice($prefixes, 0, 6));

            return count($prefixes) > 6
                ? t('{list} und {count} weitere', ['list' => $shown, 'count' => count($prefixes) - 6])
                : $shown;
        }
        if ($column === 'exemptions') {
            $parts = [];
            if ((int) $row['exempt_extension_count'] > 0) {
                $parts[] = t('{count} Nebenstellen', ['count' => $row['exempt_extension_count']]);
            }
            if ((int) $row['exempt_group_count'] > 0) {
                $parts[] = t('{count} Gruppen', ['count' => $row['exempt_group_count']]);
            }

            return $parts === [] ? t('keine') : implode(', ', $parts);
        }

        return parent::cell($column, $row);
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $prefixes = CallRestrictions::normalizePrefixes((string) $values['prefixes']);
        if ($prefixes === []) {
            throw new InvalidArgumentException(t('Bitte mindestens einen Präfix angeben.'));
        }
        if (count($prefixes) > self::MAX_PREFIXES) {
            throw new InvalidArgumentException(
                t('Höchstens {max} Präfixe je Eintrag.', ['max' => self::MAX_PREFIXES]),
            );
        }
        $values['prefixes'] = implode(',', $prefixes);
        if (strlen($values['prefixes']) > 2048) {
            throw new InvalidArgumentException(
                t('„{field}“ ist zu lang (höchstens {max} Zeichen).', [
                    'field' => t('Gesperrte Präfixe'),
                    'max' => 2048,
                ]),
            );
        }

        return $values;
    }

    public function formValues(?array $row): array
    {
        $values = parent::formValues($row);
        // Im Formular einer pro Zeile, damit lange Listen lesbar bleiben
        if ($row !== null) {
            $values['prefixes'] = implode("\n", CallRestrictions::parsePrefixes((string) $row['prefixes']));
        }

        return $values;
    }

    // ----------------------------------------------------- Gruppen-Ausnahmen

    protected function loadCustom(Field $field, array $row): mixed
    {
        $stmt = $this->pdo->prepare('SELECT group_id FROM call_restriction_groups WHERE restriction_id = ?');
        $stmt->execute([(int) $row['id']]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    protected function customInput(Field $field, Request $request): mixed
    {
        return array_values(array_unique(array_map('intval', $request->inputArray('exempt_groups'))));
    }

    protected function saveCustom(Field $field, int $id, Request $request): void
    {
        $this->pdo->prepare('DELETE FROM call_restriction_groups WHERE restriction_id = ?')->execute([$id]);
        $groups = $this->groupChoices();
        $insert = $this->pdo->prepare('INSERT INTO call_restriction_groups (restriction_id, group_id) VALUES (?, ?)');
        foreach ($this->customInput($field, $request) as $groupId) {
            if (isset($groups[$groupId])) {
                $insert->execute([$id, $groupId]);
            }
        }
    }

    /**
     * @return array<int, string> Gruppen-ID => Name
     */
    public function groupChoices(): array
    {
        $groups = [];
        foreach ($this->pdo->query('SELECT id, name FROM extension_groups ORDER BY name')->fetchAll() as $row) {
            $groups[(int) $row['id']] = (string) $row['name'];
        }

        return $groups;
    }

    // --------------------------------------------------------------- Vorlagen

    /**
     * Schlüssel der Vorlagen und Länder, die schon angelegt sind.
     *
     * @return array<string, true>
     */
    public function usedPresets(): array
    {
        $used = [];
        foreach ($this->pdo->query('SELECT preset FROM call_restrictions WHERE preset IS NOT NULL')->fetchAll() as $r) {
            $used[(string) $r['preset']] = true;
        }

        return $used;
    }

    /**
     * Eine Vorlage oder ein Land als Eintrag anlegen.
     *
     * @return array{id: int, name: string}|null null, wenn es den Eintrag schon gibt
     * @throws InvalidArgumentException bei unbekannter Vorlage
     */
    public function addPreset(string $key): ?array
    {
        if (str_starts_with($key, 'country:')) {
            $codes = substr($key, 8);
            $name = CountryCodes::name($codes);
            if ($name === null) {
                throw new InvalidArgumentException(t('Unbekanntes Land.'));
            }
            $name = t('Land: {country}', ['country' => $name]);
            $prefixes = CountryCodes::prefixes($codes);
        } else {
            $preset = RestrictionPresets::all()[$key] ?? null;
            if ($preset === null) {
                throw new InvalidArgumentException(t('Unbekannte Vorlage.'));
            }
            $name = $preset['name'];
            $prefixes = $preset['prefixes'];
        }
        if (isset($this->usedPresets()[$key])) {
            return null;
        }
        $name = mb_substr($name, 0, 64);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM call_restrictions WHERE name = ?');
        $stmt->execute([$name]);
        if ((int) $stmt->fetchColumn() > 0) {
            return null;
        }
        $this->pdo->prepare(
            'INSERT INTO call_restrictions (name, prefixes, direction, preset, enabled) VALUES (?, ?, ?, ?, 1)',
        )->execute([$name, implode(',', $prefixes), 'outbound', $key]);

        return ['id' => (int) $this->pdo->lastInsertId(), 'name' => $name];
    }
}
