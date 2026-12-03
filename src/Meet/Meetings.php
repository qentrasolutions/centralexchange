<?php

declare(strict_types=1);

namespace Cenx\Meet;

use InvalidArgumentException;
use PDO;

/**
 * Meeting-Räume, die jemand im Webclient angelegt hat.
 *
 * @phpstan-type Meeting array{id: int, room: string, title: string, owner_user_id: int|null,
 *     guest_code: string, created_at: string, last_used_at: string|null}
 *
 * Der Raumname enthält einen Zufallsteil, damit niemand fremde Räume errät;
 * betreten kann ihn ohnehin nur, wer ein Token von CENX hat.
 */
final class Meetings
{
    public const TITLE_MAX = 120;
    private const ALPHABET = 'abcdefghijkmnpqrstuvwxyz23456789';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return Meeting
     */
    public function create(string $title, int $ownerId): array
    {
        $title = self::title($title);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $room = self::roomName($title);
            $code = self::random(24);
            $stmt = $this->pdo->prepare(
                'INSERT IGNORE INTO meetings (room, title, owner_user_id, guest_code) VALUES (?, ?, ?, ?)',
            );
            $stmt->execute([$room, $title, $ownerId, $code]);
            if ($stmt->rowCount() === 1) {
                return $this->find((int) $this->pdo->lastInsertId()) ?? throw new \RuntimeException('Meeting fehlt');
            }
        }
        throw new \RuntimeException('Kein freier Raumname gefunden.');
    }

    /**
     * Meetings einer Person, neueste zuerst.
     *
     * @return list<Meeting>
     */
    public function forOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM meetings WHERE owner_user_id = ?'
            . ' ORDER BY COALESCE(last_used_at, created_at) DESC, id DESC LIMIT 100',
        );
        $stmt->execute([$ownerId]);

        return array_map(self::row(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @return Meeting|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM meetings WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::row($row) : null;
    }

    /**
     * @return Meeting|null
     */
    public function findByRoom(string $room): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM meetings WHERE room = ?');
        $stmt->execute([strtolower($room)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::row($row) : null;
    }

    /**
     * @return Meeting|null
     */
    public function findByGuestCode(string $code): ?array
    {
        if (!preg_match('/^[a-z0-9]{24}$/', $code)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM meetings WHERE guest_code = ?');
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::row($row) : null;
    }

    public function rename(int $id, string $title): void
    {
        $this->pdo->prepare('UPDATE meetings SET title = ? WHERE id = ?')->execute([self::title($title), $id]);
    }

    /**
     * Neuer Einladungslink; der alte gilt danach nicht mehr.
     */
    public function renewGuestCode(int $id): string
    {
        $code = self::random(24);
        $this->pdo->prepare('UPDATE meetings SET guest_code = ? WHERE id = ?')->execute([$code, $id]);

        return $code;
    }

    public function touch(int $id): void
    {
        $this->pdo->prepare('UPDATE meetings SET last_used_at = NOW() WHERE id = ?')->execute([$id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM meetings WHERE id = ?')->execute([$id]);
    }

    /**
     * Raumname für Jitsi: aus dem Titel abgeleitet, klein, mit Zufallsteil.
     */
    public static function roomName(string $title): string
    {
        $slug = strtolower(strtr($title, [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss',
        ]));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim(substr(trim($slug, '-'), 0, 40), '-');

        return ($slug === '' ? 'meeting' : $slug) . '-' . self::random(10);
    }

    /**
     * Raumname, unter dem das Meeting in Jitsi läuft: nur Kleinbuchstaben und
     * Ziffern. Die Apache-Seite von Jitsi leitet nur solche Pfade an die
     * Jitsi-App weiter (RewriteRule ^/([a-zA-Z0-9]+)$). Mit Bindestrich kam
     * der Raum nie an: Jitsi öffnete einen zufälligen Raum ohne Token und
     * fragte nach Benutzername und Passwort.
     */
    public static function jitsiRoom(string $room): string
    {
        $name = (string) preg_replace('/[^a-z0-9]+/', '', strtolower($room));

        return $name === '' ? 'meeting' : $name;
    }

    public static function title(string $title): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        if ($title === '') {
            throw new InvalidArgumentException(t('Bitte einen Titel für das Meeting eingeben.'));
        }
        if (mb_strlen($title) > self::TITLE_MAX) {
            throw new InvalidArgumentException(t('Der Titel darf höchstens 120 Zeichen lang sein.'));
        }

        return $title;
    }

    private static function random(int $length): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return Meeting
     */
    private static function row(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'room' => (string) $row['room'],
            'title' => (string) $row['title'],
            'owner_user_id' => $row['owner_user_id'] === null ? null : (int) $row['owner_user_id'],
            'guest_code' => (string) $row['guest_code'],
            'created_at' => (string) $row['created_at'],
            'last_used_at' => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
        ];
    }
}
