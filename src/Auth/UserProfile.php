<?php

declare(strict_types=1);

namespace Cenx\Auth;

use InvalidArgumentException;
use PDO;

/**
 * Profil eines Benutzerkontos: Name, Firmendaten, Bild und zugeordnete
 * Nebenstelle. Für Admin-Webinterface, Benutzer-Webclient und Telefonbuch;
 * enthält nie Passwort oder zweiten Faktor.
 */
final class UserProfile
{
    /** Spalten der Tabelle users mit Firmendaten, in Anzeigereihenfolge */
    public const FIELDS = [
        'first_name',
        'last_name',
        'company',
        'department',
        'position',
        'location',
        'phone_business',
        'phone_mobile',
    ];

    public const AVATAR_SIZE = 256;
    public const AVATAR_MAX_UPLOAD = 5 * 1024 * 1024;
    /** Ohne GD wird das Bild unverändert gespeichert, dann nur bis zu dieser Größe */
    public const AVATAR_MAX_STORED = 512 * 1024;

    /**
     * @param array<string, string> $fields Werte für FIELDS
     */
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $displayName,
        public readonly string $email,
        public readonly Role $role,
        public readonly array $fields,
        public readonly ?string $avatarHash,
        public readonly ?string $extension,
    ) {
    }

    /**
     * Zeile aus users, optional mit extension_number (siehe find/directory).
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $fields = [];
        foreach (self::FIELDS as $field) {
            $fields[$field] = (string) ($row[$field] ?? '');
        }
        $hash = $row['avatar_hash'] ?? null;
        $extension = $row['extension_number'] ?? null;

        return new self(
            (int) $row['id'],
            (string) $row['username'],
            (string) ($row['display_name'] ?? ''),
            (string) ($row['email'] ?? ''),
            Role::from((string) ($row['role'] ?? Role::User->value)),
            $fields,
            $hash === null || $hash === '' ? null : (string) $hash,
            $extension === null || $extension === '' ? null : (string) $extension,
        );
    }

    private const SELECT = 'SELECT u.id, u.username, u.display_name, u.email, u.role, u.first_name, u.last_name,'
        . ' u.company, u.department, u.position, u.location, u.phone_business, u.phone_mobile, u.avatar_hash,'
        . ' (SELECT e.number FROM extensions e WHERE e.user_id = u.id ORDER BY e.number LIMIT 1) AS extension_number'
        . ' FROM users u';

    public static function find(PDO $pdo, int $id): ?self
    {
        $stmt = $pdo->prepare(self::SELECT . ' WHERE u.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : self::fromRow($row);
    }

    /**
     * Alle aktiven Konten, z. B. für das Firmentelefonbuch im Webclient.
     *
     * @return list<self>
     */
    public static function directory(PDO $pdo): array
    {
        $rows = $pdo->query(self::SELECT . ' WHERE u.is_active = 1 ORDER BY u.last_name, u.first_name, u.username');

        return array_map(self::fromRow(...), $rows->fetchAll());
    }

    public function name(): string
    {
        $full = trim($this->fields['first_name'] . ' ' . $this->fields['last_name']);
        if ($full !== '') {
            return $full;
        }

        return $this->displayName !== '' ? $this->displayName : $this->username;
    }

    /**
     * Für JSON-Schnittstellen. $avatarBase ist die Route, die das Bild ausliefert
     * (Admin: /users/avatar, Webclient z. B. /app/avatar).
     *
     * @return array<string, mixed>
     */
    public function toArray(string $avatarBase = '/users/avatar'): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'name' => $this->name(),
            'display_name' => $this->displayName,
            'email' => $this->email,
            'role' => $this->role->value,
            'extension' => $this->extension,
            'avatar_url' => $this->avatarUrl($avatarBase),
        ] + $this->fields;
    }

    public function avatarUrl(string $base = '/users/avatar'): ?string
    {
        return $this->avatarHash === null
            ? null
            : $base . '?id=' . $this->id . '&v=' . substr($this->avatarHash, 0, 12);
    }

    /**
     * @return array{data: string, mime: string, hash: string}|null
     */
    public static function avatar(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT avatar, avatar_mime, avatar_hash FROM users WHERE id = ? AND avatar IS NOT NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'data' => (string) $row['avatar'],
            'mime' => (string) $row['avatar_mime'],
            'hash' => (string) $row['avatar_hash'],
        ];
    }

    /**
     * Prüft ein hochgeladenes Bild und verkleinert es auf ein Quadrat mit
     * AVATAR_SIZE Pixeln (JPEG, ohne Metadaten). Nur JPEG, PNG, GIF und WebP,
     * kein SVG (könnte Skripte enthalten).
     *
     * @return array{data: string, mime: string, hash: string}
     */
    public static function processAvatar(string $path): array
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            throw new InvalidArgumentException(t('Die Datei ist leer.'));
        }
        if ($size > self::AVATAR_MAX_UPLOAD) {
            throw new InvalidArgumentException(t('Das Bild ist zu groß (höchstens 5 MB).'));
        }
        $info = @getimagesize($path);
        $types = [
            IMAGETYPE_JPEG => 'image/jpeg',
            IMAGETYPE_PNG => 'image/png',
            IMAGETYPE_GIF => 'image/gif',
            IMAGETYPE_WEBP => 'image/webp',
        ];
        if ($info === false || !isset($types[$info[2]]) || $info[0] < 16 || $info[1] < 16) {
            throw new InvalidArgumentException(t('Bitte ein Bild im Format JPEG, PNG, GIF oder WebP hochladen.'));
        }
        if ($info[0] * $info[1] > 40_000_000) {
            throw new InvalidArgumentException(t('Das Bild hat zu viele Pixel.'));
        }
        $data = (string) file_get_contents($path);

        if (!function_exists('imagecreatefromstring')) {
            if (strlen($data) > self::AVATAR_MAX_STORED) {
                throw new InvalidArgumentException(
                    t('Das Bild ist zu groß (höchstens 512 KB, zum Verkleinern fehlt PHP-GD auf dem Server).'),
                );
            }

            return ['data' => $data, 'mime' => $types[$info[2]], 'hash' => sha1($data)];
        }

        $source = @imagecreatefromstring($data);
        if ($source === false) {
            throw new InvalidArgumentException(t('Das Bild konnte nicht gelesen werden.'));
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $target = imagecreatetruecolor(self::AVATAR_SIZE, self::AVATAR_SIZE);
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled(
            $target,
            $source,
            0,
            0,
            intdiv($width - $side, 2),
            intdiv($height - $side, 2),
            self::AVATAR_SIZE,
            self::AVATAR_SIZE,
            $side,
            $side,
        );
        ob_start();
        imagejpeg($target, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        return ['data' => $jpeg, 'mime' => 'image/jpeg', 'hash' => sha1($jpeg)];
    }
}
