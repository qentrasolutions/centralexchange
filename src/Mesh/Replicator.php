<?php

declare(strict_types=1);

namespace Cenx\Mesh;

use Cenx\Settings\SettingsRepository;
use Cenx\Telephony\FeatureCodes;
use InvalidArgumentException;
use PDO;

/**
 * Abgleich gemeinsamer Stammdaten zwischen Knoten (M-KNO-07), ohne
 * Datenbank-Cluster: Jeder Knoten behält seine eigene Datenbank und merkt sich
 * je Datensatz Version (Zeitpunkt in Mikrosekunden) und Ursprungsknoten.
 *
 *  - scan(): erkennt lokale Änderungen, egal über welche Seite sie gemacht
 *    wurden, indem er die Daten mit dem zuletzt bekannten Stand vergleicht.
 *  - digest(): Prüfsumme über alle Versionen; ist sie beim Nachbarn anders,
 *    holt sich der Knoten mit pull die neueren Datensätze (newerThan/apply).
 *  - Jüngste Änderung je Datensatz gewinnt. Wurde ein Datensatz auf beiden
 *    Seiten während einer Trennung geändert, gewinnt der jüngere und der
 *    Konflikt landet im Ereignisprotokoll.
 *
 * Datensätze: Firmentelefonbuch (contacts), Funktionscodes (feature_codes,
 * als ein Datensatz, weil die Codes nur zusammen gültig sind) und die
 * Sperrliste (blocklist). Gruppen, Nebenstellen und Trunks bleiben je Knoten,
 * weil sie an die eigenen Nebenstellen und Leitungen gebunden sind.
 */
final class Replicator
{
    private const CONTACT_FIELDS = [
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

    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly string $self,
    ) {
    }

    /** Aktuelle Zeit als Version (Mikrosekunden seit 1970, UTC). */
    public static function now(): int
    {
        return (int) floor(microtime(true) * 1_000_000);
    }

    /**
     * Lokale Änderungen erkennen und versionieren.
     *
     * @return int Anzahl geänderter Datensätze
     */
    public function scan(string $dataset, ?int $now = null): int
    {
        $current = $this->current($dataset);
        $known = $this->records($dataset);
        // Erster Abgleich: der vorhandene Stand bekommt Version 0, damit echte Änderungen
        // anderer Knoten immer gewinnen und gleiche Daten nichts auslösen
        $version = $known === [] ? 0 : ($now ?? self::now());
        $changed = 0;
        foreach ($current as $key => $data) {
            $hash = self::hash($data);
            $record = $known[$key] ?? null;
            if ($record !== null && $record['hash'] === $hash && $record['deleted'] === 0) {
                continue;
            }
            $this->store($dataset, (string) $key, $version, $this->self, $hash, false);
            $changed++;
        }
        foreach ($known as $key => $record) {
            if ($record['deleted'] === 0 && !array_key_exists($key, $current)) {
                $this->store($dataset, (string) $key, $now ?? self::now(), $this->self, '', true);
                $changed++;
            }
        }

        return $changed;
    }

    public function digest(string $dataset): string
    {
        $lines = [];
        foreach ($this->records($dataset) as $key => $record) {
            $lines[] = $key . ':' . $record['version'] . ':' . $record['origin'] . ':' . $record['deleted'];
        }

        return hash('sha256', implode("\n", $lines));
    }

    /**
     * @return array<string, array{0: int, 1: string}> Schlüssel => [Version, Ursprung]
     */
    public function versions(string $dataset): array
    {
        $out = [];
        foreach ($this->records($dataset) as $key => $record) {
            $out[(string) $key] = [$record['version'], $record['origin']];
        }

        return $out;
    }

    /**
     * Datensätze, die beim Anfragenden fehlen oder älter sind.
     *
     * @param array<string, mixed> $theirs Schlüssel => [Version, Ursprung]
     * @return list<array{key: string, version: int, origin: string, deleted: bool, data: array<string, mixed>|null}>
     */
    public function newerThan(string $dataset, array $theirs): array
    {
        $current = $this->current($dataset);
        $out = [];
        foreach ($this->records($dataset) as $key => $record) {
            $key = (string) $key;
            $their = $theirs[$key] ?? null;
            if (is_array($their) && !self::newer([$record['version'], $record['origin']], $their)) {
                continue;
            }
            $deleted = $record['deleted'] === 1 || !array_key_exists($key, $current);
            $out[] = [
                'key' => $key,
                'version' => $record['version'],
                'origin' => $record['origin'],
                'deleted' => $deleted,
                'data' => $deleted ? null : $current[$key],
            ];
        }

        return $out;
    }

    /**
     * Neuere Datensätze eines Nachbarn übernehmen.
     *
     * @param list<mixed> $records
     * @param int $since Version, bis zu der der Nachbar unseren Stand kannte (letzter Abgleich)
     * @return array{applied: int, conflicts: list<string>}
     */
    public function apply(string $dataset, array $records, int $since = 0): array
    {
        $known = $this->records($dataset);
        $applied = 0;
        $conflicts = [];
        foreach ($records as $record) {
            if (
                !is_array($record) || !is_string($record['key'] ?? null) || !is_int($record['version'] ?? null)
                || !is_string($record['origin'] ?? null) || !MeshSettings::validNodeId($record['origin'])
                || strlen($record['key']) > 64 || $record['key'] === ''
            ) {
                continue;
            }
            $key = $record['key'];
            $local = $known[$key] ?? null;
            if (
                $local !== null && !self::newer([$record['version'], $record['origin']], [
                $local['version'],
                $local['origin'],
                ])
            ) {
                continue;
            }
            $deleted = ($record['deleted'] ?? false) === true || !is_array($record['data'] ?? null);
            if (
                $local !== null && $local['deleted'] === ($deleted ? 1 : 0)
                && ($deleted || $local['hash'] === self::hash($record['data']))
            ) {
                // Gleicher Inhalt, nur andere Version (z. B. beim ersten Abgleich): Version übernehmen
                $this->store($dataset, $key, $record['version'], $record['origin'], $local['hash'], $deleted);
                continue;
            }
            try {
                $hash = $deleted ? '' : self::hash($this->write($dataset, $key, $record['data']));
                if ($deleted) {
                    $this->remove($dataset, $key);
                }
            } catch (InvalidArgumentException) {
                continue;
            }
            if (
                $local !== null && $local['origin'] === $this->self && $local['version'] > $since
                && $local['hash'] !== $hash
            ) {
                $conflicts[] = $dataset . '/' . $key;
            }
            $this->store($dataset, $key, $record['version'], $record['origin'], $hash, $deleted);
            $applied++;
        }

        return ['applied' => $applied, 'conflicts' => $conflicts];
    }

    /**
     * @param array{0: mixed, 1: mixed} $a
     * @param mixed $b
     */
    public static function newer(array $a, mixed $b): bool
    {
        if (!is_array($b) || count($b) < 2) {
            return true;
        }

        return [(int) $a[0], (string) $a[1]] > [(int) $b[0], (string) $b[1]];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function hash(array $data): string
    {
        ksort($data);

        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    // ---------------------------------------------------------------- Daten

    /**
     * @return array<string, array<string, mixed>> Schlüssel => Inhalt
     */
    private function current(string $dataset): array
    {
        return match ($dataset) {
            'contacts' => $this->contacts(),
            'feature_codes' => ['codes' => FeatureCodes::fromSettings($this->settings->all())->all()],
            'blocklist' => $this->blocklist(),
            default => throw new InvalidArgumentException('Unbekannter Datensatz ' . $dataset),
        };
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function contacts(): array
    {
        $this->pdo->exec('UPDATE contacts SET mesh_uuid = UUID() WHERE mesh_uuid IS NULL AND owner_user_id IS NULL');
        $out = [];
        $rows = $this->pdo->query(
            'SELECT mesh_uuid, ' . implode(', ', array_keys(self::CONTACT_FIELDS))
                . ' FROM contacts WHERE owner_user_id IS NULL ORDER BY mesh_uuid',
        )->fetchAll();
        foreach ($rows as $row) {
            $key = (string) $row['mesh_uuid'];
            unset($row['mesh_uuid']);
            $out[$key] = array_map('strval', $row);
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function blocklist(): array
    {
        $out = [];
        $rows = $this->pdo->query('SELECT number, direction, description FROM blocked_numbers ORDER BY number');
        foreach ($rows as $row) {
            $out[(string) $row['number']] = [
                'direction' => (string) $row['direction'],
                'description' => (string) $row['description'],
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed> wie gespeichert
     */
    private function write(string $dataset, string $key, array $data): array
    {
        switch ($dataset) {
            case 'contacts':
                if (!preg_match('/^[0-9a-f-]{36}$/', $key)) {
                    throw new InvalidArgumentException('Ungültige Kennung');
                }
                $clean = [];
                foreach (self::CONTACT_FIELDS as $field => $max) {
                    $value = is_scalar($data[$field] ?? null) ? (string) $data[$field] : '';
                    $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
                    $clean[$field] = mb_substr($value, 0, $max);
                }
                $stmt = $this->pdo->prepare('SELECT id FROM contacts WHERE mesh_uuid = ? AND owner_user_id IS NULL');
                $stmt->execute([$key]);
                $id = $stmt->fetchColumn();
                $fields = array_keys($clean);
                if ($id !== false) {
                    $set = implode(', ', array_map(static fn (string $f): string => "{$f} = ?", $fields));
                    $this->pdo->prepare("UPDATE contacts SET {$set} WHERE id = ?")
                        ->execute([...array_values($clean), (int) $id]);
                } else {
                    $this->pdo->prepare(
                        'INSERT INTO contacts (mesh_uuid, ' . implode(', ', $fields) . ') VALUES (?'
                            . str_repeat(', ?', count($fields)) . ')',
                    )->execute([$key, ...array_values($clean)]);
                }

                return $clean;
            case 'feature_codes':
                $codes = FeatureCodes::fromInput(array_map(
                    static fn (mixed $v): string => is_scalar($v) ? (string) $v : '',
                    $data,
                ));
                foreach ($codes->toSettings() as $name => $value) {
                    $this->settings->set($name, $value);
                }

                return $codes->all();
            case 'blocklist':
                if (!preg_match('/^\+?[0-9*#]{1,32}$/', $key)) {
                    throw new InvalidArgumentException('Ungültige Nummer');
                }
                $direction = in_array($data['direction'] ?? '', ['inbound', 'outbound', 'both'], true)
                    ? (string) $data['direction'] : 'both';
                $description = is_scalar($data['description'] ?? null) ? (string) $data['description'] : '';
                $description = mb_substr($description, 0, 128);
                $this->pdo->prepare(
                    'INSERT INTO blocked_numbers (number, direction, description) VALUES (?, ?, ?)'
                        . ' ON DUPLICATE KEY UPDATE direction = VALUES(direction), description = VALUES(description)',
                )->execute([$key, $direction, $description]);

                return ['direction' => $direction, 'description' => $description];
        }
        throw new InvalidArgumentException('Unbekannter Datensatz');
    }

    private function remove(string $dataset, string $key): void
    {
        match ($dataset) {
            'contacts' => $this->pdo->prepare('DELETE FROM contacts WHERE mesh_uuid = ? AND owner_user_id IS NULL')
                ->execute([$key]),
            'blocklist' => $this->pdo->prepare('DELETE FROM blocked_numbers WHERE number = ?')->execute([$key]),
            default => null, // Funktionscodes werden nie gelöscht
        };
    }

    /**
     * @return array<string, array{version: int, origin: string, hash: string, deleted: int}>
     */
    private function records(string $dataset): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT record_key, version, origin, hash, deleted FROM mesh_records WHERE dataset = ? ORDER BY record_key',
        );
        $stmt->execute([$dataset]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['record_key']] = [
                'version' => (int) $row['version'],
                'origin' => (string) $row['origin'],
                'hash' => (string) $row['hash'],
                'deleted' => (int) $row['deleted'],
            ];
        }

        return $out;
    }

    private function store(
        string $dataset,
        string $key,
        int $version,
        string $origin,
        string $hash,
        bool $deleted,
    ): void {
        $this->pdo->prepare(
            'INSERT INTO mesh_records (dataset, record_key, version, origin, hash, deleted) VALUES (?, ?, ?, ?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE version = VALUES(version), origin = VALUES(origin), hash = VALUES(hash),'
                . ' deleted = VALUES(deleted)',
        )->execute([$dataset, $key, $version, $origin, $hash, $deleted ? 1 : 0]);
    }
}
