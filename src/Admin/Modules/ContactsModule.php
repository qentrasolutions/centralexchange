<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use InvalidArgumentException;

/**
 * Firmentelefonbuch (F-USR-02): Namensanzeige bei eingehenden Anrufen und
 * Telefonbuch der Tischtelefone. Import und Export per CSV (F-ADM-02).
 */
final class ContactsModule extends Module
{
    public const PHONE_COLUMNS = ['phone_business', 'phone_mobile', 'phone_other'];

    public function path(): string
    {
        return '/contacts';
    }

    public function title(): string
    {
        return t('Kontakte');
    }

    public function singular(): string
    {
        return t('Kontakt');
    }

    public function table(): string
    {
        return 'contacts';
    }

    public function auditType(): string
    {
        return 'contact';
    }

    public function affectsAsterisk(): bool
    {
        // Namensanzeige bei eingehenden Anrufen
        return true;
    }

    public function description(): string
    {
        return t(
            'Das Firmentelefonbuch. Ruft eine dieser Nummern an, zeigen die Telefone den Namen an; Tischtelefone '
                . 'laden es als Telefonbuch.',
        );
    }

    public function canEdit(User $user): bool
    {
        // Auch Supervisoren dürfen das Telefonbuch pflegen.
        return in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin, Role::Supervisor], true);
    }

    public function rows(string $search = ''): array
    {
        $sql = 'SELECT * FROM contacts WHERE owner_user_id IS NULL';
        $params = [];
        if (trim($search) !== '') {
            $like = '%' . addcslashes(trim($search), '%_\\') . '%';
            $digits = (string) preg_replace('/[^0-9]/', '', $search);
            $sql .= ' AND (first_name LIKE ? OR last_name LIKE ? OR company LIKE ? OR email LIKE ?'
                . ($digits !== '' ? ' OR phone_business LIKE ? OR phone_mobile LIKE ? OR phone_other LIKE '
                . '?' : '') . ')';
            $params = [$like, $like, $like, $like];
            if ($digits !== '') {
                array_push($params, "%{$digits}%", "%{$digits}%", "%{$digits}%");
            }
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY last_name, first_name, company LIMIT 1000');
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $row = parent::find($id);

        return $row !== null && $row['owner_user_id'] === null ? $row : null;
    }

    public function fields(): array
    {
        return [
            new Field('first_name', t('Vorname'), max: 64),
            new Field('last_name', t('Nachname'), max: 64),
            new Field('company', t('Firma'), max: 128),
            new Field('department', t('Abteilung'), max: 64),
            new Field('phone_business', t('Telefon geschäftlich'), max: 32),
            new Field('phone_mobile', t('Mobil'), max: 32),
            new Field('phone_other', t('Telefon sonstige'), max: 32),
            new Field('email', t('E-Mail'), 'email', max: 255),
            new Field('notes', t('Notizen'), 'textarea', max: 1024),
        ];
    }

    public function columns(): array
    {
        return [
            'display' => t('Name'),
            'company' => t('Firma'),
            'phone_business' => t('Telefon'),
            'phone_mobile' => t('Mobil'),
            'email' => t('E-Mail'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        return $column === 'display' ? self::displayName($row) : parent::cell($column, $row);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function displayName(array $row): string
    {
        $name = trim($row['first_name'] . ' ' . $row['last_name']);
        if ($name === '') {
            return (string) $row['company'];
        }

        return $name;
    }

    public function headerLinks(User $user): array
    {
        $links = [t('CSV-Export') => '/contacts/export'];
        if ($this->canEdit($user)) {
            $links[t('CSV-Import')] = '/contacts/import';
        }

        return $links;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        if (trim($values['first_name'] . $values['last_name'] . $values['company']) === '') {
            throw new InvalidArgumentException(t('Bitte einen Namen oder eine Firma angeben.'));
        }
        $hasNumber = false;
        foreach (self::PHONE_COLUMNS as $column) {
            $values[$column] = self::normalizeNumber((string) $values[$column]);
            $hasNumber = $hasNumber || $values[$column] !== '';
        }
        if (!$hasNumber && $values['email'] === '') {
            throw new InvalidArgumentException(t('Bitte mindestens eine Rufnummer oder E-Mail-Adresse angeben.'));
        }

        return $values;
    }

    /**
     * Rufnummern einheitlich: nur Ziffern, international mit +.
     * "0664 / 123 45-6" wird zu 06641234556, "+43 (1) 234" zu +431234.
     */
    public static function normalizeNumber(string $number): string
    {
        $number = trim($number);
        if ($number === '') {
            return '';
        }
        $plus = str_starts_with($number, '+');
        $digits = (string) preg_replace('/\(0\)|[^0-9]/', '', $number);
        if ($digits === '' || strlen($digits) > 20) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $number]));
        }

        return ($plus ? '+' : '') . $digits;
    }
}
