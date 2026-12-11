<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration\Backup;

use Tx9\Auth\Role;
use Tx9\Auth\UserRepository;
use Tx9\Backup\ArchiveCipher;
use Tx9\Backup\BackupJobs;
use Tx9\Backup\BackupPaths;
use Tx9\Backup\BackupService;
use Tx9\Backup\BackupSettings;
use Tx9\Backup\BackupWorker;
use Tx9\Backup\Process;
use Tx9\Backup\SecretField;
use Tx9\Backup\Target\TargetRepository;
use Tx9\Event\EventLog;
use Tx9\Security\SecretBox;
use Tx9\Settings\SettingsRepository;
use Tx9\Tests\Integration\DatabaseTestCase;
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
        $this->pdo()->exec(
            "UPDATE settings SET value = '0' WHERE name IN ('backup_keep_daily', 'backup_keep_weekly', 'backup_keep_monthly')",
        );
        $this->pdo()->exec("UPDATE settings SET value = '1' WHERE name IN ('backup_include_fax', 'backup_verify', 'backup_include_cdr', 'backup_include_voicemail', 'backup_include_recordings')");

        $this->root = sys_get_temp_dir() . '/tx9-backup-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/etc/asterisk/tx9', 0777, true);
        mkdir($this->root . '/etc/tx9/tls', 0777, true);
        mkdir($this->root . '/spool/voicemail/default/100/INBOX', 0777, true);
        mkdir($this->root . '/spool/monitor', 0777, true);
        mkdir($this->root . '/sessions', 0777, true);
        mkdir($this->root . '/lib/faxarchiv', 0777, true);
        file_put_contents($this->root . '/lib/faxarchiv/in-1.pdf', '%PDF-fax');
        file_put_contents($this->root . '/etc/asterisk/manager.conf', "[general]\n");
        file_put_contents($this->root . '/etc/tx9/tls/fullchain.pem', 'CERT');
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
            [$this->root . '/etc/tx9'],
            $this->root . '/lib/faxarchiv',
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

        self::assertSame('tx9-backup-20261201-023000.tar.gz', $archive['name']);
        self::assertFalse($archive['encrypted']);
        $listing = Process::mustRun(['tar', '--list', '--gzip', '--file', $this->paths->archive($archive['name'])]);
        foreach (['manifest.json', 'database.sql', 'secrets.json', 'asterisk/manager.conf', 'tx9/tls/fullchain.pem'] as $member) {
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
        self::assertStringContainsString('Datenbank eingespielt', implode("\n", $notes->notes()));
        self::assertStringContainsString('Voicemails eingespielt', implode("\n", $notes->notes()));
        self::assertSame([], glob($this->root . '/spool/*.tx9-alt-*') ?: []);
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
        self::assertStringContainsString('Wiederherstellungscodes', implode("\n", $notes->notes()));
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
        file_put_contents($this->root . '/nas/tx9-backup-20261101-000000.tar.gz', 'alt');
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
        sort($nas);
        self::assertSame(['fremd.txt', $job['archive']], $nas);
        self::assertSame('error', $this->pdo()->query("SELECT last_status FROM backup_targets WHERE name = 'Kaputt'")->fetchColumn());
        self::assertSame(
            'TX9-5003',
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
        self::assertCount(2, glob($this->paths->archiveDir . '/tx9-backup-*') ?: []);
    }

    public function testFaxArchiveIsBackedUpUnderFixedNameAndRestored(): void
    {
        $service = $this->service(self::APP_KEY);
        $archive = $service->create(new DateTimeImmutable('2026-12-02 02:30:00', new DateTimeZone('UTC')));
        $listing = Process::mustRun(['tar', '--list', '--gzip', '--file', $this->paths->archive($archive['name'])]);
        self::assertStringContainsString('fax/in-1.pdf', $listing);
        self::assertSame(['files' => 1, 'bytes' => 8, 'messages' => 0], $archive['files']['fax']);
        self::assertSame(1, $archive['files']['voicemail']['files']);

        unlink($this->root . '/lib/faxarchiv/in-1.pdf');
        file_put_contents($this->root . '/lib/faxarchiv/neu.pdf', 'neu');
        $report = $service->restore($this->paths->archive($archive['name']));

        self::assertSame('%PDF-fax', file_get_contents($this->root . '/lib/faxarchiv/in-1.pdf'));
        self::assertFileDoesNotExist($this->root . '/lib/faxarchiv/neu.pdf');
        $areas = $report->areas();
        self::assertSame('restored', $areas['fax']['status']);
        self::assertSame(1, $areas['fax']['expected']);
        self::assertSame(1, $areas['fax']['actual']);
        self::assertSame('kept', $areas['config']['status']);
        self::assertTrue($report->ok());
    }

    public function testPartialRestoreOnlyTouchesChosenAreas(): void
    {
        $this->pdo()->exec("INSERT INTO extensions (number, display_name, sip_username, sip_secret) VALUES ('100', 'Alt', 'e100', 'x')");
        $service = $this->service(self::APP_KEY);
        $archive = $service->create();

        $this->pdo()->exec("UPDATE extensions SET display_name = 'Neu'");
        unlink($this->root . '/spool/voicemail/default/100/INBOX/msg0000.wav');
        file_put_contents($this->root . '/spool/monitor/call-2.wav', 'neu');

        $report = $service->restore($this->paths->archive($archive['name']), '', null, ['voicemail' => true]);

        // Voicemail zurück, Datenbank und Aufzeichnungen unverändert
        self::assertFileExists($this->root . '/spool/voicemail/default/100/INBOX/msg0000.wav');
        self::assertSame('Neu', $this->pdo()->query('SELECT display_name FROM extensions')->fetchColumn());
        self::assertFileExists($this->root . '/spool/monitor/call-2.wav');
        $areas = $report->areas();
        self::assertSame('skipped', $areas['database']['status']);
        self::assertSame('restored', $areas['voicemail']['status']);
        self::assertSame('skipped', $areas['recordings']['status']);
        self::assertSame('skipped', $areas['fax']['status']);
        self::assertSame([], $report->tables());

        $this->expectExceptionMessage('Keinen Bereich');
        $service->restore($this->paths->archive($archive['name']), '', null, ['database' => false]);
    }

    public function testRestoreReportCountsRowsPerTable(): void
    {
        $this->pdo()->exec("INSERT INTO trunks (name, host) VALUES ('A', 'a.example.at'), ('B', 'b.example.at')");
        $this->pdo()->exec("INSERT INTO cdr (calldate, src, dst) VALUES ('2026-11-30 10:00:00', '100', '0664')");
        $service = $this->service(self::APP_KEY);
        $archive = $service->create();

        $report = $service->restore($this->paths->archive($archive['name']));

        self::assertSame(['expected' => 2, 'actual' => 2], $report->tables()['trunks']);
        self::assertSame([], $report->tableMismatches());
        self::assertSame(1, $report->areas()['cdr']['actual']);
        self::assertArrayNotHasKey('decrypt', $report->checks());
        self::assertTrue($report->checks()['checksum']['ok']);
        self::assertTrue($report->checks()['complete']['ok']);

        // Der Bericht übersteht JSON (so liegt er am Auftrag)
        $copy = \Tx9\Backup\BackupReport::fromJson($report->toJson());
        self::assertNotNull($copy);
        self::assertSame($report->toArray()['areas'], $copy->toArray()['areas']);
        self::assertStringContainsString('Ergebnis: in Ordnung', $copy->toText());
    }

    public function testVerifyChecksWithoutChangingAnything(): void
    {
        $this->pdo()->exec("INSERT INTO trunks (name, host) VALUES ('A', 'a.example.at')");
        (new BackupSettings(new SettingsRepository($this->pdo()), new SecretField(new SecretBox(self::APP_KEY))))
            ->setPassphrase('lange-passphrase-1');
        $service = $this->service(self::APP_KEY);
        $archive = $service->create();
        self::assertTrue($archive['encrypted']);
        $this->pdo()->exec('DELETE FROM trunks');

        $report = $service->verify($this->paths->archive($archive['name']), 'lange-passphrase-1');

        self::assertTrue($report->ok());
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM trunks')->fetchColumn());
        self::assertSame(['decrypt', 'structure', 'format', 'checksum', 'complete'], array_keys($report->checks()));
        self::assertSame('contained', $report->areas()['voicemail']['status']);
        self::assertSame(1, $report->tables()['trunks']['expected']);
        self::assertNull($report->tables()['trunks']['actual']);
        self::assertStringContainsString('Prüfung bestanden', $report->summary());

        $wrong = new \Tx9\Backup\BackupReport('verify', $archive['name'], true);
        try {
            $service->verify($this->paths->archive($archive['name']), 'falsch-falsch-falsch', $wrong);
            self::fail('Falsche Passphrase muss scheitern.');
        } catch (RuntimeException) {
        }
        self::assertFalse($wrong->checks()['decrypt']['ok']);
        self::assertFalse($wrong->ok());
        // Arbeitsverzeichnisse werden auch im Fehlerfall entfernt
        self::assertSame([], glob($this->paths->tempDir() . '/*') ?: []);
    }

    public function testWorkerStoresReportsAndVerifiesNewBackups(): void
    {
        $secrets = new SecretField(new SecretBox(self::APP_KEY));
        $targets = new TargetRepository($this->pdo(), $secrets, sys_get_temp_dir());
        $worker = $this->worker($targets, $secrets);
        $jobs = new BackupJobs($this->pdo());

        $backup = $worker->backupNow('manual', 'admin', false);
        self::assertSame('done', $backup['status']);
        self::assertStringContainsString('Geprüft: lässt sich entschlüsseln', (string) $backup['message']);
        $verifyReport = $jobs->report((int) $backup['id']);
        self::assertNotNull($verifyReport);
        self::assertSame('verify', $verifyReport->kind);

        $id = $jobs->enqueue('verify', 'manual', 'admin', false, (string) $backup['archive']);
        $worker->run();
        self::assertSame('done', $jobs->find($id)['status']);
        self::assertTrue($jobs->report($id)?->ok());

        $id = $jobs->enqueue('restore', 'manual', 'admin', false, (string) $backup['archive'], null, ['recordings' => true]);
        $worker->run();
        $restored = $jobs->find($id);
        self::assertSame('done', $restored['status'], (string) $restored['message']);
        $report = $jobs->report($id);
        self::assertNotNull($report);
        self::assertSame('restore', $report->kind);
        self::assertNotNull($report->safetyArchive());
        self::assertSame('restored', $report->areas()['recordings']['status']);
        self::assertSame('skipped', $report->areas()['database']['status']);
        self::assertStringContainsString('Eingespielt: Aufzeichnungen (1 Dateien)', (string) $restored['message']);

        // Fehlgeschlagene Wiederherstellung: Bericht mit Fehler bleibt am Auftrag
        $id = $jobs->enqueue('restore', 'manual', 'admin', false, (string) $backup['archive']);
        file_put_contents($this->paths->archive((string) $backup['archive']), 'kaputt');
        $worker->run();
        self::assertSame('failed', $jobs->find($id)['status']);
        $failed = $jobs->report($id);
        self::assertNotNull($failed);
        self::assertFalse($failed->ok());
        self::assertNotNull($failed->error());
    }

    public function testTargetRetentionKeepsDailyWeeklyAndMonthly(): void
    {
        $secrets = new SecretField(new SecretBox(self::APP_KEY));
        $targets = new TargetRepository($this->pdo(), $secrets, sys_get_temp_dir(), [$this->root . '/']);
        mkdir($this->root . '/nas');
        foreach (['20261001-023000', '20261102-023000', '20261103-023000', '20261130-023000', '20261201-023000'] as $stamp) {
            file_put_contents($this->root . "/nas/tx9-backup-{$stamp}.tar.gz", 'x');
        }
        $id = $targets->save($targets->validate([
            'type' => 'directory', 'name' => 'NAS', 'enabled' => '1', 'keep_count' => '1', 'keep_daily' => '2',
            'keep_weekly' => '0', 'keep_monthly' => '3', 'path' => $this->root . '/nas',
        ]));
        $target = $targets->find($id);
        self::assertSame(3, $target['keep_monthly']);

        $worker = $this->worker($targets, $secrets);
        $job = $worker->backupNow('manual', 'admin', true);
        self::assertSame('done', $job['status'], (string) $job['message']);

        $nas = array_map('basename', glob($this->root . '/nas/*') ?: []);
        sort($nas);
        // neueste (neu), dazu Tage: 1.12.; Monate: Dezember (neu), November (30.11.), Oktober
        self::assertSame([
            'tx9-backup-20261001-023000.tar.gz',
            'tx9-backup-20261130-023000.tar.gz',
            'tx9-backup-20261201-023000.tar.gz',
            (string) $job['archive'],
        ], $nas);

        $this->expectExceptionMessage('Aufbewahrung je Tag');
        $targets->validate(['type' => 'directory', 'name' => 'X', 'keep_count' => '1', 'keep_daily' => '-1',
            'path' => $this->root . '/nas']);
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
            'port' => '23', 'username' => 'u1', 'password' => 'pw', 'path' => '/tx9', 'known_hosts' => 'manipuliert',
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
