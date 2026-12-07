<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use Tx9\Auth\UserProfile;
use Tx9\Pbx\PbxEngine;
use PDO;

/**
 * Team-Ansicht (F-WC-11): alle aktiven Nebenstellen mit Konto, Abteilung,
 * Gruppen, Profilbild, selbst gesetztem Status und Live-Zustand der Geräte.
 *
 * Der Live-Zustand wird für alle Webclients gemeinsam höchstens einmal je
 * CACHE_SECONDS bei Asterisk abgefragt, damit viele offene Clients nicht
 * jeweils eine eigene AMI-Verbindung öffnen.
 */
final class Team
{
    public const CACHE_SECONDS = 1.5;

    public function __construct(
        private readonly PDO $pdo,
        private readonly PbxEngine $engine,
        private readonly string $cacheFile,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function members(int $viewerId): array
    {
        $rows = $this->pdo->query(
            'SELECT x.id, x.number, x.display_name AS extension_name, x.do_not_disturb,'
            . ' u.id AS user_id, u.username, u.display_name, u.email, u.role, u.first_name, u.last_name, u.company,'
            . ' u.department, u.position, u.location, u.phone_business, u.phone_mobile, u.avatar_hash,'
            . ' p.status, p.message, p.until_at'
            . ' FROM extensions x'
            . ' LEFT JOIN users u ON u.id = x.user_id AND u.is_active = 1'
            . ' LEFT JOIN user_presence p ON p.user_id = u.id'
            . ' WHERE x.enabled = 1 ORDER BY x.number',
        )->fetchAll();

        $groups = [];
        foreach (
            $this->pdo->query(
                'SELECT m.extension_id, g.name FROM extension_group_members m'
                . ' JOIN extension_groups g ON g.id = m.group_id ORDER BY g.name',
            )->fetchAll() as $g
        ) {
            $groups[(int) $g['extension_id']][] = (string) $g['name'];
        }

        $stmt = $this->pdo->prepare('SELECT extension_id FROM user_favorites WHERE user_id = ?');
        $stmt->execute([$viewerId]);
        $favorites = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

        $live = $this->liveStates();
        $members = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $number = (string) $row['number'];
            $profile = $row['user_id'] === null ? null : UserProfile::fromRow(
                ['id' => $row['user_id'], 'extension_number' => $number] + $row,
            );
            $status = PresenceStatus::tryFrom((string) ($row['status'] ?? '')) ?? PresenceStatus::Available;
            if ((int) $row['do_not_disturb'] === 1) {
                $status = PresenceStatus::DoNotDisturb;
            }
            $members[] = [
                'id' => $id,
                'number' => $number,
                'name' => $profile?->name() ?? (string) $row['extension_name'],
                'user_id' => $profile?->id,
                'department' => $profile?->fields['department'] ?? '',
                'position' => $profile?->fields['position'] ?? '',
                'location' => $profile?->fields['location'] ?? '',
                'mobile' => $profile?->fields['phone_mobile'] ?? '',
                'email' => $profile?->email ?? '',
                'groups' => $groups[$id] ?? [],
                'avatar_url' => $profile?->avatarUrl('/app/avatar'),
                'status' => $status->value,
                'status_label' => $status->label(),
                'message' => (string) ($row['message'] ?? ''),
                'live' => $live[$number] ?? 'unknown',
                'favorite' => isset($favorites[$id]),
                'is_me' => $profile?->id === $viewerId,
            ];
        }

        return $members;
    }

    public function setFavorite(int $userId, int $extensionId, bool $favorite): void
    {
        if ($favorite) {
            $this->pdo->prepare('INSERT IGNORE INTO user_favorites (user_id, extension_id) VALUES (?, ?)')
                ->execute([$userId, $extensionId]);
        } else {
            $this->pdo->prepare('DELETE FROM user_favorites WHERE user_id = ? AND extension_id = ?')
                ->execute([$userId, $extensionId]);
        }
    }

    /**
     * @return array<string, string> Nebenstelle => idle|inuse|ringing|busy|onhold|unavailable
     */
    public function liveStates(): array
    {
        return $this->cached($this->cacheFile, fn (): array => $this->engine->extensionStates());
    }

    /**
     * Geparkte Anrufe mit Namen des Parkplatzes, gemeinsam zwischengespeichert wie die Zustände.
     *
     * @return list<array<string, mixed>>
     */
    public function parked(): array
    {
        $calls = $this->cached(
            (string) preg_replace('/\.json$/', '', $this->cacheFile) . '-parked.json',
            fn (): array => $this->engine->parkedCalls(),
        );
        if ($calls === []) {
            return [];
        }
        $lots = [];
        foreach ($this->pdo->query('SELECT id, name FROM parking_lots')->fetchAll() as $row) {
            $lots['tx9-lot-' . (int) $row['id']] = (string) $row['name'];
        }
        $out = [];
        foreach ($calls as $call) {
            if (!isset($lots[$call['lot'] ?? ''])) {
                continue;
            }
            $out[] = [
                'space' => (string) $call['space'],
                'lot' => $lots[$call['lot']],
                'number' => (string) $call['number'],
                'name' => (string) $call['name'],
                'duration' => (int) $call['duration'],
                'timeout' => (int) $call['timeout'],
            ];
        }

        return $out;
    }

    /**
     * Laufende Notrufe, die diese Nebenstelle sehen soll (Ausgehende Regeln >
     * Notrufnummern > Meldung im Webclient), mit Name der Notrufnummer und
     * des Anrufers.
     *
     * @return list<array{number: string, label: string, who: string, extension: string, duration: int, id: string}>
     */
    public function emergencyCalls(int $extensionId): array
    {
        $calls = $this->cached(
            (string) preg_replace('/\.json$/', '', $this->cacheFile) . '-emergency.json',
            fn (): array => $this->engine->emergencyCalls(),
        );
        if ($calls === []) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT e.number, e.name FROM emergency_numbers e'
                . ' JOIN emergency_number_notify n ON n.emergency_number_id = e.id'
                . ' WHERE n.extension_id = ? AND e.notify = 1',
            );
            $stmt->execute([$extensionId]);
            $watched = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (\PDOException) {
            return [];
        }
        $out = [];
        foreach ($calls as $call) {
            $number = (string) ($call['number'] ?? '');
            if (!isset($watched[$number])) {
                continue;
            }
            $extension = (string) ($call['extension'] ?? '');
            $who = $extension !== '' ? $extension : (string) ($call['caller'] ?? '');
            if ($extension !== '') {
                $stmt = $this->pdo->prepare('SELECT display_name FROM extensions WHERE number = ?');
                $stmt->execute([$extension]);
                $name = $stmt->fetchColumn();
                if (is_string($name) && $name !== '') {
                    $who = $name . ' (' . $extension . ')';
                }
            }
            $out[] = [
                'number' => $number,
                'label' => (string) $watched[$number],
                'who' => $who !== '' ? $who : t('unbekannt'),
                'extension' => $extension,
                'duration' => (int) ($call['duration'] ?? 0),
                'id' => (string) ($call['uniqueid'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @param callable(): array<mixed> $load
     * @return array<mixed>
     */
    private function cached(string $file, callable $load): array
    {
        $cached = @file_get_contents($file);
        if (is_string($cached)) {
            $data = json_decode($cached, true);
            $fresh = is_array($data) && is_float($data['at'] ?? null)
                && microtime(true) - $data['at'] < self::CACHE_SECONDS;
            if ($fresh) {
                return is_array($data['states'] ?? null) ? $data['states'] : [];
            }
        }

        $states = $load();
        $dir = dirname($file);
        if (is_dir($dir) || @mkdir($dir, 0770, true)) {
            $tmp = $file . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, json_encode(['at' => microtime(true), 'states' => $states])) !== false) {
                @rename($tmp, $file);
            }
        }

        return $states;
    }
}
