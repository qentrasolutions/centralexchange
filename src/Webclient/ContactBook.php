<?php

declare(strict_types=1);

namespace Cenx\Webclient;

use Cenx\Auth\User;
use InvalidArgumentException;
use PDO;

/**
 * Kontakte im Webclient (F-WC-16, F-USR-02): Firmentelefonbuch und persönliche
 * Kontakte. Persönliche Kontakte pflegt jede Person selbst; das
 * Firmentelefonbuch pflegen Admin-Rollen und Konten, denen ein
 * Systemadministrator das Recht dazu gegeben hat (users.can_edit_phonebook).
 */
final class ContactBook
{
    public const FIELDS = [
        'first_name' => 64,
        'last_name' => 64,
        'company' => 128,
        'department' => 64,
        'phone_business' => 32,
        'phone_mobile' => 32,
        'phone_other' => 32,
        'email' => 255,
        'notes' => 1024,
    ];

    private const PHONES = ['phone_business', 'phone_mobile', 'phone_other'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Darf Einträge im Firmentelefonbuch anlegen, ändern und löschen: alle
     * Rollen des Admin-Webinterface und Konten mit ausdrücklichem Recht.
     */
    public function canEditCompany(User $user): bool
    {
        if ($user->role->canAccessAdmin()) {
            return true;
        }
        $stmt = $this->pdo->prepare('SELECT can_edit_phonebook FROM users WHERE id = ? AND is_active = 1');
        $stmt->execute([$user->id]);

        return (int) $stmt->fetchColumn() === 1;
    }

    /**
     * @param string $book all|company|personal
     * @return list<array<string, mixed>>
     */
    public function search(
        int $userId,
        string $query = '',
        string $book = 'all',
        int $limit = 500,
        bool $companyEditable = false,
    ): array {
        $where = [];
        $params = [];
        $where[] = match ($book) {
            'company' => 'owner_user_id IS NULL',
            'personal' => 'owner_user_id = ?',
            default => '(owner_user_id IS NULL OR owner_user_id = ?)',
        };
        if ($book !== 'company') {
            $params[] = $userId;
        }
        $query = trim($query);
        if ($query !== '') {
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $digits = (string) preg_replace('/[^0-9+]/', '', $query);
            $cond = "CONCAT_WS(' ', first_name, last_name, company, department, email) LIKE ?";
            $params[] = $like;
            if ($digits !== '') {
                $cond .= ' OR phone_business LIKE ? OR phone_mobile LIKE ? OR phone_other LIKE ?';
                $digitLike = '%' . $digits . '%';
                array_push($params, $digitLike, $digitLike, $digitLike);
            }
            $where[] = "({$cond})";
        }
        $stmt = $this->pdo->prepare(
            'SELECT id, owner_user_id, ' . implode(', ', array_keys(self::FIELDS))
            . ' FROM contacts WHERE ' . implode(' AND ', $where)
            . ' ORDER BY last_name, first_name, company LIMIT ' . max(1, min(2000, $limit)),
        );
        $stmt->execute($params);

        return array_map(static function (array $row) use ($companyEditable): array {
            $row['id'] = (int) $row['id'];
            $row['personal'] = $row['owner_user_id'] !== null;
            $row['editable'] = $row['personal'] || $companyEditable;
            unset($row['owner_user_id']);
            $row['name'] = trim($row['first_name'] . ' ' . $row['last_name']) ?: (string) $row['company'];

            return $row;
        }, $stmt->fetchAll());
    }

    /**
     * Legt einen Kontakt an oder ändert ihn: einen persönlichen Kontakt von
     * $userId oder, mit $company, einen Eintrag im Firmentelefonbuch. Ob das
     * Konto das Firmentelefonbuch ändern darf, prüft der Aufrufer
     * ({@see canEditCompany()}).
     *
     * @param array<string, string> $input
     */
    public function save(int $userId, ?int $id, array $input, bool $company = false): int
    {
        $values = [];
        foreach (self::FIELDS as $field => $max) {
            $value = trim((string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', (string) ($input[$field] ?? '')));
            if (in_array($field, self::PHONES, true)) {
                $value = (string) preg_replace('/[\s\/()-]/', '', $value);
                if ($value !== '' && preg_match('/^\+?[0-9*#]{2,32}$/', $value) !== 1) {
                    throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $value]));
                }
            }
            if ($field === 'email' && $value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException(t('Ungültige E-Mail-Adresse.'));
            }
            $values[$field] = mb_substr($value, 0, $max);
        }
        if ($values['first_name'] === '' && $values['last_name'] === '' && $values['company'] === '') {
            throw new InvalidArgumentException(t('Bitte einen Namen oder eine Firma angeben.'));
        }
        if ($values['phone_business'] === '' && $values['phone_mobile'] === '' && $values['phone_other'] === '') {
            throw new InvalidArgumentException(t('Bitte mindestens eine Rufnummer angeben.'));
        }

        $owner = $company ? null : $userId;
        if ($id === null) {
            $columns = array_keys($values);
            $this->pdo->prepare(
                'INSERT INTO contacts (owner_user_id, ' . implode(', ', $columns) . ') VALUES (?'
                . str_repeat(', ?', count($columns)) . ')',
            )->execute([$owner, ...array_values($values)]);

            return (int) $this->pdo->lastInsertId();
        }

        $this->assertWritable($userId, $id, $company);
        $set = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($values)));
        $this->pdo->prepare("UPDATE contacts SET {$set} WHERE id = ? AND " . self::ownerCondition($company))
            ->execute([...array_values($values), $id, ...($company ? [] : [$userId])]);

        return $id;
    }

    /**
     * Löscht einen eigenen Kontakt oder, mit $mayEditCompany, auch einen
     * Eintrag im Firmentelefonbuch. Gibt zurück, ob es ein Firmeneintrag war.
     */
    public function delete(int $userId, int $id, bool $mayEditCompany = false): bool
    {
        $company = $mayEditCompany && $this->isCompany($id);
        $this->assertWritable($userId, $id, $company);
        $this->pdo->prepare('DELETE FROM contacts WHERE id = ? AND ' . self::ownerCondition($company))
            ->execute([$id, ...($company ? [] : [$userId])]);

        return $company;
    }

    /** Gehört der Kontakt zum Firmentelefonbuch? */
    public function isCompany(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM contacts WHERE id = ? AND owner_user_id IS NULL');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    private static function ownerCondition(bool $company): string
    {
        return $company ? 'owner_user_id IS NULL' : 'owner_user_id = ?';
    }

    private function assertWritable(int $userId, int $id, bool $company): void
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM contacts WHERE id = ? AND ' . self::ownerCondition($company));
        $stmt->execute([$id, ...($company ? [] : [$userId])]);
        if ($stmt->fetchColumn() === false) {
            throw new InvalidArgumentException(t('Nur eigene Kontakte können geändert werden.'));
        }
    }
}
