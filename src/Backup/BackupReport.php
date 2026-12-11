<?php

declare(strict_types=1);

namespace Tx9\Backup;

use JsonException;

/**
 * Bericht zu einer Wiederherstellung oder Prüfung: was die Sicherung enthält,
 * welche Prüfungen bestanden wurden, welcher Bereich eingespielt, übersprungen
 * oder nicht enthalten war, Zeilen je Tabelle (erwartet/vorhanden) und Hinweise.
 *
 * Er entsteht im Backup-Dienst (deutsch, wie dessen Protokoll), wird als JSON
 * am Auftrag gespeichert und im Webinterface unter /backup/report angezeigt.
 */
final class BackupReport
{
    public const RESTORE = 'restore';
    public const VERIFY = 'verify';

    /** Bereiche einer Sicherung in fester Reihenfolge */
    public const AREAS = ['database', 'cdr', 'voicemail', 'recordings', 'fax', 'config'];

    public const RESTORED = 'restored';
    public const CONTAINED = 'contained';
    public const SKIPPED = 'skipped';
    public const MISSING = 'missing';
    public const KEPT = 'kept';
    public const FAILED = 'failed';

    /** @var array<string, array{ok: bool, detail: string}> */
    private array $checks = [];
    /** @var array<string, array{status: string, detail: string, expected: ?int, actual: ?int, bytes: ?int}> */
    private array $areas = [];
    /** @var array<string, array{expected: ?int, actual: ?int}> */
    private array $tables = [];
    /** @var list<string> */
    private array $warnings = [];
    /** @var list<string> */
    private array $notes = [];
    /** @var array<string, mixed> */
    private array $backup = [];
    private ?string $safetyArchive = null;
    private ?string $error = null;
    private float $started;
    private ?float $duration = null;

    public function __construct(
        public readonly string $kind,
        public readonly string $archive,
        public readonly bool $encrypted,
    ) {
        $this->started = microtime(true);
    }

    public function check(string $key, bool $ok, string $detail = ''): void
    {
        $this->checks[$key] = ['ok' => $ok, 'detail' => $detail];
    }

    public function area(
        string $key,
        string $status,
        string $detail = '',
        ?int $expected = null,
        ?int $actual = null,
        ?int $bytes = null,
    ): void {
        $this->areas[$key] = [
            'status' => $status,
            'detail' => $detail,
            'expected' => $expected,
            'actual' => $actual,
            'bytes' => $bytes,
        ];
    }

    public function table(string $name, ?int $expected, ?int $actual): void
    {
        $this->tables[$name] = ['expected' => $expected, 'actual' => $actual];
    }

    public function warn(string $text): void
    {
        $this->warnings[] = $text;
    }

    public function note(string $text): void
    {
        $this->notes[] = $text;
    }

    /**
     * Angaben aus dem Manifest der Sicherung.
     *
     * @param array<string, mixed> $manifest
     */
    public function describeBackup(array $manifest): void
    {
        $versions = is_array($manifest['schema_versions'] ?? null) ? $manifest['schema_versions'] : [];
        $this->backup = [
            'created_at' => (string) ($manifest['created_at'] ?? ''),
            'hostname' => (string) ($manifest['hostname'] ?? ''),
            'software_version' => (string) ($manifest['software_version'] ?? ''),
            'schema' => (string) (end($versions) ?: ''),
            'format_version' => (int) ($manifest['format_version'] ?? 0),
        ];
    }

    public function setSafetyArchive(string $name): void
    {
        $this->safetyArchive = $name;
    }

    public function fail(string $message): void
    {
        $this->error = $message;
        $this->finish();
    }

    public function finish(): void
    {
        $this->duration ??= round(microtime(true) - $this->started, 1);
    }

    public function ok(): bool
    {
        if ($this->error !== null) {
            return false;
        }
        foreach ($this->checks as $check) {
            if (!$check['ok']) {
                return false;
            }
        }
        foreach ($this->areas as $area) {
            if ($area['status'] === self::FAILED) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    /** @return array<string, array{status: string, detail: string, expected: ?int, actual: ?int, bytes: ?int}> */
    public function areas(): array
    {
        $ordered = [];
        foreach (self::AREAS as $key) {
            if (isset($this->areas[$key])) {
                $ordered[$key] = $this->areas[$key];
            }
        }

        return $ordered + $this->areas;
    }

    /** @return array<string, array{ok: bool, detail: string}> */
    public function checks(): array
    {
        return $this->checks;
    }

    /** @return array<string, array{expected: ?int, actual: ?int}> */
    public function tables(): array
    {
        return $this->tables;
    }

    /**
     * Tabellen, deren Zeilenzahl nach dem Einspielen nicht der Sicherung entspricht.
     *
     * @return array<string, array{expected: ?int, actual: ?int}>
     */
    public function tableMismatches(): array
    {
        return array_filter(
            $this->tables,
            static fn (array $t): bool => $t['expected'] !== null && $t['actual'] !== null
                && $t['expected'] !== $t['actual'],
        );
    }

    /** @return array<string, mixed> */
    public function backup(): array
    {
        return $this->backup;
    }

    public function safetyArchive(): ?string
    {
        return $this->safetyArchive;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function duration(): ?float
    {
        return $this->duration;
    }

    /**
     * Kurzfassung für die Spalte "Ergebnis" und das Protokoll.
     */
    public function summary(): string
    {
        $labels = [
            'database' => 'Datenbank', 'cdr' => 'Anrufliste', 'voicemail' => 'Voicemails',
            'recordings' => 'Aufzeichnungen', 'fax' => 'Faxe', 'config' => 'Konfiguration',
        ];
        $lines = [];
        if ($this->safetyArchive !== null) {
            $lines[] = "Sicherheitskopie des vorherigen Stands: {$this->safetyArchive}.";
        }
        $status = $this->kind === self::VERIFY ? self::CONTAINED : self::RESTORED;
        $done = [];
        foreach ($this->areas() as $key => $area) {
            if ($area['status'] === $status) {
                $unit = match ($key) {
                    'database' => ' Tabellen',
                    'cdr' => ' Anrufe',
                    default => ' Dateien',
                };
                $done[] = ($labels[$key] ?? $key) . ($area['actual'] !== null ? " ({$area['actual']}{$unit})" : '');
            }
        }
        if ($done !== []) {
            $lines[] = ($this->kind === self::VERIFY ? 'Enthalten: ' : 'Eingespielt: ') . implode(', ', $done) . '.';
        }
        if ($this->kind === self::VERIFY && $this->error === null) {
            $lines[] = $this->ok() ? 'Prüfung bestanden: Sicherung lässt sich einspielen.' : 'Prüfung NICHT bestanden.';
        }
        if ($this->warnings !== []) {
            $lines[] = count($this->warnings) . ' Hinweis(e), siehe Bericht.';
        }

        return implode("\n", $lines);
    }

    /**
     * Ganzer Bericht als Text für die Kommandozeile.
     */
    public function toText(): string
    {
        $labels = [
            'decrypt' => 'Entschlüsseln', 'structure' => 'Aufbau', 'format' => 'Format',
            'checksum' => 'Prüfsumme', 'complete' => 'Vollständig',
            'database' => 'Datenbank', 'cdr' => 'Anrufliste', 'voicemail' => 'Voicemails',
            'recordings' => 'Aufzeichnungen', 'fax' => 'Faxe', 'config' => 'Konfiguration',
        ];
        $status = [
            self::RESTORED => 'eingespielt', self::CONTAINED => 'enthalten', self::SKIPPED => 'nicht gewählt',
            self::MISSING => 'nicht in der Sicherung', self::KEPT => 'beibehalten', self::FAILED => 'FEHLER',
        ];
        $out = ($this->kind === self::VERIFY ? 'Prüfbericht ' : 'Wiederherstellungsbericht ') . $this->archive . "\n";
        if (($this->backup['created_at'] ?? '') !== '') {
            $out .= 'Gesichert: ' . $this->backup['created_at'] . ' auf ' . ($this->backup['hostname'] ?? '?') . "\n";
        }
        foreach ($this->checks as $key => $check) {
            $out .= sprintf(
                "  [%s] %s%s\n",
                $check['ok'] ? 'ok' : '!!',
                $labels[$key] ?? $key,
                $check['detail'] !== '' ? ': ' . $check['detail'] : '',
            );
        }
        foreach ($this->areas() as $key => $area) {
            $out .= sprintf(
                "  %-15s %-22s %s\n",
                $labels[$key] ?? $key,
                $status[$area['status']] ?? $area['status'],
                $area['detail'],
            );
        }
        foreach ($this->warnings as $warning) {
            $out .= '  Hinweis: ' . $warning . "\n";
        }
        foreach ($this->notes as $note) {
            $out .= '  ' . $note . "\n";
        }
        if ($this->error !== null) {
            $out .= 'FEHLER: ' . $this->error . "\n";
        } else {
            $out .= $this->ok() ? "Ergebnis: in Ordnung\n" : "Ergebnis: NICHT in Ordnung\n";
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $this->finish();

        return [
            'kind' => $this->kind,
            'archive' => $this->archive,
            'encrypted' => $this->encrypted,
            'ok' => $this->ok(),
            'error' => $this->error,
            'backup' => $this->backup,
            'checks' => $this->checks,
            'areas' => $this->areas(),
            'tables' => $this->tables,
            'warnings' => $this->warnings,
            'notes' => $this->notes,
            'safety_archive' => $this->safetyArchive,
            'duration_s' => $this->duration,
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function fromJson(?string $json): ?self
    {
        if ($json === null || $json === '') {
            return null;
        }
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($data) || !in_array($data['kind'] ?? null, [self::RESTORE, self::VERIFY], true)) {
            return null;
        }
        $report = new self(
            (string) $data['kind'],
            (string) ($data['archive'] ?? ''),
            (bool) ($data['encrypted'] ?? false),
        );
        $report->backup = is_array($data['backup'] ?? null) ? $data['backup'] : [];
        foreach ((array) ($data['checks'] ?? []) as $key => $check) {
            $report->check((string) $key, (bool) ($check['ok'] ?? false), (string) ($check['detail'] ?? ''));
        }
        foreach ((array) ($data['areas'] ?? []) as $key => $area) {
            $report->area(
                (string) $key,
                (string) ($area['status'] ?? ''),
                (string) ($area['detail'] ?? ''),
                self::intOrNull($area['expected'] ?? null),
                self::intOrNull($area['actual'] ?? null),
                self::intOrNull($area['bytes'] ?? null),
            );
        }
        foreach ((array) ($data['tables'] ?? []) as $name => $table) {
            $report->table(
                (string) $name,
                self::intOrNull($table['expected'] ?? null),
                self::intOrNull($table['actual'] ?? null),
            );
        }
        $report->warnings = array_values(array_map('strval', (array) ($data['warnings'] ?? [])));
        $report->notes = array_values(array_map('strval', (array) ($data['notes'] ?? [])));
        $report->safetyArchive = isset($data['safety_archive']) ? (string) $data['safety_archive'] : null;
        $report->error = isset($data['error']) ? (string) $data['error'] : null;
        $report->duration = isset($data['duration_s']) ? (float) $data['duration_s'] : null;

        return $report;
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
