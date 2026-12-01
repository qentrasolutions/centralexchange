<?php

declare(strict_types=1);

namespace Cenx\Backup;

use Cenx\Backup\Target\TargetRepository;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Installer\InstallState;
use DateTimeImmutable;
use Throwable;

/**
 * Backup-Dienst: läuft minütlich als root (Cron, siehe deploy/cron/cenx-backup),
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
     * Erstellt sofort eine Sicherung (bin/cenx backup:create) und protokolliert sie als Auftrag.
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

        try {
            $result = $job['type'] === 'restore' ? $this->restore($job) : $this->backup($job);
            $this->jobs->finish($id, true, $result['message'], $result['archive'] ?? null, $result['size'] ?? null);
            ($this->log)("Auftrag {$id} erledigt: {$result['message']}");

            return ['status' => 'done'] + $result + $job;
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $this->jobs->finish($id, false, $message);
            $this->events->record(
                Severity::Error,
                'Backup',
                $job['type'] === 'restore' ? 'CENX-5102' : 'CENX-5002',
                ($job['type'] === 'restore' ? 'Wiederherstellung' : 'Sicherung') . ' fehlgeschlagen: ' . $message,
            );
            ($this->log)("Auftrag {$id} fehlgeschlagen: {$message}");

            return ['status' => 'failed', 'message' => $message] + $job;
        }
    }

    /**
     * @param array<string, mixed> $job
     * @return array{message: string, archive: string, size: int}
     */
    private function backup(array $job): array
    {
        $archive = $this->service->create();
        $lines = [sprintf(
            'Sicherung %s erstellt (%s%s).',
            $archive['name'],
            format_bytes($archive['size']),
            $archive['encrypted'] ? ', verschlüsselt' : '',
        )];
        $failed = [];

        if ((bool) $job['upload']) {
            $path = (string) $this->service->localPath($archive['name']);
            foreach ($this->targets->enabled() as $target) {
                try {
                    $connection = $this->targets->connect($target);
                    $connection->upload($path, $archive['name']);
                    $removed = 0;
                    foreach (ArchiveName::expired($connection->list(), (int) $target['keep_count']) as $old) {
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
                'CENX-5003',
                'Sicherung erstellt, Übertragung fehlgeschlagen: ' . implode(', ', $failed),
            );
        } else {
            $this->events->record(Severity::Info, 'Backup', 'CENX-5001', $lines[0]);
        }

        return ['message' => $message, 'archive' => $archive['name'], 'size' => $archive['size']];
    }

    /**
     * @param array<string, mixed> $job
     * @return array{message: string}
     */
    private function restore(array $job): array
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

        try {
            $notes = $this->service->restore($path, $passphrase, $this->install);
        } catch (Throwable $e) {
            throw new \RuntimeException(
                $e->getMessage() . "\nDer vorherige Stand liegt in {$safety['archive']} und lässt sich einspielen.",
                0,
                $e,
            );
        }
        array_unshift($notes, "Sicherheitskopie des vorherigen Stands: {$safety['archive']}.");
        // Die eingespielten Einstellungen tragen den alten Zeitpunkt: nicht sofort nachholen.
        $this->settings->markScheduledRun(new DateTimeImmutable());

        $ended = $this->endSessions();
        if ($ended > 0) {
            $notes[] = "{$ended} Anmeldungen beendet; bitte neu anmelden.";
        }
        $this->events->record(
            Severity::Warning,
            'Backup',
            'CENX-5101',
            'Sicherung ' . $job['archive'] . ' eingespielt.'
        );

        return ['message' => implode("\n", $notes)];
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
