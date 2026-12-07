<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Auth\UserProfile;
use Tx9\Http\Request;
use InvalidArgumentException;
use PDO;

/**
 * Benutzerkonten (F-ADM-03): Anmeldung, Rolle, zugeordnete Nebenstelle und
 * Profil mit Bild und Firmendaten. Dieselben Konten melden sich am
 * Admin-Webinterface (je nach Rolle) und am Benutzer-Webclient an.
 * Nur Systemadministratoren dürfen Konten ändern.
 */
final class UsersModule extends Module
{
    public const MIN_PASSWORD = 10;

    /** Spalten, die nie in Liste, Formular oder Revisionsprotokoll gehören */
    private const SECRET_COLUMNS = ['password_hash', 'totp_secret', 'totp_last_timestep', 'avatar'];

    public function path(): string
    {
        return '/users';
    }

    public function title(): string
    {
        return t('Anmeldekonten');
    }

    public function tabs(): array
    {
        return ExtensionsModule::listTabs();
    }

    public function rowLinks(array $row, User $user): array
    {
        return $row['extension_id'] !== null
            ? [t('Als Benutzer öffnen') => '/extensions/edit?id=' . (int) $row['extension_id']]
            : [];
    }

    public function formNotice(?array $row): string
    {
        if ($row === null || $row['extension_id'] === '') {
            return '';
        }

        return t(
            'Dieses Konto gehört zu einer Nebenstelle. Unter Benutzer lassen sich Konto und Nebenstelle gemeinsam '
                . 'bearbeiten.',
        );
    }

    public function singular(): string
    {
        return t('Benutzerkonto');
    }

    public function table(): string
    {
        return 'users';
    }

    public function auditType(): string
    {
        return 'user';
    }

    public function description(): string
    {
        return t(
            'Alle Konten für das Admin-Webinterface und den Benutzer-Webclient, auch solche ohne Nebenstelle (z. B. '
                . 'reine Administratoren). Konten mit Nebenstelle lassen sich auch unter Benutzer bearbeiten. Die '
                . 'Rolle bestimmt, wer das Admin-Webinterface öffnen darf.',
        );
    }

    public function affectsAsterisk(): bool
    {
        return false;
    }

    public function canEdit(User $user): bool
    {
        return $user->role === Role::SystemAdmin;
    }

    protected function searchColumns(): array
    {
        return ['username', 'display_name', 'email', 'first_name', 'last_name', 'department', 'company'];
    }

    protected function orderBy(): string
    {
        return 'username';
    }

    /**
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        $labels = [];
        foreach (Role::cases() as $role) {
            $labels[$role->value] = $role->label();
        }

        return $labels;
    }

    public function fields(): array
    {
        $extensions = ['' => t('– keine –')];
        $rows = $this->pdo->query('SELECT id, number, display_name FROM extensions ORDER BY number')->fetchAll();
        foreach ($rows as $e) {
            $extensions[(string) $e['id']] = $e['number'] . ' ' . $e['display_name'];
        }
        $account = t('Konto');
        $profile = t('Profil');

        return [
            new Field(
                'username',
                t('Benutzername'),
                required: true,
                max: 64,
                section: $account,
                hint: t('Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich, @')
            ),
            new Field('display_name', t('Anzeigename'), max: 128, section: $account),
            new Field('email', t('E-Mail'), 'email', required: true, max: 255, section: $account),
            new Field(
                'role',
                t('Rolle'),
                'select',
                options: self::roleLabels(),
                default: Role::User->value,
                section: $account,
            ),
            new Field(
                'password',
                t('Passwort'),
                'secret',
                required: true,
                section: $account,
                column: false,
                hint: t('Mindestens {min} Zeichen.', ['min' => self::MIN_PASSWORD])
            ),
            new Field(
                'extension_id',
                t('Nebenstelle'),
                'select',
                options: $extensions,
                section: $account,
                column: false,
                hint: t('Mit dieser Nebenstelle telefoniert das Konto im Webclient.')
            ),
            new Field('is_active', t('Aktiv'), 'checkbox', default: '1', section: $account),
            new Field(
                'can_edit_phonebook',
                t('Firmentelefonbuch bearbeiten'),
                'checkbox',
                section: $account,
                hint: t(
                    'Darf im Webclient Einträge im Firmentelefonbuch anlegen, ändern und löschen. Admin-Rollen '
                        . 'dürfen das immer.',
                ),
            ),
            new Field('avatar', t('Profilbild'), 'custom', partial: 'avatar', section: $profile),
            new Field('first_name', t('Vorname'), max: 64, section: $profile),
            new Field('last_name', t('Nachname'), max: 64, section: $profile),
            new Field('company', t('Firma'), max: 128, section: $profile),
            new Field('department', t('Abteilung'), max: 64, section: $profile),
            new Field(
                'position',
                t('Position'),
                max: 64,
                section: $profile,
                placeholder: t('z. B. Teamleitung Vertrieb'),
            ),
            new Field('location', t('Standort'), max: 64, section: $profile, placeholder: t('z. B. Wien, 2. Stock')),
            new Field('phone_business', t('Telefon geschäftlich'), max: 32, section: $profile),
            new Field('phone_mobile', t('Mobiltelefon'), max: 32, section: $profile),
        ];
    }

    public function columns(): array
    {
        return [
            'username' => t('Benutzername'),
            'name' => t('Name'),
            'department' => t('Abteilung'),
            'extension' => t('Nebenstelle'),
            'role' => t('Rolle'),
            'is_active' => t('Aktiv'),
        ];
    }

    public function rows(string $search = ''): array
    {
        $sql = 'SELECT u.id, u.username, u.display_name, u.email, u.role, u.is_active, u.first_name, u.last_name,'
            . ' u.department, u.avatar_hash,'
            . ' (SELECT GROUP_CONCAT(e.number ORDER BY e.number SEPARATOR \', \') FROM extensions e'
            . ' WHERE e.user_id = u.id) AS extension,'
            . ' (SELECT MIN(e.id) FROM extensions e WHERE e.user_id = u.id) AS extension_id FROM users u';
        $params = [];
        $search = trim($search);
        if ($search !== '') {
            $where = [];
            foreach ($this->searchColumns() as $column) {
                $where[] = "u.{$column} LIKE ?";
                $params[] = '%' . addcslashes($search, '%_\\') . '%';
            }
            $sql .= ' WHERE ' . implode(' OR ', $where);
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY u.username LIMIT 1000');
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'name') {
            return UserProfile::fromRow($row + ['role' => 'user'])->name();
        }

        return parent::cell($column, $row);
    }

    public function find(int $id): ?array
    {
        $row = parent::find($id);
        if ($row === null) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id FROM extensions WHERE user_id = ? ORDER BY number LIMIT 1');
        $stmt->execute([$id]);
        $extension = $stmt->fetchColumn();
        $row['extension_id'] = $extension === false ? '' : (string) $extension;

        return $row;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        if (!preg_match('/^[A-Za-z0-9._@-]{2,64}$/', (string) $values['username'])) {
            throw new InvalidArgumentException(t('Der Benutzername enthält unzulässige Zeichen.'));
        }
        foreach (['phone_business', 'phone_mobile'] as $phone) {
            if ($values[$phone] !== '' && !preg_match('/^\+?[0-9 \/()-]{3,32}$/', (string) $values[$phone])) {
                throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $values[$phone]]));
            }
        }

        $password = $request->input('password');
        if ($password !== '' || $existing === null) {
            if (mb_strlen($password) < self::MIN_PASSWORD) {
                throw new InvalidArgumentException(
                    t('Das Passwort muss mindestens {min} Zeichen haben.', ['min' => self::MIN_PASSWORD]),
                );
            }
            $values['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $extension = $request->input('extension_id');
        if ($extension !== '') {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM extensions WHERE id = ?');
            $stmt->execute([ctype_digit($extension) ? (int) $extension : 0]);
            if ((int) $stmt->fetchColumn() === 0) {
                throw new InvalidArgumentException(t('Die gewählte Nebenstelle gibt es nicht mehr.'));
            }
        }

        if ($existing !== null) {
            $own = $this->actor !== null && $this->actor->id === (int) $existing['id'];
            if ($own && ((int) $values['is_active'] !== 1 || $values['role'] !== Role::SystemAdmin->value)) {
                throw new InvalidArgumentException(
                    t('Das eigene Konto kann nicht deaktiviert oder herabgestuft werden.'),
                );
            }
            if ($values['role'] !== Role::SystemAdmin->value || (int) $values['is_active'] !== 1) {
                self::assertOtherSystemAdmin($this->pdo, (int) $existing['id']);
            }
        }

        $file = $request->file('avatar');
        if ($file !== null && $file['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException(t('Das Hochladen ist fehlgeschlagen.'));
            }
            $avatar = UserProfile::processAvatar($file['tmp_name']);
            $values['avatar'] = $avatar['data'];
            $values['avatar_mime'] = $avatar['mime'];
            $values['avatar_hash'] = $avatar['hash'];
        } elseif ($request->input('avatar_remove') === '1') {
            $values['avatar'] = null;
            $values['avatar_mime'] = null;
            $values['avatar_hash'] = null;
        }

        return $values;
    }

    protected function afterSave(int $id, Request $request, ?array $existing): void
    {
        $extension = $request->input('extension_id');
        $stmt = $this->pdo->prepare('SELECT id FROM extensions WHERE user_id = ?');
        $stmt->execute([$id]);
        $current = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if ($extension === '') {
            $this->pdo->prepare('UPDATE extensions SET user_id = NULL WHERE user_id = ?')->execute([$id]);

            return;
        }
        if (in_array((int) $extension, $current, true)) {
            return; // weitere Nebenstellen, die unter Nebenstellen zugeordnet wurden, bleiben
        }
        $this->pdo->prepare('UPDATE extensions SET user_id = NULL WHERE user_id = ?')->execute([$id]);
        $this->pdo->prepare('UPDATE extensions SET user_id = ? WHERE id = ?')->execute([$id, (int) $extension]);
    }

    protected function assertDeletable(int $id): void
    {
        if ($this->actor !== null && $this->actor->id === $id) {
            throw new InvalidArgumentException(t('Das eigene Konto kann nicht gelöscht werden.'));
        }
        self::assertOtherSystemAdmin($this->pdo, $id);
    }

    /**
     * Es muss immer ein aktiver Systemadministrator übrig bleiben.
     */
    public static function assertOtherSystemAdmin(PDO $pdo, int $id): void
    {
        $stmt = $pdo->prepare(
            "SELECT role = 'system_admin' AND is_active = 1 FROM users WHERE id = ?",
        );
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() !== 1) {
            return;
        }
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM users WHERE role = 'system_admin' AND is_active = 1 AND id <> ?",
        );
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() === 0) {
            throw new InvalidArgumentException(t('Der letzte aktive Systemadministrator muss bleiben.'));
        }
    }

    public function auditValues(array $row): array
    {
        foreach (self::SECRET_COLUMNS as $column) {
            unset($row[$column]);
        }

        return parent::auditValues($row);
    }
}
