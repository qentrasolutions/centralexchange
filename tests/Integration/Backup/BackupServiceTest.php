<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration\Backup;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Backup\ArchiveCipher;
use Cenx\Backup\BackupJobs;
use Cenx\Backup\BackupPaths;
use Cenx\Backup\BackupService;
use Cenx\Backup\BackupSettings;
use Cenx\Backup\BackupWorker;
use Cenx\Backup\Process;
use Cenx\Backup\SecretField;
use Cenx\Backup\Target\TargetRepository;
use Cenx\Event\EventLog;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use Cenx\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Sichern und Einspielen gegen eine echte Datenbank und echte Dateien
 * (Asterisk-Verzeichnisse liegen in einem temporären Verzeichnis).
 */
final class BackupServiceTest extends DatabaseTestCase
{
    private const OTHER_KEY = 'ZmVkY2JhOTg3NjU0MzIxMGZlZGNiYTk4NzY1NDMyMTA=';

    private string $root;
    private BackupPaths $paths;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['backup_jobs', 'backup_targets', 'user_recovery_codes'] as $table) {
            $this->pdo()->exec("DELETE FROM {$table}");
        }
        $this->pdo()->exec("UPDATE settings SET value = '' WHERE name IN ('backup_passphrase', 'backup_last_scheduled')");
        $this->pdo()->exec("UPDATE settings SET value = 'off' WHERE name = 'backup_schedule'");
        $this->pdo()->exec("UPDATE settings SET value = '7' WHERE name = 'backup_keep_local'");

        $this->root = sys_get_temp_dir() . '/cenx-backup-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/etc/asterisk/cenx', 0777, true);
        mkdir($this->root . '/etc/cenx/tls', 0777, true);
        mkdir($this->root . '/spool/voicemail/default/100/INBOX', 0777, true);
        mkdir($this->root . '/spool/monitor', 0777, true);
        mkdir($this->root . '/sessions', 0777, true);
        file_put_contents($this->root . '/etc/asterisk/manager.conf', "[general]\n");
        file_put_contents($this->root . '/etc/cenx/tls/fullchain.pem', 'CERT');
        file_put_contents($this->root . '/spool/voicemail/default/100/INBOX/msg0000.wav', 'RIFF-voicemail');
        file_put_contents($this->root . '/spool/monitor/call-1.wav', 'RIFF-recording');

        $this->paths = new BackupPaths(
            $this->root . '/backups',
            $this->root . '/etc/asterisk',
            $this->root . '/spool',
            $this->root . '/sessions',
            'www-data',
            'asterisk',
            $this->root . '/var',
            [$this->root . '/etc/cenx'],
        );
    }

    protected function tearDown(): void
    {
        Process::run(['rm', '-rf', $this->root]);
    }

    public function testFullBackupAndRestoreRoundTrip(): void
    {
        $this->pdo()->exec("INSERT INTO trunks (name, host) VALUES ('Provider A', 'sip.example.at')");
        $this->pdo()->exec(
            'INSERT INTO extensions (number, display_name, sip_username, sip_secret, voicemail_pin)'
            . " VALUES ('100', 'Empfang\nZeile 2 ''zitiert''', 'e100', 'geheim\\\\x', '1234')",
        );
        $this->pdo()->exec("INSERT INTO cdr (calldate, src, dst) VALUES ('2026-11-30 10:00:00', '100', '0664')");

        $service = $this->service(self::APP_KEY);
        $archive = $service->create(new DateTimeImmutable('2026-12-01 02:30:00', new DateTimeZone('UTC')));

        self::assertSame('cenx-backup-20261201-023000.tar.gz', $archive['name']);
        self::assertFalse($archive['encrypted']);
        $listing = Process::mustRun(['tar', '--list', '--gzip', '--file', $this->paths->archive($archive['name'])]);
        foreach (['manifest.json', 'database.sql', 'secrets.json', 'asterisk/manager.conf', 'cenx/tls/fullchain.pem'] as $member) {
            self::assertStringContainsString($member, $listing);
        }
        self::assertStringContainsString('voicemail/default/100/INBOX/msg0000.wav', $listing);
        self::assertStringContainsString('monitor/call-1.wav', $listing);

        // Stand nach der Sicherung verändern
        $this->pdo()->exec('DELETE FROM extensions');
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('200', 'Neu', 'e200', 'x')");
        $this->pdo()->exec('DELETE FROM cdr');
        unlink($this->root . '/spool/voicemail/default/100/INBOX/msg0000.wav');
        file_put_contents($this->root . '/spool/voicemail/default/100/INBOX/msg0001.wav', 'neu');
        $jobId = (new BackupJobs($this->pdo()))->enqueue('restore', 'manual', 'admin', false, $archive['name']);

        $notes = $service->restore($this->paths->archive($archive['name']));

        $row = $this->pdo()->query('SELECT number, display_name, sip_secret, voicemail_pin FROM extensions')->fetchAll();
        self::assertSame([[
            'number' => '100',
            'display_name' => "Empfang\nZeile 2 'zitiert'",
            'sip_secret' => 'geheim\\x',
            'voicemail_pin' => '1234',
        ]], $row);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM cdr')->fetchColumn());
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM trunks')->fetchColumn());
        self::assertFileExists($this->root . '/spool/voicemail/default/100/INBOX/msg0000.wav');
        self::assertFileDoesNotExist($this->root . '/spool/voicemail/default/100/INBOX/msg0001.wav');
        self::assertSame('RIFF-recording', file_get_contents($this->root . '/spool/monitor/call-1.wav'));
        // Verlauf der Aufträge bleibt erhalten
        self::assertNotNull((new BackupJobs($this->pdo()))->find($jobId));
        self::assertStringContainsString('Datenbank eingespielt', implode("\n", $notes));
        self::assertStringContainsString('Voicemails eingespielt', implode("\n", $notes));
        self::assertSame([], glob($this->root . '/spool/*.cenx-alt-*') ?: []);
        self::assertSame([], glob($this->paths->tempDir() . '/*') ?: []);
    }

    public function testCdrCanBeLeftOut(): void
    {
        $this->pdo()->exec("INSERT INTO cdr (calldate, src, dst) VALUES ('2026-11-30 10:00:00', '100', '0664')");
        $this->pdo()->exec("UPDATE settings SET value = '0' WHERE name = 'backup_include_cdr'");
        $service = $this->service(self::APP_KEY);
        $archive = $service->create();
        $this->pdo()->exec("UPDATE settings SET value = '1' WHERE name = 'backup_include_cdr'");

        $service->restore($this->paths->archive($archive['name']));

        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM cdr')->fetchColumn());
    }

    public function testEncryptedBackupMovesToServerWithOtherKey(): void
    {
        // Alter Server: zweiter Faktor, Backup-Passphrase und Zielpasswort mit seinem app_key verschlüsselt
        $oldBox = new SecretBox(self::APP_KEY);
        $oldSecrets = new SecretField($oldBox);
        $userId = (new UserRepository($this->pdo()))
            ->create('anna', 'anna@example.at', 'Anna', 'geheim-123', Role::SystemAdmin);
        $this->pdo()->prepare('UPDATE users SET totp_secret = ?, totp_enabled = 1 WHERE id = ?')
            ->execute([$oldBox->encrypt('JBSWY3DPEHPK3PXP'), $userId]);
        $this->pdo()->prepare('INSERT INTO user_recovery_codes (user_id, code_hash) VALUES (?, ?)')
            ->execute([$userId, $oldBox->mac('abcd-efgh')]);
        (new BackupSettings(new SettingsRepository($this->pdo()), $oldSecrets))->setPassphrase('lange-passphrase-1');
        $targets = new TargetRepository($this->pdo(), $oldSecrets, sys_get_temp_dir());
        $targets->save($targets->validate([
            'type' => 'webdav', 'name' => 'Nextcloud', 'enabled' => '1', 'keep_count' => '5',
            'url' => 'https://cloud.example.at/dav/', 'username' => 'anna', 'password' => 'app-passwort',
        ]));

        $archive = $this->service(self::APP_KEY)->create();
        self::assertTrue($archive['encrypted']);
        self::assertStringEndsWith('.tar.gz.enc', $archive['name']);
        $path = $this->paths->archive($archive['name']);
        self::assertTrue(ArchiveCipher::isEncrypted($path));

        // Neuer Server mit anderem app_key
        $this->pdo()->exec('DELETE FROM users');
        $service = $this->service(self::OTHER_KEY);
        try {
            $service->restore($path, 'falsche-passphrase');
            self::fail('Falsche Passphrase muss abgelehnt werden');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Passphrase falsch', $e->getMessage());
            self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
        }

        $notes = $service->restore($path, 'lange-passphrase-1');

        $newBox = new SecretBox(self::OTHER_KEY);
        $newSecrets = new SecretField($newBox);
        $secret = (string) $this->pdo()->query('SELECT totp_secret FROM users')->fetchColumn();
        self::assertSame('JBSWY3DPEHPK3PXP', $newBox->decrypt($secret));
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM user_recovery_codes')->fetchColumn());
        self::assertSame(
            'lange-passphrase-1',
            (new BackupSettings(new SettingsRepository($this->pdo()), $newSecrets))->passphrase(),
        );
        $target = (new TargetRepository($this->pdo(), $newSecrets, sys_get_temp_dir()))->all()[0];
        self::assertSame('app-passwort', $target['config']['password']);
        self::assertStringContainsString('Wiederherstellungscodes', implode("\n", $notes));
    }

    public function testRejectsArchivesWithLinksOrForeignPaths(): void
    {
        $service = $this->service(self::APP_KEY);
        $service->ensureDirectories();

        $evil = $this->root . '/evil';
        mkdir($evil);
        symlink('/etc', $evil . '/voicemail');
        file_put_contents($evil . '/manifest.json', '{}');
        Process::mustRun(['tar', '-czf', $this->root . '/links.tar.gz', '-C', $evil, 'manifest.json', 'voicemail']);
        Process::mustRun(['tar', '-czPf', $this->root . '/absolute.tar.gz', $evil . '/manifest.json']);
        mkdir($evil . '/other');
        file_put_contents($evil . '/other/x', 'x');
        Process::mustRun(['tar', '-czf', $this->root . '/foreign.tar.gz', '-C', $evil, 'other']);

        foreach (['links', 'absolute', 'foreign'] as $case) {
            try {
                $service->restore($this->root . "/{$case}.tar.gz");
                self::fail("Archiv {$case} hätte abgelehnt werden müssen");
            } catch (RuntimeException $e) {
                self::assertMatchesRegularExpression('/Verknüpfungen|unerwartete/', $e->getMessage(), $case);
            }
        }
        self::assertFileExists($this->root . '/spool/voicemail/default/100/INBOX/msg0000.wav');
    }

    public function testRejectsDatabaseDumpWithWrongChecksum(): void
    {
        $service = $this->service(self::APP_KEY);
        $archive = $service->create();
        $work = $this->root . '/tamper';
        mkdir($work);
        Process::mustRun(['tar', '-xzf', $this->paths->archive($archive['name']), '-C', $work]);
        file_put_contents($work . '/database.sql', "\nDROP TABLE users;\n", FILE_APPEND);
        Process::mustRun(['tar', '-czf', $this->root . '/tampered.tar.gz', '-C', $work, 'manifest.json', 'database.sql']);

        $this->expectExceptionMessage('Prüfsumme');
        $service->restore($this->root . '/tampered.tar.gz');
    }

    public function testWorkerRunsScheduleUploadsWithRetentionAndRestores(): void
    {
        $settings = new SettingsRepository($this->pdo());
        $settings->set('backup_schedule', 'daily');
        $settings->set('backup_time', '02:30');
        $settings->set('backup_last_scheduled', '2026-11-29 01:30:00');
        $settings->set('backup_keep_local', '2');

        $secrets = new SecretField(new SecretBox(self::APP_KEY));
        $targets = new TargetRepository($this->pdo(), $secrets, sys_get_temp_dir(), [$this->root . '/']);
        mkdir($this->root . '/nas');
        file_put_contents($this->root . '/nas/cenx-backup-20261101-000000.tar.gz', 'alt');
        file_put_contents($this->root . '/nas/fremd.txt', 'bleibt');
        $targets->save($targets->validate([
            'type' => 'directory', 'name' => 'NAS', 'enabled' => '1', 'keep_count' => '1', 'path' => $this->root . '/nas',
        ]));
        $targets->save($targets->validate([
            'type' => 'directory', 'name' => 'Kaputt', 'enabled' => '1', 'keep_count' => '1',
            'path' => $this->root . '/fehlt',
        ]));
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('100', 'Alt', 'e100', 'x')");

        $worker = $this->worker($targets, $secrets);
        self::assertSame(1, $worker->run(new DateTimeImmutable('2026-12-01 08:00:00', new DateTimeZone('UTC'))));

        $job = (new BackupJobs($this->pdo()))->latest(1)[0];
        self::assertSame('done', $job['status']);
        self::assertSame('schedule', $job['trigger_source']);
        self::assertStringContainsString('NAS: übertragen, 1 alte Sicherung(en) gelöscht', (string) $job['message']);
        self::assertStringContainsString('Kaputt: FEHLER', (string) $job['message']);
        $nas = array_map('basename', glob($this->root . '/nas/*') ?: []);
        self::assertSame([$job['archive'], 'fremd.txt'], $nas);
        self::assertSame('error', $this->pdo()->query("SELECT last_status FROM backup_targets WHERE name = 'Kaputt'")->fetchColumn());
        self::assertSame(
            'CENX-5003',
            $this->pdo()->query('SELECT event_code FROM event_log ORDER BY id DESC LIMIT 1')->fetchColumn(),
        );
        // Gleicher Zeitpunkt: keine zweite geplante Sicherung
        self::assertSame(0, $worker->run(new DateTimeImmutable('2026-12-01 08:01:00', new DateTimeZone('UTC'))));

        // Wiederherstellung über die Warteschlange, mit Sicherheitskopie und beendeten Sitzungen
        $this->pdo()->exec("UPDATE extensions SET display_name = 'Geändert'");
        (new BackupJobs($this->pdo()))->enqueue('restore', 'manual', 'admin', false, (string) $job['archive']);
        self::assertSame(1, $worker->run(new DateTimeImmutable('2026-12-01 08:02:00', new DateTimeZone('UTC'))));

        self::assertSame('Alt', $this->pdo()->query('SELECT display_name FROM extensions')->fetchColumn());
        $jobs = (new BackupJobs($this->pdo()))->latest(5);
        // Neueste zuerst: Sicherheitskopie (während der Wiederherstellung angelegt), Wiederherstellung, Sicherung
        self::assertSame(['backup', 'restore', 'backup'], array_column(array_slice($jobs, 0, 3), 'type'));
        self::assertSame('pre_restore', $jobs[0]['trigger_source']);
        self::assertSame('done', $jobs[1]['status'], (string) $jobs[1]['message']);
        self::assertStringContainsString('Sicherheitskopie des vorherigen Stands', (string) $jobs[1]['message']);
        // Aufbewahrung lokal: höchstens 2 Sicherungen
        self::assertCount(2, glob($this->paths->archiveDir . '/cenx-backup-*') ?: []);
    }

    public function testSftpHostKeyIsFetchedOnceAndKeptOnEdit(): void
    {
        $calls = 0;
        $scanner = static function (string $host, int $port, string $fingerprint) use (&$calls): string {
            $calls++;

            return "[{$host}]:{$port} ssh-ed25519 AAAAschluessel{$calls}";
        };
        $targets = new TargetRepository($this->pdo(), new SecretField(new SecretBox(self::APP_KEY)), sys_get_temp_dir(), [], $scanner);
        $input = [
            'type' => 'sftp', 'name' => 'Storage Box', 'enabled' => '1', 'keep_count' => '7', 'host' => 'box.example.at',
            'port' => '23', 'username' => 'u1', 'password' => 'pw', 'path' => '/cenx', 'known_hosts' => 'manipuliert',
        ];
        $id = $targets->save($targets->validate($input));
        self::assertSame('[box.example.at]:23 ssh-ed25519 AAAAschluessel1', $targets->find($id)['config']['known_hosts']);

        $targets->save($targets->validate(['name' => 'Box'] + $input, $targets->find($id)), $id);
        self::assertSame(1, $calls);
        self::assertSame('[box.example.at]:23 ssh-ed25519 AAAAschluessel1', $targets->find($id)['config']['known_hosts']);

        $targets->save($targets->validate(['port' => '22'] + $input, $targets->find($id)), $id);
        self::assertSame(2, $calls);
    }

    public function testStaleRunningJobsAreFailed(): void
    {
        $jobs = new BackupJobs($this->pdo());
        $id = $jobs->enqueue('backup', 'manual', 'admin');
        $jobs->start($id);
        $secrets = new SecretField(new SecretBox(self::APP_KEY));
        $targets = new TargetRepository($this->pdo(), $secrets, sys_get_temp_dir());

        $this->worker($targets, $secrets)->run();

        self::assertSame('failed', $jobs->find($id)['status'] ?? null);
    }

    private function service(string $appKey): BackupService
    {
        return new BackupService(
            $this->pdo(),
            $this->paths,
            new BackupSettings(new SettingsRepository($this->pdo()), new SecretField(new SecretBox($appKey))),
            $appKey,
            dirname(__DIR__, 3) . '/database/migrations',
            null,
            new ArchiveCipher(1, 8192),
        );
    }

    private function worker(TargetRepository $targets, SecretField $secrets): BackupWorker
    {
        return new BackupWorker(
            $this->service(self::APP_KEY),
            new BackupJobs($this->pdo()),
            new BackupSettings(new SettingsRepository($this->pdo()), $secrets),
            $targets,
            new EventLog($this->pdo()),
            $secrets,
            $this->paths,
        );
    }
}
