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
 */
final class BackupService
{
    public const FORMAT = 'tx9-backup';
    /** Kennung im Manifest von Sicherungen vor der Umbenennung (CENX) */
    public const LEGACY_FORMAT = 'cenx-backup';
    public const FORMAT_VERSION = 1;

    /** Tabellen, die nicht gesichert und beim Einspielen nicht überschrieben werden. */
    public const LOCAL_TABLES = ['backup_jobs'];

    private const RECORDING_DIRS = ['monitor', 'recording'];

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
     * @return array{name: string, size: int, encrypted: bool}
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

        return ['name' => $name, 'size' => (int) filesize($target), 'encrypted' => $passphrase !== ''];
    }

    /**
     * Spielt eine Sicherung ein: Datenbank, Voicemails, Aufzeichnungen. Die
     * Asterisk-Dateien werden danach aus der Datenbank neu erzeugt; die
     * Grundkonfiguration in /etc/asterisk bleibt die dieses Servers, weil sie
     * dessen Zugangsdaten (AMI, ODBC) enthält.
     *
     * @return list<string> Hinweise für den Bericht
     */
    public function restore(string $archive, string $passphrase = '', ?InstallState $install = null): array
    {
        if (!is_file($archive)) {
            throw new RuntimeException('Archiv nicht gefunden: ' . basename($archive));
        }
        $this->ensureDirectories();
        $work = $this->makeTempDir('restore');
        $notes = [];

        try {
            $tarball = $archive;
            if (ArchiveCipher::isEncrypted($archive)) {
                if ($passphrase === '') {
                    throw new RuntimeException('Das Archiv ist verschlüsselt: Passphrase angeben.');
                }
                $tarball = $work . '/archive.tar.gz';
                $this->cipher->decrypt($archive, $tarball, $passphrase);
            }

            $this->assertSafeArchive($tarball);
            $extract = $work . '/files';
            mkdir($extract, 0700);
            Process::mustRun([
                'tar', '--extract', '--gzip', '--file', $tarball, '-C', $extract,
                '--no-same-owner', '--no-overwrite-dir',
            ]);

            $manifest = $this->readJson($extract . '/manifest.json');
            $format = $manifest['format'] ?? '';
            $knownFormat = $format === self::FORMAT || $format === self::LEGACY_FORMAT;
            if (!$knownFormat || !is_int($manifest['format_version'] ?? null)) {
                throw new RuntimeException('Das Archiv ist keine TX9-Sicherung.');
            }
            if ($manifest['format_version'] > self::FORMAT_VERSION) {
                throw new RuntimeException(
                    'Die Sicherung stammt von einer neueren TX9-Version. Bitte zuerst aktualisieren.',
                );
            }
            $dump = $extract . '/database.sql';
            $expected = (string) ($manifest['database_sha256'] ?? '');
            if (!is_file($dump) || !hash_equals($expected, (string) hash_file('sha256', $dump))) {
                throw new RuntimeException('Prüfsumme der Datenbank stimmt nicht: Archiv beschädigt.');
            }
            $secrets = is_file($extract . '/secrets.json') ? $this->readJson($extract . '/secrets.json') : [];

            // Ab hier wird verändert.
            (new DatabaseDump($this->pdo))->restore($extract . '/database.sql', self::LOCAL_TABLES);
            $ran = (new Migrator($this->pdo, $this->migrationsDir))->migrate();
            $notes[] = 'Datenbank eingespielt (Sicherung vom ' . ($manifest['created_at'] ?? '?') . ').';
            if ($ran !== []) {
                $notes[] = 'Datenbankschema aktualisiert: ' . implode(', ', $ran) . '.';
            }

            $oldKey = (string) ($secrets['app_key'] ?? '');
            if ($oldKey !== '' && $oldKey !== $this->appKey) {
                $rotation = new KeyRotation($this->pdo, new SecretBox($oldKey), new SecretBox($this->appKey));
                $notes = [...$notes, ...$rotation->rotate()];
            }

            $members = is_array($manifest['members'] ?? null) ? $manifest['members'] : [];
            if (($members['voicemail'] ?? null) === 'voicemail' && is_dir($extract . '/voicemail')) {
                $this->replaceTree($extract . '/voicemail', $this->paths->spool . '/voicemail');
                $notes[] = 'Voicemails eingespielt.';
            }
            foreach (self::RECORDING_DIRS as $dir) {
                if (in_array($dir, (array) ($members['recordings'] ?? []), true) && is_dir($extract . '/' . $dir)) {
                    $this->replaceTree($extract . '/' . $dir, $this->paths->spool . '/' . $dir);
                    $this->adoptLegacyRecordings($this->paths->spool . '/' . $dir);
                    $notes[] = "Aufzeichnungen ({$dir}) eingespielt.";
                }
            }
        } finally {
            $this->removeTree($work);
        }

        if ($this->applyAsterisk !== null) {
            try {
                ($this->applyAsterisk)();
                $notes[] = 'Asterisk-Konfiguration neu erzeugt und geladen.';
            } catch (Throwable $e) {
                $notes[] = 'Asterisk-Konfiguration konnte nicht übernommen werden: ' . $e->getMessage();
            }
        }

        if ($install !== null && $install->isPending()) {
            $install->complete();
            $notes[] = 'Web-Installer abgeschlossen (Anlage aus Sicherung übernommen).';
        }

        return $notes;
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
        $expired = ArchiveName::expired($names, $this->settings->keepLocal());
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

        $allowedTop = ['manifest.json', 'secrets.json', 'database.sql', 'voicemail', ...self::RECORDING_DIRS];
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

    private function replaceTree(string $source, string $target): void
    {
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
        if ($isRoot && posix_getpwnam($this->paths->asteriskUser) !== false) {
            $owner = $this->paths->asteriskUser . ':' . $this->paths->asteriskUser;
            Process::mustRun(['chown', '-R', $owner, $target]);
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
