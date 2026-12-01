<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration\Backup;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Backup\Process;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;
use Cenx\Tests\Integration\DatabaseTestCase;

/**
 * Seite Backup und Wiederherstellung im Admin-Webinterface.
 */
final class BackupWebTest extends DatabaseTestCase
{
    private string $root;
    private ArraySession $session;
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['backup_jobs', 'backup_targets'] as $table) {
            $this->pdo()->exec("DELETE FROM {$table}");
        }
        $this->pdo()->exec("UPDATE settings SET value = '' WHERE name IN ('backup_passphrase', 'backup_worker_seen_at')");
        $this->pdo()->exec("UPDATE settings SET value = 'off' WHERE name = 'backup_schedule'");
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Anna Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('tel', 'tel@example.at', 'Toni Telefonie', 'geheim-123', Role::TelephonyAdmin);

        $this->root = sys_get_temp_dir() . '/cenx-web-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/backups', 0777, true);
        $this->session = new ArraySession();
        $this->kernel = new Kernel(
            [
                'app_key' => self::APP_KEY,
                'var_dir' => $this->root . '/var',
                'backup' => ['dir' => $this->root . '/backups'],
            ],
            $this->pdo(),
            $this->session,
            metrics: new SystemMetrics(),
        );
    }

    protected function tearDown(): void
    {
        Process::run(['rm', '-rf', $this->root]);
    }

    public function testPageShowsStatusAndWarnsWithoutWorker(): void
    {
        $this->login('admin');
        $response = $this->get('/backup');

        self::assertSame(200, $response->status);
        foreach (['Backup und Wiederherstellung', 'Jetzt sichern', 'Zeitplan und Inhalt', 'Speicherziele', 'WebDAV / Nextcloud', 'Backup-Dienst meldet sich nicht'] as $text) {
            self::assertStringContainsString($text, $response->body);
        }
        self::assertStringContainsString('aria-current="page"', $response->body);
    }

    public function testRunCreatesJobWithCsrfAndAudit(): void
    {
        $this->login('admin');
        self::assertSame(400, $this->post('/backup/run', [], false)->status);

        $response = $this->post('/backup/run', ['upload' => '1']);
        self::assertSame('/backup?notice=queued', $response->header('Location'));
        $job = $this->pdo()->query('SELECT type, status, trigger_source, upload, requested_by FROM backup_jobs')->fetch();
        self::assertSame(['type' => 'backup', 'status' => 'queued', 'trigger_source' => 'manual', 'upload' => 1, 'requested_by' => 'admin'], $job);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM audit_log WHERE action = 'backup.create'")->fetchColumn());

        self::assertStringContainsString('"pending":true', $this->get('/backup/status', ['HTTP_ACCEPT' => 'application/json'])->body);
    }

    public function testOnlySystemAdminsMayAct(): void
    {
        $this->login('tel');

        self::assertStringContainsString('nur Systemadministratoren', $this->get('/backup')->body);
        self::assertStringNotContainsString('Jetzt sichern', $this->get('/backup')->body);
        self::assertSame(403, $this->post('/backup/run')->status);
        self::assertSame(403, $this->get('/backup/download', [], ['name' => 'cenx-backup-20261201-023000.tar.gz'])->status);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM backup_jobs')->fetchColumn());
    }

    public function testDownloadOnlyServesBackupFiles(): void
    {
        file_put_contents($this->root . '/backups/cenx-backup-20261201-023000.tar.gz', 'ARCHIV');
        file_put_contents($this->root . '/geheim.txt', 'nein');
        $this->login('admin');

        $response = $this->get('/backup/download', [], ['name' => 'cenx-backup-20261201-023000.tar.gz']);
        self::assertSame(200, $response->status);
        self::assertSame($this->root . '/backups/cenx-backup-20261201-023000.tar.gz', $response->file());
        self::assertStringContainsString('attachment; filename="cenx-backup-20261201-023000.tar.gz"', (string) $response->header('Content-Disposition'));

        self::assertSame(404, $this->get('/backup/download', [], ['name' => '../geheim.txt'])->status);
        self::assertSame(404, $this->get('/backup/download', [], ['name' => 'cenx-backup-20261201-023001.tar.gz'])->status);
    }

    public function testScheduleIsValidatedAndSaved(): void
    {
        $this->login('admin');

        $bad = $this->post('/backup/schedule', ['schedule' => 'daily', 'time' => '25:00', 'keep_local' => '7']);
        self::assertSame(200, $bad->status);
        self::assertStringContainsString('HH:MM', $bad->body);

        $this->post('/backup/schedule', [
            'schedule' => 'weekly', 'time' => '03:15', 'weekday' => '6', 'keep_local' => '10',
            'include_voicemail' => '1', 'include_cdr' => '1',
        ]);
        $settings = $this->pdo()->query("SELECT name, value FROM settings WHERE name LIKE 'backup\\_%'")
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame('weekly', $settings['backup_schedule']);
        self::assertSame('03:15', $settings['backup_time']);
        self::assertSame('6', $settings['backup_weekday']);
        self::assertSame('10', $settings['backup_keep_local']);
        self::assertSame('0', $settings['backup_include_recordings']);
        self::assertNotSame('', $settings['backup_last_scheduled']);
    }

    public function testTargetsNeedPassphraseAndNeverEchoSecrets(): void
    {
        $this->login('admin');
        $target = [
            'type' => 'webdav', 'name' => 'Nextcloud', 'enabled' => '1', 'keep_count' => '7', 'verify_tls' => '1',
            'url' => 'https://cloud.example.at/remote.php/dav/files/anna/CENX/', 'username' => 'anna', 'password' => 'Pa55-wort',
        ];

        $refused = $this->post('/backup/targets/save', $target);
        self::assertStringContainsString('zuerst unter „Verschlüsselung“', $refused->body);

        self::assertStringContainsString('mindestens 12', $this->post('/backup/passphrase', ['passphrase' => 'kurz', 'passphrase_repeat' => 'kurz'])->body);
        $this->post('/backup/passphrase', ['passphrase' => 'lange-passphrase-1', 'passphrase_repeat' => 'lange-passphrase-1']);
        $stored = (string) $this->pdo()->query("SELECT value FROM settings WHERE name = 'backup_passphrase'")->fetchColumn();
        self::assertStringStartsWith('sb1:', $stored);
        self::assertStringNotContainsString('lange-passphrase', $stored);

        self::assertSame(303, $this->post('/backup/targets/save', $target)->status);
        $row = $this->pdo()->query('SELECT id, config FROM backup_targets')->fetch();
        self::assertStringNotContainsString('Pa55-wort', (string) $row['config']);

        $form = $this->get('/backup/targets/edit', [], ['id' => (string) $row['id']])->body;
        self::assertStringContainsString('cloud.example.at', $form);
        self::assertStringNotContainsString('Pa55-wort', $form);
        self::assertStringContainsString('https://cloud.example.at/remote.php/dav/files/anna/CENX/', $this->get('/backup')->body);

        // Bearbeiten ohne Passwort behält das gespeicherte
        $this->post('/backup/targets/save', ['id' => (string) $row['id'], 'password' => ''] + $target);
        $repo = new \Cenx\Backup\Target\TargetRepository(
            $this->pdo(),
            new \Cenx\Backup\SecretField(new \Cenx\Security\SecretBox(self::APP_KEY)),
            sys_get_temp_dir(),
        );
        self::assertSame('Pa55-wort', $repo->all()[0]['config']['password']);

        // Verschlüsselung lässt sich mit Zielen nicht abschalten
        self::assertStringContainsString('bleibt die Verschlüsselung Pflicht', $this->post('/backup/passphrase', ['disable' => '1'])->body);
    }

    public function testUploadQueuesRestoreAfterConfirmation(): void
    {
        $this->login('admin');
        $file = $this->root . '/upload.tmp';
        file_put_contents($file, gzencode('tar'));
        $files = ['archive' => ['name' => 'sicherung.tar.gz', 'tmp_name' => $file, 'size' => 10, 'error' => UPLOAD_ERR_OK]];

        $refused = $this->post('/backup/upload', [], true, $files);
        self::assertStringContainsString('Bitte bestätigen', $refused->body);

        file_put_contents($this->root . '/kein.tmp', 'PK zip');
        $files['archive']['tmp_name'] = $this->root . '/kein.tmp';
        self::assertStringContainsString('keine CENX-Sicherung', $this->post('/backup/upload', ['confirm' => '1'], true, $files)->body);

        $files['archive']['tmp_name'] = $file;
        $response = $this->post('/backup/upload', ['confirm' => '1'], true, $files);
        self::assertSame('/backup?notice=restore', $response->header('Location'));
        $job = $this->pdo()->query('SELECT type, archive FROM backup_jobs')->fetch();
        self::assertSame('restore', $job['type']);
        self::assertMatchesRegularExpression('/^cenx-upload-\d{8}-\d{6}\.tar\.gz$/', $job['archive']);
        self::assertFileExists($this->root . '/backups/' . $job['archive']);
    }

    public function testRestoreOfLocalArchiveNeedsConfirmationAndPassphrase(): void
    {
        file_put_contents($this->root . '/backups/cenx-backup-20261201-023000.tar.gz.enc', 'CENXENC1');
        $this->login('admin');

        $page = $this->get('/backup/restore', [], ['name' => 'cenx-backup-20261201-023000.tar.gz.enc']);
        self::assertStringContainsString('Passphrase der Sicherung', $page->body);

        $missing = $this->post('/backup/restore', ['name' => 'cenx-backup-20261201-023000.tar.gz.enc', 'confirm' => '1']);
        self::assertStringContainsString('Passphrase angeben', $missing->body);

        $this->post('/backup/restore', [
            'name' => 'cenx-backup-20261201-023000.tar.gz.enc', 'confirm' => '1', 'passphrase' => 'lange-passphrase-1',
        ]);
        $sealed = (string) $this->pdo()->query('SELECT passphrase FROM backup_jobs')->fetchColumn();
        self::assertStringStartsWith('sb1:', $sealed);
    }

    public function testDashboardShowsBackupState(): void
    {
        $this->login('admin');
        self::assertMatchesRegularExpression('/data-status="backup">nicht eingerichtet/', $this->get('/')->body);

        $this->pdo()->exec(
            "INSERT INTO backup_jobs (type, status, trigger_source, created_at, finished_at)"
            . " VALUES ('backup', 'failed', 'schedule', '2026-12-01 01:30:00', '2026-12-01 01:31:00')",
        );
        self::assertMatchesRegularExpression('/pill--error" data-status="backup">fehlgeschlagen/', $this->get('/')->body);
    }

    private function login(string $username): void
    {
        $this->get('/login');
        $response = $this->kernel->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $username,
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $query
     */
    private function get(string $path, array $server = [], array $query = []): Response
    {
        return $this->kernel->handle(new Request('GET', $path, $query, [], $server));
    }

    /**
     * @param array<string, string> $data
     * @param array<string, mixed> $files
     */
    private function post(string $path, array $data = [], bool $csrf = true, array $files = []): Response
    {
        if ($csrf) {
            $data['_csrf'] = (new Csrf($this->session))->token();
        }

        return $this->kernel->handle(new Request('POST', $path, [], $data, [], $files));
    }
}
