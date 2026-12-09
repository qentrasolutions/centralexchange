<?php

declare(strict_types=1);

namespace Tx9\Admin;

use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\Destination;
use Tx9\Telephony\FeatureCodes;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Grundlage einer Verwaltungsseite (F-ADM-01): Liste mit Suche, Formular zum
 * Anlegen und Bearbeiten, Löschen. Ein Modul beschreibt Tabelle und Felder;
 * Prüfung, Speichern und Darstellung übernimmt diese Klasse, Sonderfälle
 * überschreibt das Modul.
 */
abstract class Module
{
    /** Wer gerade speichert oder löscht (für Prüfungen wie "nicht das eigene Konto") */
    protected ?User $actor = null;

    private ?FeatureCodes $featureCodes = null;

    public function __construct(protected readonly PDO $pdo)
    {
    }

    /**
     * Eingestellter Funktionscode (Einstellungen > Funktionscodes) für Hinweistexte.
     */
    protected function featureCode(string $key): string
    {
        $this->featureCodes ??= FeatureCodes::fromSettings((new SettingsRepository($this->pdo))->all());

        return $this->featureCodes->get($key);
    }

    public function actingAs(User $user): void
    {
        $this->actor = $user;
    }

    /** URL der Liste, z. B. /ring-groups */
    abstract public function path(): string;

    abstract public function title(): string;

    /** Bezeichnung eines Datensatzes, z. B. "Klingelgruppe" */
    abstract public function singular(): string;

    abstract public function table(): string;

    /** @return list<Field> */
    abstract public function fields(): array;

    /** @return array<string, string> Spalte => Überschrift */
    abstract public function columns(): array;

    /** Kurze Erklärung über der Liste. */
    public function description(): string
    {
        return '';
    }

    /** Typ im Revisionsprotokoll */
    public function auditType(): string
    {
        return rtrim($this->table(), 's');
    }

    /** @return list<string> */
    protected function searchColumns(): array
    {
        return ['name'];
    }

    protected function orderBy(): string
    {
        return 'name';
    }

    /** Ändert sich durch Speichern die Asterisk-Konfiguration? */
    public function affectsAsterisk(): bool
    {
        return true;
    }

    public function canEdit(User $user): bool
    {
        return in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true);
    }

    public function canCreate(User $user): bool
    {
        return $this->canEdit($user);
    }

    /** Reiter über der Liste, z. B. Eingehende Regeln | Geschäftszeiten | Sperrliste */
    /** @return array<string, string> Pfad => Text */
    public function tabs(): array
    {
        return [];
    }

    /** @return array<string, string> Text => Link, rechts über der Liste */
    public function headerLinks(User $user): array
    {
        return [];
    }

    /** @return array<string, string> Text => Link je Zeile */
    public function rowLinks(array $row, User $user): array
    {
        return [];
    }

    /**
     * Zusätzlicher Inhalt unter der Liste (Teil-Template und Daten), z. B. Live-Status.
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    public function indexExtra(User $user): ?array
    {
        return null;
    }

    /**
     * Zusätzlicher Inhalt über der Liste (Teil-Template und Daten), z. B. neu erkannte Geräte.
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    public function indexTop(User $user): ?array
    {
        return null;
    }

    /**
     * Zusätzlicher Inhalt unter dem Formular (Teil-Template und Daten).
     *
     * @param array<string, mixed>|null $row null = neu anlegen
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    public function formExtra(?array $row, User $user): ?array
    {
        return null;
    }

    /**
     * Reiter im Formular: Schlüssel => Beschriftung. Leer = alle Abschnitte untereinander.
     *
     * @return array<string, string>
     */
    public function formTabs(): array
    {
        return [];
    }

    /** Reiter (Schlüssel aus formTabs), in dem ein Abschnitt steht; '' = erster Reiter */
    public function sectionTab(string $section): string
    {
        return '';
    }

    /**
     * Abschnitt, den diese Person nur ansehen darf: Begründung, sonst ''.
     * Gesperrte Abschnitte werden nicht abgeschickt; das Modul muss sie beim Speichern übergehen.
     */
    public function sectionLocked(string $section, User $user): string
    {
        return '';
    }

    /** Feld, ohne dessen Wert der Abschnitt ausgeblendet wird ('' = immer sichtbar) */
    public function sectionShownWith(string $section): string
    {
        return '';
    }

    /**
     * Überschrift des Formulars statt „… bearbeiten“, z. B. Nummer und Name.
     *
     * @param array<string, mixed>|null $row
     */
    public function formHeading(?array $row): string
    {
        return '';
    }

    /** Hinweis über dem Formular (z. B. Zugangsdaten). */
    public function formNotice(?array $row): string
    {
        return '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(string $search = ''): array
    {
        $sql = 'SELECT * FROM ' . $this->table();
        $params = [];
        $search = trim($search);
        if ($search !== '' && $this->searchColumns() !== []) {
            $where = [];
            foreach ($this->searchColumns() as $column) {
                $where[] = "{$column} LIKE ?";
                $params[] = '%' . addcslashes($search, '%_\\') . '%';
            }
            $sql .= ' WHERE ' . implode(' OR ', $where);
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY ' . $this->orderBy() . ' LIMIT 1000');
        $stmt->execute($params);

        return array_map(fn (array $row): array => $this->decorate($row), $stmt->fetchAll());
    }

    /**
     * Zusätzliche Werte für die Liste (z. B. Anzahl der Mitglieder).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected function decorate(array $row): array
    {
        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . $this->table() . ' WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Externer Link einer Zelle (öffnet in neuem Tab), null = kein Link.
     *
     * @param array<string, mixed> $row
     */
    public function cellLink(string $column, array $row): ?string
    {
        return null;
    }

    /**
     * Text einer Zelle in der Liste (wird im Template escaped).
     *
     * @param array<string, mixed> $row
     */
    public function cell(string $column, array $row): string
    {
        foreach ($this->fields() as $field) {
            if ($field->name !== $column) {
                continue;
            }
            if ($field->type === 'checkbox') {
                return (int) ($row[$column] ?? 0) === 1 ? t('ja') : t('nein');
            }
            if ($field->type === 'select') {
                return $this->flatOptions($field)[(string) ($row[$column] ?? '')] ?? (string) ($row[$column] ?? '');
            }
            if ($field->type === 'destination') {
                return Destination::describe(Destination::fromRow($row, $column), $this->pdo);
            }
        }

        return (string) ($row[$column] ?? '');
    }

    // ------------------------------------------------------------- Formular

    /**
     * Werte für das Formular aus einem Datensatz (oder Vorgaben für neu).
     *
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>
     */
    public function formValues(?array $row): array
    {
        $values = [];
        foreach ($this->fields() as $field) {
            $name = $field->name;
            switch ($field->type) {
                case 'destination':
                    $destination = $row === null ? new Destination(
                        Destination::HANGUP,
                    ) : Destination::fromRow($row, $name);
                    $values[$name] = $destination->choice();
                    $values[$name . '_number'] = (string) $destination->number;
                    break;
                case 'members':
                    $values[$name] = $row === null ? [] : $this->loadMembers($field, (int) $row['id']);
                    break;
                case 'secret':
                    $values[$name] = '';
                    break;
                case 'custom':
                    $values[$name] = $row === null ? null : $this->loadCustom($field, $row);
                    break;
                default:
                    $values[$name] = $row === null ? $field->default : (string) ($row[$name] ?? '');
            }
        }

        return $values;
    }

    /**
     * Vorbelegung für einen neuen Eintrag aus der Adresse, z. B. ein erkanntes Telefon.
     *
     * @return array<string, string>
     */
    public function prefill(Request $request): array
    {
        return [];
    }

    /**
     * Werte aus dem abgeschickten Formular, um es nach einem Fehler wieder anzuzeigen.
     *
     * @return array<string, mixed>
     */
    public function inputValues(Request $request): array
    {
        $values = [];
        foreach ($this->fields() as $field) {
            $name = $field->name;
            $values[$name] = match ($field->type) {
                'members' => $this->memberInput($request, $name),
                'custom' => $this->customInput($field, $request),
                'secret' => '',
                'checkbox' => $request->input($name) === '1' ? '1' : '0',
                default => $request->input($name),
            };
            if ($field->type === 'destination') {
                $values[$name . '_number'] = $request->input($name . '_number');
            }
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    public function flatOptions(Field $field): array
    {
        $flat = [];
        foreach ($field->options as $key => $value) {
            if (is_array($value)) {
                $flat += $value;
            } else {
                $flat[(string) $key] = $value;
            }
        }

        return $flat;
    }

    // ------------------------------------------------------------ Speichern

    /**
     * @return int ID des gespeicherten Datensatzes
     * @throws InvalidArgumentException bei ungültigen Eingaben
     */
    public function save(Request $request, ?int $id): int
    {
        $existing = $id === null ? null : $this->find($id);
        if ($id !== null && $existing === null) {
            throw new InvalidArgumentException(t('Der Datensatz existiert nicht mehr.'));
        }

        $values = [];
        foreach ($this->fields() as $field) {
            if ($field->type === 'destination') {
                $destination = Destination::fromInput(
                    $request->input($field->name),
                    $request->input($field->name . '_number'),
                    $this->pdo,
                );
                $values += $destination->toRow($field->name);
                continue;
            }
            if (!$field->isColumn()) {
                continue;
            }
            $value = $this->fieldValue($field, $request->input($field->name), $existing);
            if ($value !== false) {
                $values[$field->name] = $value;
            }
        }
        $values = $this->check($values, $request, $existing);

        $this->pdo->beginTransaction();
        try {
            if ($id === null) {
                $columns = array_keys($values);
                $this->pdo->prepare(sprintf(
                    'INSERT INTO %s (%s) VALUES (%s)',
                    $this->table(),
                    implode(', ', $columns),
                    implode(', ', array_fill(0, count($columns), '?')),
                ))->execute(array_values($values));
                $id = (int) $this->pdo->lastInsertId();
            } elseif ($values !== []) {
                $set = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($values)));
                $this->pdo->prepare("UPDATE {$this->table()} SET {$set} WHERE id = ?")
                    ->execute([...array_values($values), $id]);
            }
            foreach ($this->fields() as $field) {
                if ($field->type === 'members') {
                    $this->saveMembers($field, $id, $this->memberInput($request, $field->name));
                } elseif ($field->type === 'custom') {
                    $this->saveCustom($field, $id, $request);
                }
            }
            $this->afterSave($id, $request, $existing);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            if ($e instanceof \PDOException && str_contains($e->getMessage(), 'Duplicate entry')) {
                throw new InvalidArgumentException(
                    t('Ein Eintrag mit diesem Namen oder dieser Nummer existiert schon.'),
                );
            }
            throw $e;
        }

        return $id;
    }

    /**
     * Prüfung und Umwandlung eines Feldes. false = Spalte nicht ändern.
     *
     * @param array<string, mixed>|null $existing
     */
    protected function fieldValue(Field $field, string $raw, ?array $existing): string|int|null|false
    {
        $label = $field->label;
        if ($field->type === 'checkbox') {
            return $raw === '1' ? 1 : 0;
        }
        if ($field->type === 'secret') {
            if ($raw === '') {
                if ($existing === null && $field->required) {
                    throw new InvalidArgumentException(t('Bitte „{field}“ ausfüllen.', ['field' => $label]));
                }

                return $existing === null ? '' : false;
            }
            if (preg_match('/[\x00-\x1F\x7F;\s]/', $raw)) {
                throw new InvalidArgumentException(
                    t('„{field}“ enthält Leerzeichen oder Steuerzeichen.', ['field' => $label]),
                );
            }

            return $raw;
        }

        $value = trim($raw);
        if ($value === '') {
            if ($field->required) {
                throw new InvalidArgumentException(t('Bitte „{field}“ ausfüllen.', ['field' => $label]));
            }
            if ($field->type === 'number') {
                return $field->nullable ? null : $field->min;
            }

            return $field->nullable ? null : '';
        }

        switch ($field->type) {
            case 'number':
                if (!preg_match('/^-?[0-9]+$/', $value)) {
                    throw new InvalidArgumentException(t('„{field}“ muss eine Zahl sein.', ['field' => $label]));
                }
                $number = (int) $value;
                if ($number < $field->min || ($field->max > 0 && $number > $field->max)) {
                    throw new InvalidArgumentException(t('„{field}“ muss zwischen {min} und {max} liegen.', [
                        'field' => $label,
                        'min' => $field->min,
                        'max' => $field->max,
                    ]));
                }

                return $number;
            case 'select':
                if (!array_key_exists($value, $this->flatOptions($field))) {
                    throw new InvalidArgumentException(t('Ungültige Auswahl bei „{field}“.', ['field' => $label]));
                }

                return $field->nullable && $value === '' ? null : $value;
            case 'email':
                if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    throw new InvalidArgumentException(t('Ungültige E-Mail-Adresse: {email}', ['email' => $value]));
                }
                break;
        }

        $max = $field->max > 0 ? $field->max : 255;
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException(
                t('„{field}“ ist zu lang (höchstens {max} Zeichen).', ['field' => $label, 'max' => $max]),
            );
        }
        if ($field->type !== 'textarea' && preg_match('/[\x00-\x1F\x7F]/u', $value)) {
            throw new InvalidArgumentException(t('„{field}“ enthält Steuerzeichen.', ['field' => $label]));
        }

        return $value;
    }

    /**
     * Fachliche Prüfung nach den Feldern; darf Werte ergänzen oder ändern.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    protected function check(array $values, Request $request, ?array $existing): array
    {
        return $values;
    }

    /**
     * @param array<string, mixed>|null $existing
     */
    protected function afterSave(int $id, Request $request, ?array $existing): void
    {
    }

    // ------------------------------------------------------- Sammelaktionen

    /**
     * Aktionen für mehrere markierte Zeilen: Schlüssel => Beschriftung.
     * Leer heißt: keine Auswahlkästchen in der Liste.
     *
     * @return array<string, string>
     */
    public function bulkActions(User $user): array
    {
        return [];
    }

    /**
     * Rückfrage vor einer Sammelaktion ('' = keine), z. B. vor dem Löschen.
     */
    public function bulkConfirm(string $action): string
    {
        return '';
    }

    /**
     * Kategorien einer Zeile, nach denen sich alle passenden Zeilen auf einmal
     * markieren lassen: Gruppe => Wert, z. B. ['Status' => 'gesperrt'].
     *
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    public function bulkCategories(array $row): array
    {
        return [];
    }

    /**
     * Sammelaktion ausführen.
     *
     * @param list<int> $ids vorhandene Datensätze
     * @return array{0: string, 1: bool} Meldung, ob sich Daten geändert haben
     * @throws InvalidArgumentException bei unbekannter Aktion
     */
    public function bulk(string $action, array $ids): array
    {
        throw new InvalidArgumentException(t('Unbekannte Aktion.'));
    }

    // ------------------------------------------------------------- Löschen

    public function delete(int $id): void
    {
        $this->assertDeletable($id);
        $this->pdo->prepare('DELETE FROM ' . $this->table() . ' WHERE id = ?')->execute([$id]);
    }

    /**
     * @throws InvalidArgumentException wenn der Datensatz noch verwendet wird
     */
    protected function assertDeletable(int $id): void
    {
    }

    /**
     * @param list<string> $usages
     */
    protected static function failIfUsed(array $usages): void
    {
        if ($usages !== []) {
            throw new InvalidArgumentException(
                t('Wird noch verwendet: {list}', ['list' => implode(', ', array_slice($usages, 0, 5))]),
            );
        }
    }

    // ----------------------------------------------------------- Mitglieder

    /**
     * Ausgewählte Nebenstellen in Reihenfolge: members_on[] und members_pos[id].
     *
     * @return list<int>
     */
    public function memberInput(Request $request, string $name): array
    {
        $selected = array_map('intval', array_values($request->inputArray($name . '_on')));
        $positions = $request->inputArray($name . '_pos');
        $order = [];
        foreach (array_unique($selected) as $i => $id) {
            if ($id <= 0) {
                continue;
            }
            $position = $positions[(string) $id] ?? '';
            $order[$id] = [ctype_digit($position) ? (int) $position : 1000, $i];
        }
        uasort($order, static fn (array $a, array $b): int => $a <=> $b);

        return array_keys($order);
    }

    /**
     * Mitglieder-Felder brauchen options: ['table' => …, 'key' => …].
     *
     * @return list<int>
     */
    protected function loadMembers(Field $field, int $id): array
    {
        $table = $field->options['table'];
        $key = $field->options['key'];
        $stmt = $this->pdo->prepare(
            "SELECT extension_id FROM {$table} WHERE {$key} = ? ORDER BY position, extension_id",
        );
        $stmt->execute([$id]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param list<int> $members
     */
    protected function saveMembers(Field $field, int $id, array $members): void
    {
        $table = $field->options['table'];
        $key = $field->options['key'];
        $this->pdo->prepare("DELETE FROM {$table} WHERE {$key} = ?")->execute([$id]);
        $insert = $this->pdo->prepare("INSERT INTO {$table} ({$key}, extension_id, position) VALUES (?, ?, ?)");
        $exists = $this->pdo->prepare('SELECT COUNT(*) FROM extensions WHERE id = ?');
        foreach ($members as $position => $extensionId) {
            $exists->execute([$extensionId]);
            if ((int) $exists->fetchColumn() === 0) {
                continue;
            }
            $insert->execute([$id, $extensionId, $position + 1]);
        }
    }

    /**
     * Alle Nebenstellen für Mitglieder-Felder.
     *
     * @return list<array{id: int, number: string, display_name: string, department: string, groups: list<string>}>
     */
    public function extensionChoices(): array
    {
        $groups = [];
        foreach (
            $this->pdo->query(
                'SELECT m.extension_id, g.name FROM extension_group_members m'
                . ' JOIN extension_groups g ON g.id = m.group_id ORDER BY g.name',
            )->fetchAll() as $g
        ) {
            $groups[(int) $g['extension_id']][] = (string) $g['name'];
        }

        return array_map(
            static fn (array $r): array => [
                'id' => (int) $r['id'],
                'number' => (string) $r['number'],
                'display_name' => (string) $r['display_name'],
                'department' => trim((string) ($r['department'] ?? '')),
                'groups' => $groups[(int) $r['id']] ?? [],
            ],
            $this->pdo->query(
                'SELECT x.id, x.number, x.display_name, u.department FROM extensions x'
                . ' LEFT JOIN users u ON u.id = x.user_id ORDER BY x.number',
            )->fetchAll(),
        );
    }

    // --------------------------------------------------------- Eigene Felder

    /**
     * @param array<string, mixed> $row
     */
    protected function loadCustom(Field $field, array $row): mixed
    {
        return null;
    }

    protected function customInput(Field $field, Request $request): mixed
    {
        return null;
    }

    protected function saveCustom(Field $field, int $id, Request $request): void
    {
    }

    /**
     * Daten, die Teil-Templates eigener Felder brauchen.
     *
     * @return array<string, mixed>
     */
    public function viewData(): array
    {
        $data = [];
        foreach ($this->fields() as $field) {
            if ($field->type === 'destination' && !isset($data['destinations'])) {
                $data['destinations'] = Destination::options($this->pdo);
            }
            if ($field->type === 'members' && !isset($data['extensionChoices'])) {
                $data['extensionChoices'] = $this->extensionChoices();
            }
        }

        return $data;
    }

    /**
     * Werte fürs Revisionsprotokoll ohne Geheimnisse.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function auditValues(array $row): array
    {
        foreach ($this->fields() as $field) {
            if ($field->type === 'secret') {
                unset($row[$field->name]);
            }
        }
        unset($row['created_at'], $row['updated_at']);

        return $row;
    }
}
