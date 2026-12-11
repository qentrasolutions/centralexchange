<?php

declare(strict_types=1);

namespace Tx9\Backup;

use Tx9\Backup\Target\TargetRepository;
use Tx9\Event\EventLog;
use Tx9\Event\Severity;
use Tx9\Installer\InstallState;
use DateTimeImmutable;
use Throwable;

/**
 * Backup-Dienst: läuft minütlich als root (Cron, siehe deploy/cron/tx9-backup),
 * startet geplante Sicherungen und arbeitet die Aufträge aus dem Webinterface ab.
 */
final class BackupWorker
{
    /** @var \Closure(string): void */
    private \Closure $log;

    /**
     * @param callable(string): void|null $log
     */
    public function __construct(
        private readonly BackupService $service,
        private readonly BackupJobs $jobs,
        private readonly BackupSettings $settings,
        private readonly TargetRepository $targets,
        private readonly EventLog $events,
        private readonly SecretField $secrets,
        private readonly BackupPaths $paths,
        private readonly ?InstallState $install = null,
        ?callable $log = null,
    ) {
        $this->log = \Closure::fromCallable($log ?? static function (string $line): void {
        });
    }

    /**
     * @return int Anzahl bearbeiteter Aufträge
     */
    public function run(?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable();
        $this->service->ensureDirectories();
        $lock = fopen(rtrim($this->paths->archiveDir, '/') . '/.worker.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            ($this->log)('Backup-Dienst läuft bereits.');

            return 0;
        }

        try {
            $this->settings->markWorkerSeen($now);
            // Wir halten die Sperre: was noch als laufend markiert ist, ist liegen geblieben.
            $this->jobs->failStale();

            if ($this->settings->schedule()->isDue($now, $this->settings->lastScheduledRun())) {
                $this->settings->markScheduledRun($now);
                $this->jobs->enqueue('backup', 'schedule', 'Zeitplan');
            }

            $done = 0;
            while (($job = $this->jobs->nextQueued()) !== null) {
                $this->process($job);
                $done++;
            }

            return $done;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Erstellt sofort eine Sicherung (bin/tx9 backup:create) und protokolliert sie als Auftrag.
     *
     * @return array<string, mixed> der abgeschlossene Auftrag
     */
    public function backupNow(string $trigger, string $requestedBy, bool $upload): array
    {
        $id = $this->jobs->enqueue('backup', $trigger, $requestedBy, $upload);
        $job = ['id' => $id, 'type' => 'backup', 'trigger_source' => $trigger, 'upload' => (int) $upload,
            'requested_by' => $requestedBy, 'archive' => null, 'passphrase' => null];

        return $this->process($job);
    }

    /**
     * @param array<string, mixed> $job
     * @return array<string, mixed>
     */
    public function process(array $job): array
    {
        $id = (int) $job['id'];
        $this->jobs->start($id);
        ($this->log)("Auftrag {$id} ({$job['type']}) gestartet.");

        $report = null;
        try {
            $result = match ($job['type']) {
                'restore' => $this->restore($job, $report),
                'verify' => $this->verify($job, $report),
                default => $this->backup($job, $report),
            };
            $this->jobs->finish(
                $id,
                $result['ok'] ?? true,
                $result['message'],
                $result['archive'] ?? null,
                $result['size'] ?? null,
                $report,
            );
            ($this->log)("Auftrag {$id} erledigt: {$result['message']}");

            return ['status' => ($result['ok'] ?? true) ? 'done' : 'failed', 'report' => $report] + $result + $job;
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $report?->fail($message);
            $this->jobs->finish($id, false, $message, null, null, $report);
            [$code, $what] = match ($job['type']) {
                'restore' => ['TX9-5102', 'Wiederherstellung'],
                'verify' => ['TX9-5202', 'Prüfung der Sicherung'],
                default => ['TX9-5002', 'Sicherung'],
            };
            $this->events->record(Severity::Error, 'Backup', $code, $what . ' fehlgeschlagen: ' . $message);
            ($this->log)("Auftrag {$id} fehlgeschlagen: {$message}");

            return ['status' => 'failed', 'message' => $message, 'report' => $report] + $job;
        }
    }

    /**
     * @param array<string, mixed> $job
     * @return array{message: string, archive: string, size: int}
     */
    private function backup(array $job, ?BackupReport &$report): array
    {
        $archive = $this->service->create();
        $lines = [sprintf(
            'Sicherung %s erstellt (%s%s).',
            $archive['name'],
            format_bytes($archive['size']),
            $archive['encrypted'] ? ', verschlüsselt' : '',
        )];
        $failed = [];
        $path = (string) $this->service->localPath($archive['name']);

        // Gleich prüfen, ob sich die Sicherung entschlüsseln und vollständig lesen lässt.
        if ($this->settings->verifyAfterBackup()) {
            $report = new BackupReport(BackupReport::VERIFY, $archive['name'], $archive['encrypted']);
            try {
                $this->service->verify(
                    $path,
                    $archive['encrypted'] ? $this->settings->passphrase() : '',
                    $report,
                );
            } catch (Throwable $e) {
                $report->fail($e->getMessage());
            }
            if ($report->ok()) {
                $lines[] = 'Geprüft: lässt sich entschlüsseln und vollständig lesen.';
            } else {
                $lines[] = 'PRÜFUNG FEHLGESCHLAGEN: ' . ($report->error() ?? 'siehe Bericht');
                $this->events->record(
                    Severity::Error,
                    'Backup',
                    'TX9-5004',
                    'Sicherung ' . $archive['name'] . ' ist nicht lesbar: ' . ($report->error() ?? 'siehe Bericht'),
                );
            }
        }

        if ((bool) $job['upload'] && ($report === null || $report->ok())) {
            foreach ($this->targets->enabled() as $target) {
                try {
                    $connection = $this->targets->connect($target);
                    $connection->upload($path, $archive['name']);
                    $removed = 0;
                    foreach (TargetRepository::retention($target)->expired($connection->list()) as $old) {
                        $connection->delete($old);
                        $removed++;
                    }
                    $note = 'übertragen' . ($removed > 0 ? ", {$removed} alte Sicherung(en) gelöscht" : '');
                    $this->targets->recordResult((int) $target['id'], true, $note);
                    $lines[] = "{$target['name']}: {$note}.";
                } catch (Throwable $e) {
                    $this->targets->recordResult((int) $target['id'], false, $e->getMessage());
                    $lines[] = "{$target['name']}: FEHLER {$e->getMessage()}";
                    $failed[] = $target['name'];
                }
            }
        }

        $message = implode("\n", $lines);
        if ($failed !== []) {
            $this->events->record(
                Severity::Warning,
                'Backup',
                'TX9-5003',
                'Sicherung erstellt, Übertragung fehlgeschlagen: ' . implode(', ', $failed),
            );
        } else {
            $this->events->record(Severity::Info, 'Backup', 'TX9-5001', $lines[0]);
        }

        return [
            'message' => $message,
            'archive' => $archive['name'],
            'size' => $archive['size'],
            'ok' => $report === null || $report->ok(),
        ];
    }

    /**
     * Prüft eine Sicherung auf dem Server, ohne sie einzuspielen.
     *
     * @param array<string, mixed> $job
     * @return array{message: string, ok: bool}
     */
    private function verify(array $job, ?BackupReport &$report): array
    {
        $path = $this->service->localPath((string) $job['archive']);
        if ($path === null) {
            throw new \RuntimeException('Archiv ' . $job['archive'] . ' nicht gefunden.');
        }
        $passphrase = $job['passphrase'] === null ? '' : $this->secrets->open((string) $job['passphrase']);
        $encrypted = ArchiveName::isEncrypted((string) $job['archive']);
        if ($passphrase === '' && $encrypted && $this->settings->hasPassphrase()) {
            // Ohne Eingabe die aktuelle Passphrase versuchen (passt für alle Sicherungen seit der letzten Änderung).
            $passphrase = $this->settings->passphrase();
        }
        $report = new BackupReport(BackupReport::VERIFY, (string) $job['archive'], $encrypted);
        $this->service->verify($path, $passphrase, $report);
        $this->events->record(
            $report->ok() ? Severity::Info : Severity::Error,
            'Backup',
            $report->ok() ? 'TX9-5201' : 'TX9-5202',
            'Sicherung ' . $job['archive'] . ($report->ok() ? ' geprüft: in Ordnung.' : ' geprüft: FEHLER.'),
        );

        return ['message' => $report->summary(), 'ok' => $report->ok()];
    }

    /**
     * @param array<string, mixed> $job
     * @return array{message: string}
     */
    private function restore(array $job, ?BackupReport &$report): array
    {
        $path = $this->service->localPath((string) $job['archive']);
        if ($path === null) {
            throw new \RuntimeException('Archiv ' . $job['archive'] . ' nicht gefunden.');
        }
        $passphrase = $job['passphrase'] === null ? '' : $this->secrets->open((string) $job['passphrase']);

        // Sicherheitskopie des aktuellen Stands, damit eine falsche Wiederherstellung rückgängig zu machen ist.
        $safety = $this->backupNow('pre_restore', (string) $job['requested_by'], false);
        if ($safety['status'] !== 'done') {
            throw new \RuntimeException('Sicherheitskopie vorab fehlgeschlagen: ' . $safety['message']);
        }

        $parts = BackupService::normalizeParts(BackupJobs::options($job));
        $report = new BackupReport(
            BackupReport::RESTORE,
            (string) $job['archive'],
            ArchiveName::isEncrypted((string) $job['archive']),
        );
        $report->setSafetyArchive((string) $safety['archive']);
        try {
            $this->service->restore($path, $passphrase, $this->install, $parts, $report);
        } catch (Throwable $e) {
            throw new \RuntimeException(
                $e->getMessage() . "\nDer vorherige Stand liegt in {$safety['archive']} und lässt sich einspielen.",
                0,
                $e,
            );
        }
        if ($parts['database']) {
            // Die eingespielten Einstellungen tragen den alten Zeitpunkt: nicht sofort nachholen.
            $this->settings->markScheduledRun(new DateTimeImmutable());
            $ended = $this->endSessions();
            if ($ended > 0) {
                $report->note("{$ended} Anmeldungen beendet; bitte neu anmelden.");
            }
        }
        $this->events->record(
            Severity::Warning,
            'Backup',
            'TX9-5101',
            'Sicherung ' . $job['archive'] . ' eingespielt'
                . ($report->warnings() === [] ? '.' : ', ' . count($report->warnings()) . ' Hinweis(e) im Bericht.'),
        );

        return ['message' => $report->summary()];
    }

    /**
     * Nach dem Einspielen gehören Konten-IDs evtl. anderen Personen: alle
     * Sitzungen beenden. Nur als root und nur Dateien sess_* im Sitzungsverzeichnis.
     */
    private function endSessions(): int
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0 || !is_dir($this->paths->sessionDir)) {
            return 0;
        }
        $count = 0;
        foreach (glob($this->paths->sessionDir . '/sess_*') ?: [] as $file) {
            if (is_file($file) && @unlink($file)) {
                $count++;
            }
        }

        return $count;
    }
}
