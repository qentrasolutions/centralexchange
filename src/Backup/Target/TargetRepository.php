<?php

declare(strict_types=1);

namespace Tx9\Backup\Target;

use Tx9\Backup\Retention;
use Tx9\Backup\SecretField;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Speicherziele in der Tabelle backup_targets.
 */
final class TargetRepository
{
    /** @var \Closure(string, int, string, string): string */
    private readonly \Closure $hostKeyScanner;

    /**
     * @param list<string> $directoryRoots erlaubte Wurzeln für Verzeichnis-Ziele
     * @param (\Closure(string, int, string, string): string)|null $hostKeyScanner für Tests
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly SecretField $secrets,
        private readonly string $tempDir,
        private readonly array $directoryRoots = DirectoryTarget::ALLOWED_ROOTS,
        ?\Closure $hostKeyScanner = null,
    ) {
        $this->hostKeyScanner = $hostKeyScanner ?? SftpTarget::scanHostKeys(...);
    }


    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_map(
            $this->hydrate(...),
            $this->pdo->query('SELECT * FROM backup_targets ORDER BY name')->fetchAll(),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function enabled(): array
    {
        return array_values(array_filter($this->all(), static fn (array $t): bool => $t['enabled']));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM backup_targets WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Prüft und normalisiert die Formulareingaben. Leere Geheimnisfelder
     * übernehmen beim Bearbeiten den gespeicherten Wert.
     *
     * @param array<string, string> $input
     * @param array<string, mixed>|null $existing
     * @return array{name: string, type: string, enabled: bool, keep_count: int, keep_daily: int,
     *     keep_weekly: int, keep_monthly: int, config: array<string, string>}
     */
    public function validate(array $input, ?array $existing = null): array
    {
        $type = $existing['type'] ?? ($input['type'] ?? '');
        if (!TargetTypes::exists($type)) {
            throw new InvalidArgumentException(t('Bitte einen Zieltyp wählen.'));
        }
        $name = trim($input['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 64) {
            throw new InvalidArgumentException(t('Bitte einen Namen mit höchstens 64 Zeichen angeben.'));
        }
        $keep = (int) ($input['keep_count'] ?? 14);
        if ($keep < 1 || $keep > 1000) {
            throw new InvalidArgumentException(t('Aufbewahrung: zwischen 1 und 1000 Sicherungen.'));
        }
        $rules = [];
        foreach (
            ['keep_daily' => Retention::MAX_DAILY, 'keep_weekly' => Retention::MAX_WEEKLY,
            'keep_monthly' => Retention::MAX_MONTHLY] as $field => $max
        ) {
            $value = trim((string) ($input[$field] ?? '0'));
            $value = $value === '' ? '0' : $value;
            if (!ctype_digit($value) || (int) $value > $max) {
                throw new InvalidArgumentException(
                    t('Aufbewahrung je Tag, Woche und Monat: 0 (aus) bis {max}.', ['max' => $max]),
                );
            }
            $rules[$field] = (int) $value;
        }

        $config = [];
        foreach (TargetTypes::all()[$type]['fields'] as $field => $spec) {
            $value = trim($input[$field] ?? '');
            if ($spec['kind'] === 'internal') {
                $config[$field] = (string) ($existing['config'][$field] ?? '');
                continue;
            }
            if ($spec['kind'] === 'checkbox') {
                $value = ($input[$field] ?? '') === '1' ? '1' : '0';
            } elseif ($spec['kind'] === 'secret') {
                $value = $input[$field] ?? '';
                if ($value === '' && $existing !== null) {
                    $value = (string) ($existing['config'][$field] ?? '');
                }
            } elseif ($value === '' && isset($spec['default'])) {
                $value = $spec['default'];
            }
            if (($spec['required'] ?? false) && $value === '') {
                throw new InvalidArgumentException(t('Feld „{label}“ fehlt.', ['label' => $spec['label']]));
            }
            if ($spec['kind'] === 'number' && $value !== '' && !ctype_digit($value)) {
                throw new InvalidArgumentException(
                    t('Feld „{label}“ muss eine Zahl sein.', ['label' => $spec['label']]),
                );
            }
            $config[$field] = $value;
        }

        // Baut das Ziel einmal auf: prüft Hostnamen, Pfade und URLs.
        $this->build($type, $config);

        if ($type === 'sftp') {
            $old = $existing['config'] ?? [];
            $changed = ($old['host'] ?? null) !== $config['host'] || ($old['port'] ?? null) !== $config['port']
                || ($old['host_key'] ?? null) !== $config['host_key'];
            if ($changed || $config['known_hosts'] === '') {
                try {
                    $config['known_hosts'] = ($this->hostKeyScanner)(
                        $config['host'],
                        (int) $config['port'],
                        $config['host_key'],
                        $this->tempDir,
                    );
                } catch (RuntimeException $e) {
                    throw new InvalidArgumentException($e->getMessage(), 0, $e);
                }
            }
        }

        return [
            'name' => $name,
            'type' => $type,
            'enabled' => ($input['enabled'] ?? '') === '1',
            'keep_count' => $keep,
            'keep_daily' => $rules['keep_daily'],
            'keep_weekly' => $rules['keep_weekly'],
            'keep_monthly' => $rules['keep_monthly'],
            'config' => $config,
        ];
    }

    /**
     * Aufbewahrungsregeln eines Ziels.
     *
     * @param array<string, mixed> $target
     */
    public static function retention(array $target): Retention
    {
        return new Retention(
            (int) ($target['keep_count'] ?? 14),
            (int) ($target['keep_daily'] ?? 0),
            (int) ($target['keep_weekly'] ?? 0),
            (int) ($target['keep_monthly'] ?? 0),
        );
    }

    /**
     * @param array{name: string, type: string, enabled: bool, keep_count: int, config: array<string, string>} $data
     */
    public function save(array $data, ?int $id = null): int
    {
        $stored = [];
        foreach (TargetTypes::all()[$data['type']]['fields'] as $field => $spec) {
            $value = $data['config'][$field] ?? '';
            $stored[$field] = $spec['kind'] === 'secret' ? $this->secrets->seal($value) : $value;
        }
        $json = json_encode($stored, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            if ($id === null) {
                $this->pdo->prepare(
                    'INSERT INTO backup_targets (name, type, enabled, config, keep_count, keep_daily, keep_weekly,'
                    . ' keep_monthly) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                )->execute([
                    $data['name'], $data['type'], (int) $data['enabled'], $json, $data['keep_count'],
                    $data['keep_daily'] ?? 0, $data['keep_weekly'] ?? 0, $data['keep_monthly'] ?? 0,
                ]);

                return (int) $this->pdo->lastInsertId();
            }
            $this->pdo->prepare(
                'UPDATE backup_targets SET name = ?, enabled = ?, config = ?, keep_count = ?, keep_daily = ?,'
                . ' keep_weekly = ?, keep_monthly = ? WHERE id = ?',
            )->execute([
                $data['name'], (int) $data['enabled'], $json, $data['keep_count'],
                $data['keep_daily'] ?? 0, $data['keep_weekly'] ?? 0, $data['keep_monthly'] ?? 0, $id,
            ]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new InvalidArgumentException(t('Ein Ziel mit diesem Namen gibt es schon.'));
            }
            throw $e;
        }

        return $id;
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM backup_targets WHERE id = ?')->execute([$id]);
    }

    public function recordResult(int $id, bool $ok, string $message): void
    {
        $this->pdo->prepare(
            'UPDATE backup_targets SET last_status = ?, last_message = ?, last_run_at = ? WHERE id = ?',
        )->execute([$ok ? 'ok' : 'error', mb_substr($message, 0, 1024), gmdate('Y-m-d H:i:s'), $id]);
    }

    /**
     * @param array<string, mixed> $target Zeile aus all()/find()
     */
    public function connect(array $target): BackupTarget
    {
        return $this->build((string) $target['type'], $target['config']);
    }

    /**
     * @param array<string, string> $c
     */
    public function build(string $type, array $c): BackupTarget
    {
        return match ($type) {
            's3' => new S3Target(
                $c['endpoint'] ?? '',
                $c['region'] ?? '',
                $c['bucket'] ?? '',
                $c['prefix'] ?? '',
                $c['access_key'] ?? '',
                $c['secret_key'] ?? '',
                ($c['path_style'] ?? '1') === '1',
            ),
            'webdav' => new WebDavTarget(
                $c['url'] ?? '',
                $c['username'] ?? '',
                $c['password'] ?? '',
                ($c['verify_tls'] ?? '1') === '1',
            ),
            'sftp' => new SftpTarget(
                $c['host'] ?? '',
                (int) ($c['port'] ?? 22),
                $c['username'] ?? '',
                $c['password'] ?? '',
                $c['path'] ?? '',
                $c['known_hosts'] ?? '',
                $this->tempDir,
            ),
            'smb' => new SmbTarget(
                $c['server'] ?? '',
                $c['share'] ?? '',
                $c['directory'] ?? '',
                $c['username'] ?? '',
                $c['password'] ?? '',
                $c['domain'] ?? '',
                $this->tempDir,
            ),
            'directory' => new DirectoryTarget($c['path'] ?? '', $this->directoryRoots),
            default => throw new RuntimeException(t('Unbekannter Zieltyp.')),
        };
    }

    /**
     * Kurzbeschreibung für die Liste, ohne Geheimnisse.
     *
     * @param array<string, mixed> $target
     */
    public static function describe(array $target): string
    {
        $c = $target['config'];

        return match ($target['type']) {
            's3' => rtrim((string) $c['endpoint'], '/') . '/' . $c['bucket']
                . ($c['prefix'] !== '' ? '/' . $c['prefix'] : ''),
            'webdav' => (string) $c['url'],
            'sftp' => 'sftp://' . ($c['username'] !== '' ? $c['username'] . '@' : '')
                . $c['host'] . ':' . $c['port'] . $c['path'],
            'smb' => '\\\\' . $c['server'] . '\\' . $c['share']
                . ($c['directory'] !== '' ? '\\' . str_replace('/', '\\', (string) $c['directory']) : ''),
            'directory' => (string) $c['path'],
            default => '',
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $stored = json_decode((string) $row['config'], true) ?: [];
        $config = [];
        $fields = TargetTypes::all()[$row['type']]['fields'] ?? [];
        foreach ($fields as $field => $spec) {
            $value = (string) ($stored[$field] ?? '');
            try {
                $config[$field] = $spec['kind'] === 'secret' ? $this->secrets->open($value) : $value;
            } catch (RuntimeException | \InvalidArgumentException) {
                $config[$field] = ''; // mit anderem app_key verschlüsselt: neu eingeben
            }
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'type' => (string) $row['type'],
            'enabled' => (bool) $row['enabled'],
            'keep_count' => (int) $row['keep_count'],
            'keep_daily' => (int) ($row['keep_daily'] ?? 0),
            'keep_weekly' => (int) ($row['keep_weekly'] ?? 0),
            'keep_monthly' => (int) ($row['keep_monthly'] ?? 0),
            'config' => $config,
            'last_status' => $row['last_status'],
            'last_message' => $row['last_message'],
            'last_run_at' => $row['last_run_at'],
        ];
    }
}
