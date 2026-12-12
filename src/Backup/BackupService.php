<?php

declare(strict_types=1);

namespace Tx9\Backup;

use Tx9\Database\Migrator;
use Tx9\Installer\InstallState;
use Tx9\Security\SecretBox;
use Tx9\Settings\SettingsRepository;
use DateTimeImmutable;
use JsonException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Erstellt und spielt vollständige Sicherungen der Anlage ein (F-ADM-05).
 *
 * Ein Archiv (tar.gz, optional mit Passphrase verschlüsselt) enthält:
 *   manifest.json   Version, Zeitpunkt, Inhalt, Prüfsumme der Datenbank
 *   database.sql    alle Tabellen (Benutzer, Nebenstellen, Trunks, Einstellungen, CDR …)
 *   secrets.json    app_key, damit zweite Faktoren auf einem neuen Server gültig bleiben
 *   asterisk/       /etc/asterisk zur Ansicht (wird nicht zurückgespielt, siehe restore())
 *   tx9/            /etc/tx9 (Zertifikat, Systemhelfer) zur Ansicht
 *   voicemail/      Voicemails und Ansagen der Mailboxen
 *   monitor/, recording/  Gesprächsaufzeichnungen
 *   fax/            Faxarchiv (empfangene und gesendete Faxe als PDF)
 *
 * Das Manifest zählt je Bereich Dateien und Bytes (files), damit Prüfung und
 * Wiederherstellung im Bericht zeigen können, ob alles angekommen ist.
 */
final class BackupService
{
    public const FORMAT = 'tx9-backup';
    /** Kennung im Manifest von Sicherungen vor der Umbenennung (CENX) */
    public const LEGACY_FORMAT = 'cenx-backup';
    /** 2: Faxarchiv (fax/) und Dateizählung im Manifest */
    public const FORMAT_VERSION = 2;

    /** Tabellen, die nicht gesichert und beim Einspielen nicht überschrieben werden. */
    public const LOCAL_TABLES = ['backup_jobs'];

    private const RECORDING_DIRS = ['monitor', 'recording'];

    /** Bereiche, die sich einzeln einspielen lassen */
    public const RESTORE_PARTS = ['database', 'voicemail', 'recordings', 'fax'];

    /** @var \Closure(): void|null */
    private ?\Closure $applyAsterisk;

    /**
     * @param callable(): void|null $applyAsterisk erzeugt die Asterisk-Dateien neu und lädt neu
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly BackupPaths $paths,
        private readonly BackupSettings $settings,
        private readonly string $appKey,
        private readonly string $migrationsDir,
        ?callable $applyAsterisk = null,
        private readonly ArchiveCipher $cipher = new ArchiveCipher(),
    ) {
        $this->applyAsterisk = $applyAsterisk === null ? null : \Closure::fromCallable($applyAsterisk);
    }

    /**
     * @return array{name: string, size: int, encrypted: bool,
     *     files: array<string, array{files: int, bytes: int, messages: int}>}
     */
    public function create(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $this->ensureDirectories();
        $staging = $this->makeTempDir('staging');

        try {
            $counts = (new DatabaseDump($this->pdo))->dump(
                $staging . '/database.sql',
                self::LOCAL_TABLES,
                $this->settings->includeCdr() ? [] : ['cdr'],
            );

            $members = [];
            $sources = [];
            if (is_dir($this->paths->asteriskEtc)) {
                $members['config'] = basename($this->paths->asteriskEtc);
                $sources[] = [dirname($this->paths->asteriskEtc), $members['config']];
            }
            foreach ($this->paths->extraDirs as $dir) {
                if (is_dir($dir) && $dir !== $this->paths->asteriskEtc) {
                    $members['system'][] = basename($dir);
                    $sources[] = [dirname($dir), basename($dir)];
                }
            }
            if ($this->settings->includeVoicemail() && is_dir($this->paths->spool . '/voicemail')) {
                $members['voicemail'] = 'voicemail';
                $sources[] = [$this->paths->spool, 'voicemail'];
            }
            if ($this->settings->includeRecordings()) {
                foreach (self::RECORDING_DIRS as $dir) {
                    if (is_dir($this->paths->spool . '/' . $dir)) {
                        $members['recordings'][] = $dir;
                        $sources[] = [$this->paths->spool, $dir];
                    }
                }
            }
            if ($this->settings->includeFax() && $this->paths->faxArchive !== '' && is_dir($this->paths->faxArchive)) {
                // Unter festem Namen fax/ ablegen, egal wo das Archiv liegt (tar folgt dem Verweis).
                $members['fax'] = 'fax';
                if (!@symlink(rtrim($this->paths->faxArchive, '/'), $staging . '/fax')) {
                    throw new RuntimeException('Faxarchiv kann nicht gesichert werden.');
                }
                $sources[] = [$staging, 'fax'];
            }

            $files = [];
            if (isset($members['voicemail'])) {
                $files['voicemail'] = self::stats($this->paths->spool . '/voicemail');
            }
            if (isset($members['recordings'])) {
                $files['recordings'] = self::sumStats(array_map(
                    fn (string $dir): string => $this->paths->spool . '/' . $dir,
                    $members['recordings'],
                ));
            }
            if (isset($members['fax'])) {
                $files['fax'] = self::stats($this->paths->faxArchive);
            }

            $settings = new SettingsRepository($this->pdo);
            $manifest = [
                'format' => self::FORMAT,
                'format_version' => self::FORMAT_VERSION,
                'created_at' => $now->format(DATE_ATOM),
                'hostname' => gethostname() ?: '',
                'software_version' => $settings->get('software_version'),
                'schema_versions' => $this->pdo->query('SELECT version FROM schema_migrations ORDER BY version')
                    ->fetchAll(PDO::FETCH_COLUMN),
                'database_sha256' => hash_file('sha256', $staging . '/database.sql'),
                'table_rows' => $counts,
                'cdr_included' => $this->settings->includeCdr(),
                'members' => $members,
                'files' => $files,
            ];
            $this->writeJson($staging . '/manifest.json', $manifest);
            $this->writeJson($staging . '/secrets.json', ['app_key' => $this->appKey]);

            $passphrase = $this->settings->hasPassphrase() ? $this->settings->passphrase() : '';
            $name = $this->freeName($now, $passphrase !== '');
            $tarball = $staging . '/archive.tar.gz';
            $command = [
                // --dereference: Verknüpfungen (z. B. Zertifikate) als Dateien sichern; das Einspielen
                // lehnt Archive mit Verknüpfungen ab.
                'tar', '--create', '--gzip', '--dereference', '--file', $tarball, '--warning=no-file-changed',
                '-C', $staging, 'manifest.json', 'secrets.json', 'database.sql',
            ];
            foreach ($sources as [$dir, $member]) {
                array_push($command, '-C', $dir, $member);
            }
            // Exit-Code 1: eine Datei hat sich beim Lesen geändert (z. B. neue Voicemail) – unkritisch.
            Process::mustRun($command, [0, 1]);

            $target = $this->paths->archive($name);
            if ($passphrase !== '') {
                $this->cipher->encrypt($tarball, $target . '.part', $passphrase);
            } else {
                Process::mustRun(['mv', $tarball, $target . '.part']);
            }
            if (!rename($target . '.part', $target)) {
                throw new RuntimeException('Archiv konnte nicht abgelegt werden.');
            }
            $this->protect($target);
        } finally {
            $this->removeTree($staging);
        }

        $this->pruneLocal();

        return [
            'name' => $name,
            'size' => (int) filesize($target),
            'encrypted' => $passphrase !== '',
            'files' => $files,
        ];
    }

    /**
     * Prüft eine Sicherung, ohne etwas zu verändern: entschlüsseln, Aufbau,
     * Format, Prüfsumme der Datenbank, Vollständigkeit der Datenbankdatei und
     * Anzahl der Dateien je Bereich gegenüber dem Manifest.
     */
    public function verify(string $archive, string $passphrase = '', ?BackupReport $report = null): BackupReport
    {
        $report ??= new BackupReport(BackupReport::VERIFY, basename($archive), ArchiveCipher::isEncrypted($archive));
        [$work, $extract, $manifest] = $this->open($archive, $passphrase, $report);

        try {
            $counts = is_array($manifest['table_rows'] ?? null) ? $manifest['table_rows'] : [];
            $rows = array_sum(array_map('intval', $counts));
            $report->area(
                'database',
                BackupReport::CONTAINED,
                count($counts) . ' Tabellen, ' . $rows . ' Zeilen',
                count($counts),
                count($counts),
                (int) filesize($extract . '/database.sql'),
            );
            foreach ($counts as $table => $count) {
                $report->table((string) $table, (int) $count, null);
            }
            $cdrRows = isset($counts['cdr']) ? (int) $counts['cdr'] : null;
            $this->reportCdr($report, $manifest, BackupReport::CONTAINED, $cdrRows);

            $members = is_array($manifest['members'] ?? null) ? $manifest['members'] : [];
            $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
            foreach ($this->fileAreas($members) as $area => $dirs) {
                if ($dirs === []) {
                    $report->area($area, BackupReport::MISSING, self::missingText($area, false));
                    continue;
                }
                $found = self::sumStats(array_map(static fn (string $d): string => $extract . '/' . $d, $dirs));
                $expected = isset($files[$area]['files']) ? (int) $files[$area]['files'] : null;
                $report->area(
                    $area,
                    BackupReport::CONTAINED,
                    self::statsText($area, $found),
                    $expected,
                    $found['files'],
                    $found['bytes'],
                );
                if ($expected !== null && $expected !== $found['files']) {
                    $report->warn(sprintf(
                        '%s: %d Dateien erwartet, %d im Archiv (Dateien haben sich beim Sichern geändert?).',
                        self::areaLabel($area),
                        $expected,
                        $found['files'],
                    ));
                }
            }
            $report->area('config', BackupReport::CONTAINED, 'Asterisk-Konfiguration und /etc/tx9 zur Ansicht');
            $this->compareWithServer($report, $manifest);
        } finally {
            $this->removeTree($work);
        }
        $report->finish();

        return $report;
    }

    /**
     * Spielt eine Sicherung ein: Datenbank, Voicemails, Aufzeichnungen, Faxe,
     * auf Wunsch nur einzelne Bereiche ($parts). Die Asterisk-Dateien werden
     * danach aus der Datenbank neu erzeugt; die Grundkonfiguration in
     * /etc/asterisk bleibt die dieses Servers, weil sie dessen Zugangsdaten
     * (AMI, ODBC) enthält.
     *
     * @param array<string, bool>|null $parts Bereiche aus RESTORE_PARTS; null = alle
     */
    public function restore(
        string $archive,
        string $passphrase = '',
        ?InstallState $install = null,
        ?array $parts = null,
        ?BackupReport $report = null,
    ): BackupReport {
        if (!is_file($archive)) {
            throw new RuntimeException('Archiv nicht gefunden: ' . basename($archive));
        }
        $parts = self::normalizeParts($parts);
        if (!in_array(true, $parts, true)) {
            throw new RuntimeException('Keinen Bereich zum Einspielen gewählt.');
        }
        $report ??= new BackupReport(BackupReport::RESTORE, basename($archive), ArchiveCipher::isEncrypted($archive));
        [$work, $extract, $manifest] = $this->open($archive, $passphrase, $report);

        try {
            $secrets = is_file($extract . '/secrets.json') ? $this->readJson($extract . '/secrets.json') : [];
            $counts = is_array($manifest['table_rows'] ?? null) ? $manifest['table_rows'] : [];

            // Ab hier wird verändert.
            if ($parts['database']) {
                (new DatabaseDump($this->pdo))->restore($extract . '/database.sql', self::LOCAL_TABLES);
                $ran = (new Migrator($this->pdo, $this->migrationsDir))->migrate();
                $report->note('Datenbank eingespielt (Sicherung vom ' . ($manifest['created_at'] ?? '?') . ').');
                if ($ran !== []) {
                    $report->note('Datenbankschema aktualisiert: ' . implode(', ', $ran) . '.');
                }

                $oldKey = (string) ($secrets['app_key'] ?? '');
                if ($oldKey !== '' && $oldKey !== $this->appKey) {
                    $rotation = new KeyRotation($this->pdo, new SecretBox($oldKey), new SecretBox($this->appKey));
                    foreach ($rotation->rotate() as $line) {
                        $report->note($line);
                    }
                }

                $rows = 0;
                foreach ($counts as $table => $expected) {
                    $actual = $this->countRows((string) $table);
                    $report->table((string) $table, (int) $expected, $actual);
                    $rows += (int) $actual;
                }
                $report->area(
                    'database',
                    BackupReport::RESTORED,
                    count($counts) . ' Tabellen, ' . $rows . ' Zeilen' . ($ran !== [] ? ', Schema aktualisiert' : ''),
                    count($counts),
                    count($counts),
                );
                foreach ($report->tableMismatches() as $table => $t) {
                    $report->warn("Tabelle {$table}: {$t['expected']} Zeilen gesichert, {$t['actual']} vorhanden.");
                }
                $this->reportCdr($report, $manifest, BackupReport::RESTORED, $this->countRows('cdr'));
            } else {
                $report->area(
                    'database',
                    BackupReport::SKIPPED,
                    'nicht gewählt: Benutzer, Nebenstellen und Einstellungen bleiben unverändert',
                );
                $report->area('cdr', BackupReport::SKIPPED, 'nicht gewählt: Anrufliste bleibt unverändert');
            }

            $members = is_array($manifest['members'] ?? null) ? $manifest['members'] : [];
            $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
            foreach ($this->fileAreas($members) as $area => $dirs) {
                if (!$parts[$area]) {
                    $report->area($area, BackupReport::SKIPPED, 'nicht gewählt: vorhandene Dateien bleiben');
                    continue;
                }
                if ($dirs === []) {
                    $report->area($area, BackupReport::MISSING, self::missingText($area, true));
                    continue;
                }
                $targets = [];
                foreach ($dirs as $dir) {
                    if (!is_dir($extract . '/' . $dir)) {
                        continue;
                    }
                    $target = $this->areaTarget($area, $dir);
                    $owner = $area === 'fax' ? $this->paths->webGroup : $this->paths->asteriskUser;
                    $this->replaceTree($extract . '/' . $dir, $target, $owner);
                    if ($area === 'recordings') {
                        $this->adoptLegacyRecordings($target);
                    }
                    $targets[] = $target;
                }
                $found = self::sumStats($targets);
                $expected = isset($files[$area]['files']) ? (int) $files[$area]['files'] : null;
                $report->area(
                    $area,
                    BackupReport::RESTORED,
                    self::statsText($area, $found),
                    $expected,
                    $found['files'],
                    $found['bytes'],
                );
                $report->note(self::areaLabel($area) . ' eingespielt.');
                if ($expected !== null && $expected !== $found['files']) {
                    $report->warn(sprintf(
                        '%s: %d Dateien gesichert, %d eingespielt.',
                        self::areaLabel($area),
                        $expected,
                        $found['files'],
                    ));
                }
            }
            $report->area(
                'config',
                BackupReport::KEPT,
                'Grundkonfiguration dieses Servers bleibt; die Asterisk-Dateien entstehen neu aus der Datenbank',
            );
            $this->compareWithServer($report, $manifest);
            if ($parts['database'] || $parts['fax']) {
                $this->checkFaxFiles($report);
            }
        } finally {
            $this->removeTree($work);
        }

        if ($parts['database'] && $this->applyAsterisk !== null) {
            try {
                ($this->applyAsterisk)();
                $report->note('Asterisk-Konfiguration neu erzeugt und geladen.');
            } catch (Throwable $e) {
                $report->warn('Asterisk-Konfiguration konnte nicht übernommen werden: ' . $e->getMessage());
            }
        }

        if ($parts['database'] && $install !== null && $install->isPending()) {
            $install->complete();
            $report->note('Web-Installer abgeschlossen (Anlage aus Sicherung übernommen).');
        }
        $report->finish();

        return $report;
    }

    /**
     * @param array<string, mixed>|null $parts
     * @return array<string, bool>
     */
    public static function normalizeParts(?array $parts): array
    {
        $normalized = [];
        foreach (self::RESTORE_PARTS as $part) {
            $normalized[$part] = $parts === null || (bool) ($parts[$part] ?? false);
        }

        return $normalized;
    }

    /**
     * Entschlüsselt, prüft und entpackt ein Archiv in ein Arbeitsverzeichnis.
     * Jede Prüfung landet im Bericht; schlägt eine fehl, wird das
     * Arbeitsverzeichnis entfernt und eine Ausnahme geworfen.
     *
     * @return array{0: string, 1: string, 2: array<string, mixed>} Arbeitsverzeichnis, Entpackt, Manifest
     */
    private function open(string $archive, string $passphrase, BackupReport $report): array
    {
        if (!is_file($archive)) {
            throw new RuntimeException('Archiv nicht gefunden: ' . basename($archive));
        }
        $this->ensureDirectories();
        $work = $this->makeTempDir($report->kind);

        try {
            $tarball = $archive;
            if (ArchiveCipher::isEncrypted($archive)) {
                if ($passphrase === '') {
                    $report->check('decrypt', false, 'Passphrase fehlt');
                    throw new RuntimeException('Das Archiv ist verschlüsselt: Passphrase angeben.');
                }
                $tarball = $work . '/archive.tar.gz';
                try {
                    $this->cipher->decrypt($archive, $tarball, $passphrase);
                } catch (RuntimeException $e) {
                    $report->check('decrypt', false, $e->getMessage());
                    throw $e;
                }
                $report->check('decrypt', true, 'XChaCha20-Poly1305, jeder Block authentisiert');
            }

            try {
                $this->assertSafeArchive($tarball);
            } catch (RuntimeException $e) {
                $report->check('structure', false, $e->getMessage());
                throw $e;
            }
            $report->check('structure', true, 'nur Dateien und Verzeichnisse, keine Pfade außerhalb');

            $extract = $work . '/files';
            mkdir($extract, 0700);
            Process::mustRun([
                'tar', '--extract', '--gzip', '--file', $tarball, '-C', $extract,
                '--no-same-owner', '--no-overwrite-dir',
            ]);
            if ($tarball !== $archive) {
                @unlink($tarball);
            }

            $manifest = $this->readJson($extract . '/manifest.json');
            $format = $manifest['format'] ?? '';
            $knownFormat = $format === self::FORMAT || $format === self::LEGACY_FORMAT;
            if (!$knownFormat || !is_int($manifest['format_version'] ?? null)) {
                $report->check('format', false, 'kein TX9-Manifest');
                throw new RuntimeException('Das Archiv ist keine TX9-Sicherung.');
            }
            if ($manifest['format_version'] > self::FORMAT_VERSION) {
                $report->check(
                    'format',
                    false,
                    'Format ' . $manifest['format_version'] . ', unterstützt bis ' . self::FORMAT_VERSION,
                );
                throw new RuntimeException(
                    'Die Sicherung stammt von einer neueren TX9-Version. Bitte zuerst aktualisieren.',
                );
            }
            $report->describeBackup($manifest);
            $report->check('format', true, 'TX9-Sicherung, Format ' . $manifest['format_version']);

            $dump = $extract . '/database.sql';
            $expected = (string) ($manifest['database_sha256'] ?? '');
            if (!is_file($dump) || !hash_equals($expected, (string) hash_file('sha256', $dump))) {
                $report->check('checksum', false, 'SHA-256 weicht ab');
                throw new RuntimeException('Prüfsumme der Datenbank stimmt nicht: Archiv beschädigt.');
            }
            $report->check('checksum', true, 'SHA-256 ' . substr($expected, 0, 16) . '…');
            if (!self::dumpComplete($dump)) {
                $report->check('complete', false, 'database.sql endet nicht mit der Schlusszeile');
                throw new RuntimeException('database.sql ist unvollständig.');
            }
            $report->check('complete', true, 'Datenbankdatei vollständig');
        } catch (Throwable $e) {
            $this->removeTree($work);
            throw $e;
        }

        return [$work, $extract, $manifest];
    }

    /**
     * Bereiche mit Dateien und ihren Verzeichnissen im Archiv.
     *
     * @param array<string, mixed> $members
     * @return array<string, list<string>>
     */
    private function fileAreas(array $members): array
    {
        return [
            'voicemail' => ($members['voicemail'] ?? null) === 'voicemail' ? ['voicemail'] : [],
            'recordings' => array_values(array_intersect(self::RECORDING_DIRS, (array) ($members['recordings'] ?? []))),
            'fax' => ($members['fax'] ?? null) === 'fax' ? ['fax'] : [],
        ];
    }

    private function areaTarget(string $area, string $dir): string
    {
        return match ($area) {
            'fax' => rtrim($this->paths->faxArchive, '/'),
            default => $this->paths->spool . '/' . $dir,
        };
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function reportCdr(BackupReport $report, array $manifest, string $status, ?int $rows): void
    {
        if (($manifest['cdr_included'] ?? true) === false) {
            $report->area(
                'cdr',
                BackupReport::MISSING,
                $status === BackupReport::RESTORED
                    ? 'nicht in der Sicherung: die Anrufliste ist nach dem Einspielen leer'
                    : 'nicht in der Sicherung (beim Sichern abgewählt)',
            );

            return;
        }
        $report->area('cdr', $status, ($rows ?? 0) . ' Anrufe', null, $rows);
    }

    /**
     * Hinweise, wenn die Sicherung von einem anderen Server oder einer anderen Version stammt.
     *
     * @param array<string, mixed> $manifest
     */
    private function compareWithServer(BackupReport $report, array $manifest): void
    {
        $host = (string) ($manifest['hostname'] ?? '');
        if ($host !== '' && $host !== (gethostname() ?: '')) {
            $report->note("Die Sicherung stammt vom Server „{$host}“.");
        }
        $version = (string) ($manifest['software_version'] ?? '');
        $current = (new SettingsRepository($this->pdo))->get('software_version');
        if ($version !== '' && $current !== '' && $version !== $current) {
            $report->note("Gesichert mit TX9 {$version}, dieser Server hat {$current}.");
        }
        $created = strtotime((string) ($manifest['created_at'] ?? ''));
        if ($created !== false && time() - $created > 30 * 86400) {
            $report->warn('Die Sicherung ist älter als 30 Tage (' . date('d.m.Y', $created) . ').');
        }
    }

    /**
     * Faxe im Faxjournal, deren Datei nach dem Einspielen fehlt.
     */
    private function checkFaxFiles(BackupReport $report): void
    {
        if ($this->paths->faxArchive === '') {
            return;
        }
        try {
            $files = $this->pdo->query("SELECT file FROM fax_jobs WHERE file IS NOT NULL AND file <> ''")
                ->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return;
        }
        $missing = 0;
        foreach ($files as $file) {
            if (!is_file(rtrim($this->paths->faxArchive, '/') . '/' . basename((string) $file))) {
                $missing++;
            }
        }
        if ($missing > 0) {
            $report->warn("Faxjournal: zu {$missing} Fax(en) fehlt die Datei im Faxarchiv.");
        }
    }

    private function countRows(string $table): ?int
    {
        try {
            $sql = 'SELECT COUNT(*) FROM ' . DatabaseDump::quoteIdentifier($table);

            return (int) $this->pdo->query($sql)->fetchColumn();
        } catch (\PDOException) {
            return null;
        }
    }

    private static function dumpComplete(string $file): bool
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return false;
        }
        $size = (int) filesize($file);
        fseek($handle, max(0, $size - 64));
        $tail = (string) fread($handle, 64);
        fclose($handle);

        return str_ends_with(rtrim($tail), '-- Ende');
    }

    /**
     * Dateien, Bytes und (bei Voicemail) Nachrichten unter einem Verzeichnis.
     *
     * @return array{files: int, bytes: int, messages: int}
     */
    public static function stats(string $dir): array
    {
        $stats = ['files' => 0, 'bytes' => 0, 'messages' => 0];
        if (!is_dir($dir)) {
            return $stats;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $dir,
                \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS,
            ),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                continue;
            }
            $stats['files']++;
            $stats['bytes'] += (int) $file->getSize();
            if (preg_match('/^msg\d{4}\.txt$/', $file->getFilename()) === 1) {
                $stats['messages']++;
            }
        }

        return $stats;
    }

    /**
     * @param list<string> $dirs
     * @return array{files: int, bytes: int, messages: int}
     */
    private static function sumStats(array $dirs): array
    {
        $sum = ['files' => 0, 'bytes' => 0, 'messages' => 0];
        foreach ($dirs as $dir) {
            foreach (self::stats($dir) as $key => $value) {
                $sum[$key] += $value;
            }
        }

        return $sum;
    }

    /**
     * @param array{files: int, bytes: int, messages: int} $stats
     */
    private static function statsText(string $area, array $stats): string
    {
        $text = $stats['files'] . ' Dateien, ' . format_bytes($stats['bytes']);

        return $area === 'voicemail' ? $stats['messages'] . ' Nachrichten, ' . $text : $text;
    }

    private static function missingText(string $area, bool $restore): string
    {
        return 'nicht in der Sicherung' . ($restore ? ': vorhandene Dateien bleiben unverändert' : '');
    }

    private static function areaLabel(string $area): string
    {
        return match ($area) {
            'voicemail' => 'Voicemails',
            'recordings' => 'Aufzeichnungen',
            'fax' => 'Faxe',
            default => $area,
        };
    }

    /**
     * Sicherungen und hochgeladene Archive auf diesem Server, neueste zuerst.
     *
     * @return list<array{name: string, size: int, modified: int, encrypted: bool, uploaded: bool}>
     */
    public function localArchives(): array
    {
        $list = [];
        $dir = rtrim($this->paths->archiveDir, '/');
        foreach (array_merge(glob($dir . '/tx9-*') ?: [], glob($dir . '/cenx-*') ?: []) as $path) {
            $name = basename($path);
            if (!ArchiveName::isValid($name) || !is_file($path)) {
                continue;
            }
            $list[] = [
                'name' => $name,
                'size' => (int) filesize($path),
                'modified' => (int) filemtime($path),
                'encrypted' => ArchiveName::isEncrypted($name),
                'uploaded' => !ArchiveName::isBackup($name),
            ];
        }
        usort(
            $list,
            static fn (array $a, array $b): int => $b['modified'] <=> $a['modified'] ?: strcmp($b['name'], $a['name']),
        );

        return $list;
    }

    public function localPath(string $name): ?string
    {
        if (!ArchiveName::isValid($name)) {
            return null;
        }
        $path = $this->paths->archive($name);

        return is_file($path) ? $path : null;
    }

    public function deleteLocal(string $name): bool
    {
        $path = $this->localPath($name);

        return $path !== null && @unlink($path);
    }

    /**
     * @return list<string> gelöschte Sicherungen
     */
    public function pruneLocal(): array
    {
        $names = array_map(static fn (array $a): string => $a['name'], $this->localArchives());
        $expired = $this->settings->localRetention()->expired($names);
        foreach ($expired as $name) {
            @unlink($this->paths->archive($name));
        }

        return $expired;
    }

    /**
     * Prüft vor dem Entpacken: nur normale Dateien und Verzeichnisse, keine
     * absoluten Pfade, kein "..", nur bekannte Einträge auf oberster Ebene.
     */
    public function assertSafeArchive(string $tarball): void
    {
        $verbose = Process::mustRun(['tar', '--list', '--verbose', '--gzip', '--file', $tarball]);
        foreach (explode("\n", trim($verbose)) as $line) {
            if ($line === '') {
                continue;
            }
            if (!in_array($line[0], ['-', 'd'], true) || str_contains($line, ' link to ')) {
                throw new RuntimeException('Archiv enthält Verknüpfungen oder Sonderdateien, Abbruch.');
            }
        }

        $allowedTop = ['manifest.json', 'secrets.json', 'database.sql', 'voicemail', 'fax', ...self::RECORDING_DIRS];
        $allowedTop[] = basename($this->paths->asteriskEtc);
        $allowedTop[] = 'asterisk';
        foreach ($this->paths->extraDirs as $dir) {
            $allowedTop[] = basename($dir);
        }
        $names = Process::mustRun(['tar', '--list', '--gzip', '--file', $tarball]);
        foreach (explode("\n", trim($names)) as $name) {
            if ($name === '') {
                continue;
            }
            $parts = explode('/', $name);
            if ($name[0] === '/' || in_array('..', $parts, true) || !in_array($parts[0], $allowedTop, true)) {
                throw new RuntimeException('Archiv enthält unerwartete Einträge: ' . mb_substr($name, 0, 100));
            }
        }
    }

    /**
     * Neuer Name für ein hochgeladenes Archiv.
     */
    public function uploadName(bool $encrypted, ?DateTimeImmutable $now = null): string
    {
        $now ??= new DateTimeImmutable();
        $suffix = 0;
        do {
            $name = ArchiveName::forUpload($now, $encrypted, $suffix++);
        } while (is_file($this->paths->archive($name)));

        return $name;
    }

    public function ensureDirectories(): void
    {
        foreach ([$this->paths->archiveDir, $this->paths->tempDir()] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException("Verzeichnis {$dir} kann nicht angelegt werden.");
            }
        }
        @chmod($this->paths->tempDir(), 0700);
    }

    /**
     * Archive gehören root, die Gruppe des Webservers darf lesen (Herunterladen).
     */
    private function protect(string $file): void
    {
        @chmod($file, 0640);
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            @chgrp($file, $this->paths->webGroup);
        }
    }

    private function freeName(DateTimeImmutable $now, bool $encrypted): string
    {
        $suffix = 0;
        do {
            $name = ArchiveName::forBackup($now, $encrypted, $suffix++);
        } while (is_file($this->paths->archive($name)));

        return $name;
    }

    private function makeTempDir(string $prefix): string
    {
        $dir = $this->paths->tempDir() . '/' . $prefix . '-' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0700, true)) {
            throw new RuntimeException("Arbeitsverzeichnis {$dir} kann nicht angelegt werden.");
        }

        return $dir;
    }

    /**
     * Sicherungen aus der Zeit vor der Umbenennung enthalten die Aufzeichnungen
     * unter monitor/cenx. Nach dem Einspielen dorthin verschieben, wo TX9 sie
     * sucht (monitor/tx9), und den alten Namen als Verweis stehen lassen.
     */
    private function adoptLegacyRecordings(string $dir): void
    {
        $legacy = $dir . '/cenx';
        $current = $dir . '/tx9';
        if (!is_dir($legacy) || is_link($legacy) || file_exists($current)) {
            return;
        }
        Process::mustRun(['mv', $legacy, $current]);
        @symlink('tx9', $legacy);
    }

    private function replaceTree(string $source, string $target, ?string $owner = null): void
    {
        $owner ??= $this->paths->asteriskUser;
        $old = $target . '.tx9-alt-' . bin2hex(random_bytes(4));
        if (file_exists($target)) {
            Process::mustRun(['mv', $target, $old]);
        }
        try {
            Process::mustRun(['cp', '-a', $source, $target]);
        } catch (RuntimeException $e) {
            if (file_exists($old)) {
                $this->removeTree($target);
                Process::run(['mv', $old, $target]);
            }
            throw $e;
        }
        $this->removeTree($old);
        $isRoot = function_exists('posix_geteuid') && posix_geteuid() === 0;
        if ($isRoot && posix_getpwnam($owner) !== false) {
            Process::mustRun(['chown', '-R', $owner . ':' . $owner, $target]);
        }
    }

    private function removeTree(string $path): void
    {
        if (file_exists($path) || is_link($path)) {
            Process::run(['rm', '-rf', '--one-file-system', $path]);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeJson(string $file, array $data): void
    {
        $flags = JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $json = json_encode($data, $flags);
        file_put_contents($file, $json . "\n");
        chmod($file, 0600);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        if (!is_file($file)) {
            throw new RuntimeException(basename($file) . ' fehlt im Archiv.');
        }
        try {
            $data = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException(basename($file) . ' im Archiv ist beschädigt.');
        }

        return is_array($data) ? $data : [];
    }
}
