<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Telephony\EmergencyNumbers;
use Tx9\Telephony\InternalNumbers;
use InvalidArgumentException;
use PDO;

/**
 * Notrufnummern (F-TEL-07), frei einrichtbar: Name, Nummer, bis zu fünf
 * Trunks in fester Reihenfolge, eigene Rufnummer für die Leitstelle und
 * Benachrichtigung. Notrufe gehen immer durch: ohne Berechtigung, trotz
 * Sperren und ausgehender Regeln, mit oder ohne Amtsholung.
 */
final class EmergencyNumbersModule extends Module
{
    public const ROUTES = ['trunk1_id', 'trunk2_id', 'trunk3_id', 'trunk4_id', 'trunk5_id'];

    public function path(): string
    {
        return '/emergency-numbers';
    }

    public function title(): string
    {
        return t('Notrufnummern');
    }

    public function singular(): string
    {
        return t('Notrufnummer');
    }

    public function table(): string
    {
        return 'emergency_numbers';
    }

    public function auditType(): string
    {
        return 'emergency_number';
    }

    public function tabs(): array
    {
        return OutboundRulesModule::sectionTabs();
    }

    public function description(): string
    {
        return t(
            'Notrufe gehen immer durch: auch ohne Berechtigung für externe Gespräche, trotz Sperren, '
                . 'Beschränkungen und ausgehender Regeln, mit oder ohne Amtsholung ({prefix}112 wie 112). '
                . 'Fällt ein Trunk aus, geht der Notruf über den nächsten.',
            ['prefix' => $this->outboundPrefix()],
        );
    }

    protected function searchColumns(): array
    {
        return ['name', 'number'];
    }

    protected function orderBy(): string
    {
        return 'position, id';
    }

    public function fields(): array
    {
        $auto = ['' => t('– automatisch: Notruf-Trunk zuerst, dann alle –')];
        $none = ['' => t('– keiner –')];
        $trunks = [];
        foreach ($this->pdo->query('SELECT id, name FROM trunks ORDER BY priority, name')->fetchAll() as $t) {
            $trunks[(string) $t['id']] = (string) $t['name'];
        }
        $general = t('Allgemein');
        $route = t('Wege nach außen');
        $notify = t('Benachrichtigung');

        $fields = [
            new Field('name', t('Name'), required: true, max: 64, section: $general, placeholder: t('Rettung')),
            new Field(
                'number',
                t('Nummer'),
                required: true,
                max: 16,
                section: $general,
                placeholder: '144',
                hint: t('So, wie sie gewählt wird, ohne Amtsholung.')
            ),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1', section: $general),
            new Field(
                'position',
                t('Reihenfolge'),
                'number',
                default: (string) $this->nextPosition(),
                min: 1,
                max: 9999,
                section: $general,
                hint: t('Nur für die Liste.')
            ),
            new Field(
                'caller_id',
                t('Übertragene Rufnummer'),
                max: 32,
                section: $route,
                placeholder: '+43 1 234567',
                hint: t(
                    'Damit die Leitstelle weiß, woher der Anruf kommt, z. B. die Stammnummer des Standorts. '
                        . 'Leer = Rufnummer der Nebenstelle bzw. des Trunks. Rufnummernunterdrückung gilt nie.',
                )
            ),
        ];
        foreach (self::ROUTES as $i => $key) {
            $fields[] = new Field(
                $key,
                t('Trunk {n}', ['n' => $i + 1]),
                'select',
                options: ($i === 0 ? $auto : $none) + $trunks,
                nullable: true,
                section: $route,
                hint: $i === 0
                    ? t('Die weiteren Trunks werden der Reihe nach versucht, wenn einer nicht erreichbar ist.')
                    : '',
            );
        }
        $fields[] = new Field(
            'notify',
            t('Bei Wahl dieser Nummer benachrichtigen'),
            'checkbox',
            default: '1',
            section: $notify,
        );
        $fields[] = new Field(
            'notify_emails',
            t('E-Mail an'),
            max: 500,
            section: $notify,
            placeholder: 'empfang@firma.at, ersthelfer@firma.at',
            hint: t('Mehrere durch Komma getrennt. Kommt innerhalb einer Minute (Einstellungen > E-Mail).'),
        );
        $fields[] = new Field(
            'notify_extensions',
            t('Meldung im Webclient'),
            'members',
            options: ['table' => 'emergency_number_notify', 'key' => 'emergency_number_id'],
            section: $notify,
            hint: t('Diese Nebenstellen sehen im Webclient sofort, wer gerade den Notruf gewählt hat.'),
        );

        return $fields;
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Nummer'),
            'route1' => t('Trunk 1'),
            'route2' => t('Trunk 2'),
            'route3' => t('Trunk 3'),
            'caller_id' => t('Übertragene Rufnummer'),
            'notify' => t('Benachrichtigung'),
            'enabled' => t('Aktiv'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        if (preg_match('/^route([1-5])$/', $column, $m)) {
            $index = (int) $m[1] - 1;
            $routes = $this->routeNames($row);
            if ($routes === [] && $index === 0) {
                return t('automatisch');
            }

            return $routes[$index] ?? '–';
        }
        if ($column === 'caller_id') {
            return $row['caller_id'] === '' ? t('wie Nebenstelle') : (string) $row['caller_id'];
        }
        if ($column === 'notify') {
            if ((int) $row['notify'] !== 1) {
                return t('aus');
            }
            $parts = [];
            $emails = array_filter(array_map('trim', explode(',', (string) $row['notify_emails'])));
            if ($emails !== []) {
                $parts[] = t('{count} E-Mail', ['count' => count($emails)]);
            }
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) FROM emergency_number_notify WHERE emergency_number_id = ?',
            );
            $stmt->execute([(int) $row['id']]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $parts[] = t('{count} Webclient', ['count' => $count]);
            }

            return $parts === [] ? t('Ereignisprotokoll') : implode(', ', $parts);
        }

        return parent::cell($column, $row);
    }

    /**
     * Namen der eingestellten Trunks in Reihenfolge, Lücken übersprungen.
     *
     * @param array<string, mixed> $row
     * @return list<string>
     */
    private function routeNames(array $row): array
    {
        $names = [];
        foreach (self::ROUTES as $key) {
            if (($row[$key] ?? null) === null) {
                continue;
            }
            $stmt = $this->pdo->prepare('SELECT name FROM trunks WHERE id = ?');
            $stmt->execute([(int) $row[$key]]);
            $name = $stmt->fetchColumn();
            if ($name !== false) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['number'] = EmergencyNumbers::normalize((string) $values['number']);
        if ($existing === null || $existing['number'] !== $values['number']) {
            (new InternalNumbers($this->pdo))->assertNotInternal($values['number']);
        }
        if ($values['caller_id'] !== '') {
            $values['caller_id'] = (string) preg_replace('/[\s\/()-]/', '', (string) $values['caller_id']);
            if (!preg_match('/^\+?[0-9]{2,32}$/', $values['caller_id'])) {
                throw new InvalidArgumentException(
                    t('Ungültige Rufnummer: {number}', ['number' => $values['caller_id']]),
                );
            }
        }
        // Lücken schließen und doppelte Trunks entfernen: Trunk 1, 2, 3 … in Reihenfolge
        $routes = [];
        foreach (self::ROUTES as $key) {
            $id = $values[$key] === null ? null : (int) $values[$key];
            if ($id !== null && !in_array($id, $routes, true)) {
                $routes[] = $id;
            }
        }
        foreach (self::ROUTES as $i => $key) {
            $values[$key] = $routes[$i] ?? null;
        }
        $emails = [];
        foreach (preg_split('/[\s,;]+/', (string) $values['notify_emails'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException(t('Ungültige E-Mail-Adresse: {email}', ['email' => $email]));
            }
            $emails[strtolower($email)] = $email;
        }
        $values['notify_emails'] = implode(', ', $emails);
        if (mb_strlen($values['notify_emails']) > 500) {
            throw new InvalidArgumentException(t('Zu viele E-Mail-Adressen.'));
        }

        return $values;
    }

    // ------------------------------------------------------- Sammelaktionen

    public function bulkActions(User $user): array
    {
        if (!$this->canEdit($user)) {
            return [];
        }

        return [
            'up' => t('Nach oben'),
            'down' => t('Nach unten'),
            'enable' => t('Aktivieren'),
            'disable' => t('Deaktivieren'),
            'delete' => t('Löschen'),
        ];
    }

    public function bulkConfirm(string $action): string
    {
        return match ($action) {
            'delete' => t('Die markierten Notrufnummern löschen? Sie werden dann wie normale Nummern gewählt.'),
            'disable' => t('Die markierten Notrufnummern deaktivieren? Sie werden dann wie normale Nummern gewählt.'),
            default => '',
        };
    }

    public function bulk(string $action, array $ids): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $count = count($ids);
        switch ($action) {
            case 'up':
            case 'down':
                $this->move($ids, $action === 'up' ? -1 : 1);

                return [t('Reihenfolge geändert.'), false];
            case 'enable':
            case 'disable':
                $this->pdo->prepare("UPDATE emergency_numbers SET enabled = ? WHERE id IN ({$in})")
                    ->execute([$action === 'enable' ? 1 : 0, ...$ids]);

                return [$action === 'enable'
                    ? t('{count} Notrufnummer(n) aktiviert.', ['count' => $count])
                    : t('{count} Notrufnummer(n) deaktiviert.', ['count' => $count]), true];
            case 'delete':
                $this->pdo->prepare("DELETE FROM emergency_numbers WHERE id IN ({$in})")->execute($ids);

                return [t('{count} Notrufnummer(n) gelöscht.', ['count' => $count]), true];
        }

        throw new InvalidArgumentException(t('Unbekannte Aktion.'));
    }

    /**
     * Markierte Einträge um eine Stelle verschieben; danach ist die
     * Reihenfolge durchnummeriert (10, 20, 30 …).
     *
     * @param list<int> $ids
     */
    private function move(array $ids, int $direction): void
    {
        $order = array_map(
            'intval',
            $this->pdo->query('SELECT id FROM emergency_numbers ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN),
        );
        $marked = array_flip($ids);
        $indexes = array_keys($order);
        if ($direction > 0) {
            $indexes = array_reverse($indexes);
        }
        foreach ($indexes as $i) {
            $j = $i + $direction;
            if (!isset($marked[$order[$i]]) || !isset($order[$j]) || isset($marked[$order[$j]])) {
                continue;
            }
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }
        $update = $this->pdo->prepare('UPDATE emergency_numbers SET position = ? WHERE id = ?');
        foreach ($order as $i => $id) {
            $update->execute([($i + 1) * 10, $id]);
        }
    }

    // ------------------------------------------------------------ Vorlagen

    public function indexExtra(User $user): ?array
    {
        if (!$this->canEdit($user)) {
            return null;
        }
        $existing = array_flip(EmergencyNumbers::numbers($this->pdo));
        $templates = [];
        foreach (EmergencyNumbers::templates() as $key => $template) {
            $numbers = [];
            foreach ($template['numbers'] as $number => $name) {
                $number = (string) $number;
                $numbers[] = ['number' => $number, 'name' => $name, 'exists' => isset($existing[$number])];
            }
            $templates[$key] = ['label' => $template['label'], 'numbers' => $numbers];
        }

        return ['emergency/templates', ['templates' => $templates, 'action' => $this->path() . '/template']];
    }

    /**
     * Nummern aus einer Vorlage anlegen, die es noch nicht gibt. Trunks und
     * Benachrichtigung kommen vom ersten vorhandenen Eintrag, damit nicht
     * jede Nummer einzeln eingestellt werden muss.
     *
     * @param list<string> $numbers
     * @return array{added: list<string>, skipped: list<string>}
     */
    public function addFromTemplate(string $country, array $numbers): array
    {
        $template = EmergencyNumbers::templates()[$country] ?? null;
        if ($template === null) {
            throw new InvalidArgumentException(t('Unbekannte Vorlage.'));
        }
        $existing = array_flip(EmergencyNumbers::numbers($this->pdo));
        $model = $this->pdo->query('SELECT * FROM emergency_numbers ORDER BY position, id LIMIT 1')->fetch() ?: null;
        $members = [];
        if ($model !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT extension_id FROM emergency_number_notify WHERE emergency_number_id = ? ORDER BY position',
            );
            $stmt->execute([(int) $model['id']]);
            $members = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }
        $position = $this->nextPosition();
        $internal = new InternalNumbers($this->pdo);
        $added = [];
        $skipped = [];
        $insert = $this->pdo->prepare(
            'INSERT INTO emergency_numbers (name, number, position, enabled, trunk1_id, trunk2_id, trunk3_id,'
                . ' trunk4_id, trunk5_id, caller_id, notify, notify_emails)'
                . ' VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        $member = $this->pdo->prepare(
            'INSERT INTO emergency_number_notify (emergency_number_id, extension_id, position) VALUES (?, ?, ?)',
        );
        foreach ($template['numbers'] as $number => $name) {
            $number = (string) $number;
            if (!in_array($number, $numbers, true) || isset($existing[$number])) {
                continue;
            }
            try {
                $internal->assertNotInternal($number);
            } catch (InvalidArgumentException $e) {
                $skipped[] = $e->getMessage();
                continue;
            }
            $insert->execute([
                $name,
                $number,
                $position,
                $model['trunk1_id'] ?? null,
                $model['trunk2_id'] ?? null,
                $model['trunk3_id'] ?? null,
                $model['trunk4_id'] ?? null,
                $model['trunk5_id'] ?? null,
                (string) ($model['caller_id'] ?? ''),
                (int) ($model['notify'] ?? 1),
                (string) ($model['notify_emails'] ?? ''),
            ]);
            $id = (int) $this->pdo->lastInsertId();
            foreach ($members as $i => $extensionId) {
                $member->execute([$id, $extensionId, $i + 1]);
            }
            $position += 10;
            $added[] = $number . ' ' . $name;
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    private function nextPosition(): int
    {
        try {
            $max = (int) $this->pdo->query('SELECT COALESCE(MAX(position), 0) FROM emergency_numbers')->fetchColumn();
        } catch (\PDOException) {
            $max = 0;
        }

        return min(9999, (int) (floor($max / 10) * 10) + 10);
    }

    private function outboundPrefix(): string
    {
        $stmt = $this->pdo->prepare("SELECT value FROM settings WHERE name = 'outbound_prefix'");
        $stmt->execute();
        $prefix = (string) $stmt->fetchColumn();

        return preg_match('/^[0-9]$/', $prefix) ? $prefix : '0';
    }
}
