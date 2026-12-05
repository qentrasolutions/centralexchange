<?php

declare(strict_types=1);

namespace Cenx\Fax;

use Cenx\Asterisk\FaxGenerator;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Mail\Mailer;
use Cenx\Mail\MailSettings;
use Cenx\Mail\Message;
use Cenx\Pbx\PbxEngine;
use Cenx\Settings\SettingsRepository;
use PDO;
use Throwable;

/**
 * Faxe annehmen und versenden.
 *
 *   queue()           Sendeauftrag aus PDF anlegen (Webclient, Mail-to-Fax)
 *   run()             minütlich per „bin/cenx fax:run“:
 *     importReceived  empfangene Faxe aus dem Eingangsverzeichnis übernehmen, als PDF
 *                     ablegen und an die Box mailen
 *     collect         Ergebnisse laufender Sendungen auswerten, Wiederholung planen
 *     dispatch        fällige Aufträge über Asterisk starten (höchstens „parallel“)
 *     cleanup         Faxe nach Ablauf der Aufbewahrungsfrist löschen
 *
 * Dateien: Asterisk schreibt in <spool>/in und liest/schreibt <spool>/out (siehe
 * FaxGenerator); die PDFs liegen im Archiv als in-<id>.pdf bzw. out-<id>.pdf.
 */
final class FaxService
{
    /** Ohne Rückmeldung von Asterisk gilt ein Wählversuch nach dieser Zeit als gescheitert. */
    private const NO_ANSWER_SECONDS = 180;
    /** Längste Übertragung nach der Annahme */
    private const TRANSFER_SECONDS = 5400;
    /** Wie lange auf das Ergebnis der Sendeseite gewartet wird, wenn die Wählseite schon fertig ist */
    private const RESULT_GRACE_SECONDS = 120;
    /** Größe einer hochgeladenen PDF-Datei */
    public const MAX_UPLOAD_BYTES = 20 * 1024 * 1024;
    /** Seiten je Fax */
    public const MAX_PAGES = 100;

    private readonly FaxJobs $jobs;

    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly FaxConverter $converter,
        private readonly PbxEngine $engine,
        private readonly string $spool,
        private readonly string $archive,
        private readonly EventLog $events,
        private readonly ?Mailer $mailer = null,
        private readonly string $appName = 'CENX',
    ) {
        $this->jobs = new FaxJobs($pdo);
    }

    public function jobs(): FaxJobs
    {
        return $this->jobs;
    }

    public function config(): FaxSettings
    {
        return FaxSettings::fromSettings($this->settings->all());
    }

    public function archivePath(array $job): ?string
    {
        $file = (string) ($job['file'] ?? '');
        if ($file === '' || !preg_match('/^(in|out)-[0-9]+\.(pdf|tif)$/', $file)) {
            return null;
        }
        $path = $this->archive . '/' . $file;

        return is_file($path) ? $path : null;
    }

    /**
     * Dateiname für Download und E-Mail-Anhang.
     */
    public static function downloadName(array $job): string
    {
        $time = strtotime((string) $job['created_at'] . ' UTC') ?: time();
        $number = (string) preg_replace('/[^0-9+]/', '', (string) $job['remote_number']);

        return 'Fax-' . date('Y-m-d-His', $time) . ($number !== '' ? '-' . $number : '') . '.pdf';
    }

    // ---------------------------------------------------------------- Versand

    /**
     * Legt einen Sendeauftrag an: PDF(s) in ein Fax-TIFF umwandeln, das Original
     * als PDF ins Archiv, Versand beim nächsten fax:run.
     *
     * @param list<string> $pdfs Pfade, in dieser Reihenfolge
     * @return int ID des Auftrags
     * @throws FaxException|\InvalidArgumentException
     */
    public function queue(
        int $boxId,
        ?int $userId,
        string $number,
        array $pdfs,
        string $source = 'web',
        string $originalName = '',
    ): int {
        $box = $this->jobs->box($boxId);
        if ($box === null) {
            throw new FaxException(t('Die Faxbox gibt es nicht mehr.'));
        }
        if ((int) $box['may_send'] !== 1) {
            throw new FaxException(t('Aus der Faxbox „{name}“ darf nicht gesendet werden.', ['name' => $box['name']]));
        }
        $number = FaxSettings::dialNumber($number);
        foreach ($pdfs as $pdf) {
            if (!is_file($pdf) || filesize($pdf) > self::MAX_UPLOAD_BYTES) {
                throw new FaxException(t('Die PDF-Datei ist größer als 20 MB.'));
            }
        }
        $this->ensureDirectories();
        $config = $this->config();
        $this->pdo->prepare(
            'INSERT INTO fax_jobs (direction, status, box_id, user_id, source, remote_number, original_name,'
            . ' max_attempts, next_attempt_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
        )->execute([
            FaxJobs::OUT,
            FaxJobs::QUEUED,
            $boxId,
            $userId,
            in_array($source, ['web', 'mail'], true) ? $source : 'web',
            $number,
            mb_substr(basename($originalName), 0, 255),
            $config->maxAttempts,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $tiff = $this->outTiff($id);
        try {
            $pages = $this->converter->pdfToTiff($pdfs, $tiff);
            if ($pages > self::MAX_PAGES) {
                throw new FaxException(t('Ein Fax hat höchstens {max} Seiten.', ['max' => self::MAX_PAGES]));
            }
            @chmod($tiff, 0640);
            // Im Archiv liegt genau das, was gesendet wird
            $this->converter->tiffToPdf($tiff, $this->archive . '/out-' . $id . '.pdf');
        } catch (Throwable $e) {
            @unlink($tiff);
            @unlink($this->archive . '/out-' . $id . '.pdf');
            $this->pdo->prepare('DELETE FROM fax_jobs WHERE id = ?')->execute([$id]);
            throw $e;
        }
        $this->pdo->prepare('UPDATE fax_jobs SET pages = ?, file = ? WHERE id = ?')
            ->execute([$pages, 'out-' . $id . '.pdf', $id]);

        return $id;
    }

    /**
     * Wartende oder zur Wiederholung geplante Sendung abbrechen.
     */
    public function cancel(int $id): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE fax_jobs SET status = 'cancelled', completed_at = UTC_TIMESTAMP(), next_attempt_at = NULL"
            . " WHERE id = ? AND direction = 'out' AND status IN ('queued', 'retry')",
        );
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            throw new FaxException(t('Das Fax wird gerade gesendet oder ist schon fertig.'));
        }
        @unlink($this->outTiff($id));
    }

    /**
     * Fehlgeschlagene oder abgebrochene Sendung erneut senden (alle Versuche von vorn).
     */
    public function retry(int $id): void
    {
        $job = $this->jobs->find($id);
        if (
            $job === null || $job['direction'] !== FaxJobs::OUT
            || !in_array($job['status'], [FaxJobs::FAILED, FaxJobs::CANCELLED], true)
        ) {
            throw new FaxException(t('Nur fehlgeschlagene oder abgebrochene Sendungen lassen sich wiederholen.'));
        }
        $pdf = $this->archivePath($job);
        if ($pdf === null) {
            throw new FaxException(t('Das Dokument zu diesem Fax ist nicht mehr vorhanden.'));
        }
        $this->ensureDirectories();
        $this->converter->pdfToTiff([$pdf], $this->outTiff($id));
        @chmod($this->outTiff($id), 0640);
        $this->pdo->prepare(
            "UPDATE fax_jobs SET status = 'queued', attempts = 0, max_attempts = ?, error = '',"
            . ' next_attempt_at = UTC_TIMESTAMP(), completed_at = NULL, started_at = NULL WHERE id = ?',
        )->execute([$this->config()->maxAttempts, $id]);
    }

    // ------------------------------------------------------------- Dienst

    /**
     * @return array{received: int, sent: int, failed: int, retry: int, started: int, deleted: int}
     */
    public function run(?int $now = null): array
    {
        $now ??= time();
        $result = ['received' => 0, 'sent' => 0, 'failed' => 0, 'retry' => 0, 'started' => 0, 'deleted' => 0];
        if (!is_dir($this->spool)) {
            return $result;
        }
        $result = $this->importReceived($now) + $result;
        foreach ($this->collect($now) as $outcome) {
            $result[$outcome]++;
        }
        $result['started'] = $this->dispatch($now);
        $result['deleted'] = $this->cleanup($now);

        return $result;
    }

    /**
     * @return array{received: int, failed: int}
     */
    public function importReceived(?int $now = null): array
    {
        $now ??= time();
        $count = ['received' => 0, 'failed' => 0];
        $dir = FaxGenerator::inDir($this->spool);
        $files = glob($dir . '/fax-*.txt') ?: [];
        // Faxe ohne Ergebnisdatei (Asterisk abgestürzt) nach zwei Stunden trotzdem übernehmen
        foreach (glob($dir . '/fax-*.tif') ?: [] as $tiff) {
            $metaFile = substr($tiff, 0, -4) . '.txt';
            if (!is_file($metaFile) && $now - (int) filemtime($tiff) >= 7200) {
                $files[] = $metaFile;
            }
        }
        foreach ($files as $metaFile) {
            $callId = basename($metaFile, '.txt');
            if (!preg_match('/^fax-[0-9]+-[0-9.]+$/', $callId)) {
                continue;
            }
            $meta = is_file($metaFile) ? self::readMeta($metaFile) : [];
            // Ohne „end“ läuft das Fax noch; bleibt die Datei liegen, war Asterisk weg
            if (is_file($metaFile) && !isset($meta['end']) && $now - (int) filemtime($metaFile) < 7200) {
                continue;
            }
            $tiff = $dir . '/' . $callId . '.tif';
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM fax_jobs WHERE call_id = ?');
            $stmt->execute([$callId]);
            if ((int) $stmt->fetchColumn() > 0) {
                @unlink($metaFile);
                @unlink($tiff);
                continue;
            }
            $count[$this->importOne($callId, $meta, $tiff) ? 'received' : 'failed']++;
            @unlink($metaFile);
            @unlink($tiff);
        }

        return $count;
    }

    /**
     * @param array<string, string> $meta
     */
    private function importOne(string $callId, array $meta, string $tiff): bool
    {
        $boxId = (int) ($meta['box'] ?? 0);
        $box = $boxId > 0 ? $this->jobs->box($boxId) : null;
        $ok = ($meta['status'] ?? '') === 'SUCCESS' && is_file($tiff) && filesize($tiff) > 0;
        $error = $ok ? '' : self::faxError($meta, is_file($tiff));
        $pages = (int) ($meta['pages'] ?? 0);
        if ($ok && $pages === 0) {
            $pages = TiffInfo::pages($tiff);
        }
        $this->pdo->prepare(
            'INSERT INTO fax_jobs (direction, status, box_id, source, remote_number, remote_station, pages, bitrate,'
            . ' call_id, attempts, error, completed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, UTC_TIMESTAMP())',
        )->execute([
            FaxJobs::IN,
            $ok ? FaxJobs::RECEIVED : FaxJobs::FAILED,
            $box === null ? null : $boxId,
            'phone',
            self::clean($meta['number'] ?? '', '/[^0-9+]/', 32),
            self::clean($meta['station'] ?? '', '/[^A-Za-z0-9+ ]/', 64),
            $pages,
            ctype_digit($meta['bitrate'] ?? '') ? (int) $meta['bitrate'] : null,
            $callId,
            mb_substr($error, 0, 255),
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $boxName = $box === null ? '?' : (string) $box['name'];
        if (!$ok) {
            $this->events->record(Severity::Warning, 'Fax', 'CENX-7101', sprintf(
                'Faxempfang für %s von %s fehlgeschlagen: %s',
                $boxName,
                ($meta['number'] ?? '') !== '' ? $meta['number'] : 'unbekannt',
                $error,
            ));
            if (is_file($tiff) && filesize($tiff) > 0) {
                // Teilweise empfangene Seiten trotzdem aufheben
                $this->storeReceived($id, $tiff);
            }

            return false;
        }
        if (!$this->storeReceived($id, $tiff)) {
            return false;
        }
        $job = $this->jobs->find($id);
        if ($job !== null && $box !== null) {
            $this->mailReceived($job, $box);
        }

        return true;
    }

    /**
     * TIFF als PDF ins Archiv; gelingt die Umwandlung nicht, bleibt das TIFF.
     */
    private function storeReceived(int $id, string $tiff): bool
    {
        $this->ensureDirectories();
        $pdf = 'in-' . $id . '.pdf';
        try {
            $this->converter->tiffToPdf($tiff, $this->archive . '/' . $pdf);
            $this->pdo->prepare('UPDATE fax_jobs SET file = ? WHERE id = ?')->execute([$pdf, $id]);

            return true;
        } catch (FaxException $e) {
            $copy = 'in-' . $id . '.tif';
            if (@copy($tiff, $this->archive . '/' . $copy)) {
                $this->pdo->prepare('UPDATE fax_jobs SET file = ? WHERE id = ?')->execute([$copy, $id]);
            }
            $this->pdo->prepare("UPDATE fax_jobs SET error = ? WHERE id = ?")
                ->execute([mb_substr($e->getMessage(), 0, 255), $id]);
            $this->events->record(Severity::Error, 'Fax', 'CENX-7102', $e->getMessage());

            return false;
        }
    }

    /**
     * Ergebnisse laufender Sendungen.
     *
     * @return list<'sent'|'failed'|'retry'>
     */
    public function collect(?int $now = null): array
    {
        $now ??= time();
        $outcomes = [];
        $out = FaxGenerator::outDir($this->spool);
        $rows = $this->pdo->query("SELECT * FROM fax_jobs WHERE direction = 'out' AND status = 'sending'")->fetchAll();
        foreach ($rows as $job) {
            $id = (int) $job['id'];
            $jobFile = $out . '/job-' . $id . '.txt';
            $dialFile = $out . '/dial-' . $id . '.txt';
            $result = is_file($jobFile) ? self::readMeta($jobFile) : [];
            $dial = is_file($dialFile) ? self::readMeta($dialFile) : null;
            $started = strtotime((string) $job['started_at'] . ' UTC') ?: $now;
            $outcome = null;

            if (isset($result['end'])) {
                if (($result['status'] ?? '') === 'SUCCESS') {
                    $outcome = $this->succeeded($job, $result);
                } else {
                    $outcome = $this->attemptFailed($job, self::faxError($result, true), $now);
                }
            } elseif ($dial !== null && !isset($result['answered'])) {
                $outcome = $this->attemptFailed($job, self::dialError($dial['dialstatus'] ?? ''), $now);
            } elseif ($dial !== null && $now - (int) filemtime($dialFile) > self::RESULT_GRACE_SECONDS) {
                $outcome = $this->attemptFailed($job, t('Verbindung während der Übertragung getrennt.'), $now);
            } elseif (!isset($result['answered']) && $now - $started > self::NO_ANSWER_SECONDS) {
                $outcome = $this->attemptFailed($job, t('Keine Verbindung zustande gekommen.'), $now);
            } elseif ($now - $started > self::TRANSFER_SECONDS) {
                $outcome = $this->attemptFailed($job, t('Zeitüberschreitung bei der Übertragung.'), $now);
            }
            if ($outcome !== null) {
                @unlink($jobFile);
                @unlink($dialFile);
                $outcomes[] = $outcome;
            }
        }

        return $outcomes;
    }

    /**
     * @param array<string, mixed> $job
     * @param array<string, string> $result
     */
    private function succeeded(array $job, array $result): string
    {
        $id = (int) $job['id'];
        $this->pdo->prepare(
            "UPDATE fax_jobs SET status = 'sent', error = '', completed_at = UTC_TIMESTAMP(), next_attempt_at = NULL,"
            . ' remote_station = ?, bitrate = ?, pages = IF(? > 0, ?, pages) WHERE id = ?',
        )->execute([
            self::clean($result['station'] ?? '', '/[^A-Za-z0-9+ ]/', 64),
            ctype_digit($result['bitrate'] ?? '') ? (int) $result['bitrate'] : null,
            (int) ($result['pages'] ?? 0),
            (int) ($result['pages'] ?? 0),
            $id,
        ]);
        @unlink($this->outTiff($id));
        $fresh = $this->jobs->find($id);
        if ($fresh !== null && $fresh['source'] === 'mail') {
            $this->mailReport($fresh);
        }

        return 'sent';
    }

    /**
     * @param array<string, mixed> $job
     */
    private function attemptFailed(array $job, string $error, int $now): string
    {
        $id = (int) $job['id'];
        if ((int) $job['attempts'] < (int) $job['max_attempts']) {
            $this->pdo->prepare(
                "UPDATE fax_jobs SET status = 'retry', error = ?, next_attempt_at = ? WHERE id = ?",
            )->execute([
                mb_substr($error, 0, 255),
                gmdate('Y-m-d H:i:s', $now + 60 * $this->config()->retryMinutes),
                $id,
            ]);

            return 'retry';
        }
        $this->pdo->prepare(
            "UPDATE fax_jobs SET status = 'failed', error = ?, completed_at = UTC_TIMESTAMP(), next_attempt_at = NULL"
            . ' WHERE id = ?',
        )->execute([mb_substr($error, 0, 255), $id]);
        @unlink($this->outTiff($id));
        $this->events->record(Severity::Warning, 'Fax', 'CENX-7103', sprintf(
            'Fax an %s nach %d Versuch(en) nicht gesendet: %s',
            $job['remote_number'],
            (int) $job['attempts'],
            $error,
        ));
        $fresh = $this->jobs->find($id);
        if ($fresh !== null) {
            $this->mailReport($fresh);
        }

        return 'failed';
    }

    /**
     * Fällige Aufträge starten.
     */
    public function dispatch(?int $now = null): int
    {
        $now ??= time();
        $config = $this->config();
        $running = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM fax_jobs WHERE direction = 'out' AND status = 'sending'",
        )->fetchColumn();
        $free = $config->parallel - $running;
        if ($free <= 0) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            "SELECT * FROM fax_jobs WHERE direction = 'out' AND status IN ('queued', 'retry')"
            . ' AND next_attempt_at <= ? ORDER BY next_attempt_at, id LIMIT ' . $free,
        );
        $stmt->execute([gmdate('Y-m-d H:i:s', $now)]);
        $due = $stmt->fetchAll();
        // Ohne Verbindung zu Asterisk nichts starten und keinen Versuch verbrauchen
        if ($due === [] || !$this->engine->status()->connected) {
            return 0;
        }
        $started = 0;
        foreach ($due as $job) {
            $id = (int) $job['id'];
            $box = $job['box_id'] === null ? null : $this->jobs->box((int) $job['box_id']);
            if ($box === null || !is_file($this->outTiff($id))) {
                $this->finalFailure($id, $box === null
                    ? t('Die Faxbox gibt es nicht mehr.')
                    : t('Das Dokument zu diesem Fax ist nicht mehr vorhanden.'));
                continue;
            }
            $out = FaxGenerator::outDir($this->spool);
            @unlink($out . '/job-' . $id . '.txt');
            @unlink($out . '/dial-' . $id . '.txt');
            $number = (string) $job['remote_number'];
            $boxId = (int) $box['id'];
            $callerNumber = (string) ($box['caller_id'] ?? '') !== ''
                ? (string) $box['caller_id']
                : (string) ($box['number'] ?? '');
            $this->pdo->prepare(
                "UPDATE fax_jobs SET status = 'sending', attempts = attempts + 1, started_at = ? WHERE id = ?",
            )->execute([gmdate('Y-m-d H:i:s', $now), $id]);
            try {
                $this->engine->originate(
                    "Local/{$id}-{$number}@cenx-faxdial-{$boxId}",
                    'cenx-faxout-' . $boxId,
                    (string) $id,
                    '"' . str_replace(['"', '\\'], '', (string) $box['name']) . '" <' . $callerNumber . '>',
                    60,
                );
            } catch (Throwable $e) {
                $fresh = $this->jobs->find($id);
                if ($fresh !== null) {
                    $this->attemptFailed($fresh, t('Asterisk konnte den Anruf nicht starten: {error}', [
                        'error' => $e->getMessage(),
                    ]), $now);
                }
                continue;
            }
            $started++;
        }

        return $started;
    }

    private function finalFailure(int $id, string $error): void
    {
        $this->pdo->prepare(
            "UPDATE fax_jobs SET status = 'failed', error = ?, completed_at = UTC_TIMESTAMP(), next_attempt_at = NULL"
            . ' WHERE id = ?',
        )->execute([$error, $id]);
    }

    /**
     * Faxe nach Ablauf der Aufbewahrungsfrist löschen (0 = behalten).
     */
    public function cleanup(?int $now = null): int
    {
        $now ??= time();
        $days = $this->config()->keepDays;
        if ($days <= 0) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            "SELECT id, file FROM fax_jobs WHERE created_at < ? AND status NOT IN ('queued', 'sending', 'retry')",
        );
        $stmt->execute([gmdate('Y-m-d H:i:s', $now - $days * 86400)]);
        $deleted = 0;
        foreach ($stmt->fetchAll() as $row) {
            $path = $this->archivePath($row);
            if ($path !== null) {
                @unlink($path);
            }
            $this->pdo->prepare('DELETE FROM fax_jobs WHERE id = ?')->execute([(int) $row['id']]);
            $deleted++;
        }

        return $deleted;
    }

    // --------------------------------------------------------------- E-Mail

    /**
     * Empfangenes Fax als PDF an die Adressen der Box (und auf Wunsch der Mitglieder).
     *
     * @param array<string, mixed> $job
     * @param array<string, mixed> $box
     */
    private function mailReceived(array $job, array $box): void
    {
        $path = $this->archivePath($job);
        if ($this->mailer === null || $path === null) {
            return;
        }
        $recipients = MailSettings::parseRecipients((string) $box['email']);
        if ((int) ($box['notify_members'] ?? 0) === 1) {
            $stmt = $this->pdo->prepare(
                'SELECT COALESCE(NULLIF(e.email, \'\'), u.email) FROM fax_box_members m'
                . ' JOIN extensions e ON e.id = m.extension_id LEFT JOIN users u ON u.id = e.user_id'
                . ' WHERE m.fax_box_id = ?',
            );
            $stmt->execute([(int) $box['id']]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $address) {
                if (is_string($address) && $address !== '') {
                    $recipients[] = $address;
                }
            }
        }
        $recipients = array_values(array_unique(array_filter($recipients, MailSettings::isAddress(...))));
        if ($recipients === []) {
            return;
        }
        $from = (string) $job['remote_number'] !== '' ? (string) $job['remote_number'] : t('unbekannt');
        $message = new Message(
            t('Fax von {from} an {box} ({pages} Seiten)', [
                'from' => $from,
                'box' => $box['name'],
                'pages' => (int) $job['pages'],
            ]),
            t(
                "Neues Fax für {box}.\n\nVon: {from}\nKennung: {station}\nSeiten: {pages}\nEmpfangen: {time}\n\n"
                    . "Das Fax hängt als PDF an und liegt auch im Webclient unter „Fax“.\n\n-- \n{app}\n",
                [
                    'box' => $box['name'],
                    'from' => $from,
                    'station' => (string) $job['remote_station'] !== '' ? $job['remote_station'] : '-',
                    'pages' => (int) $job['pages'],
                    'time' => self::localTime((string) $job['created_at']),
                    'app' => $this->appName,
                ],
            ),
        );
        foreach ($recipients as $address) {
            $message->to($address);
        }
        $message->attach(self::downloadName($job), (string) file_get_contents($path), 'application/pdf');
        try {
            if ($this->mailer->enqueue($message)) {
                $this->pdo->prepare('UPDATE fax_jobs SET mailed = 1 WHERE id = ?')->execute([(int) $job['id']]);
            }
        } catch (Throwable $e) {
            $this->events->record(Severity::Warning, 'Fax', 'CENX-7104', 'Fax per E-Mail: ' . $e->getMessage());
        }
    }

    /**
     * Sendebericht an den Absender: bei Mail-to-Fax immer, sonst nur bei Fehlschlag.
     *
     * @param array<string, mixed> $job
     */
    private function mailReport(array $job): void
    {
        $address = (string) ($job['user_email'] ?? '');
        if ($this->mailer === null || !MailSettings::isAddress($address)) {
            return;
        }
        $ok = $job['status'] === FaxJobs::SENT;
        $message = (new Message(
            $ok
                ? t('Fax an {number} gesendet ({pages} Seiten)', [
                    'number' => $job['remote_number'],
                    'pages' => (int) $job['pages'],
                ])
                : t('Fax an {number} nicht gesendet', ['number' => $job['remote_number']]),
            t(
                "Faxbox: {box}\nEmpfänger: {number}\nDokument: {name}\nSeiten: {pages}\nVersuche: {attempts}\n"
                    . "Ergebnis: {result}\n\n-- \n{app}\n",
                [
                    'box' => (string) ($job['box_name'] ?? '-'),
                    'number' => $job['remote_number'],
                    'name' => (string) $job['original_name'] !== '' ? $job['original_name'] : '-',
                    'pages' => (int) $job['pages'],
                    'attempts' => (int) $job['attempts'],
                    'result' => $ok ? t('gesendet') : (string) $job['error'],
                    'app' => $this->appName,
                ],
            ),
        ))->to($address);
        try {
            $this->mailer->enqueue($message);
        } catch (Throwable $e) {
            $this->events->record(
                Severity::Warning,
                'Fax',
                'CENX-7104',
                'Sendebericht per E-Mail: ' . $e->getMessage(),
            );
        }
    }

    // ---------------------------------------------------------------- Hilfen

    private function outTiff(int $id): string
    {
        return FaxGenerator::outDir($this->spool) . '/job-' . $id . '.tif';
    }

    private function ensureDirectories(): void
    {
        foreach ([$this->archive, FaxGenerator::outDir($this->spool)] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
                throw new FaxException(t('Das Verzeichnis {dir} fehlt oder ist nicht beschreibbar.', ['dir' => $dir]));
            }
        }
    }

    /**
     * „name=wert|name=wert…“ (oder je Zeile), wie sie der Wählplan mit FILE() schreibt.
     *
     * @return array<string, string>
     */
    public static function readMeta(string $path): array
    {
        $meta = [];
        $content = @file_get_contents($path, false, null, 0, 65536);
        foreach (preg_split('/[|\r\n]+/', (string) $content) ?: [] as $line) {
            $pos = strpos($line, '=');
            if ($pos !== false) {
                $meta[trim(substr($line, 0, $pos))] = trim(substr($line, $pos + 1));
            }
        }

        return $meta;
    }

    private static function clean(string $value, string $pattern, int $max): string
    {
        return mb_substr(trim((string) preg_replace($pattern, '', $value)), 0, $max);
    }

    /**
     * @param array<string, string> $meta
     */
    public static function faxError(array $meta, bool $hasFile): string
    {
        $error = (string) ($meta['error'] ?? '');
        if (($meta['status'] ?? '') === '' && !$hasFile) {
            return t('Anruf beendet, bevor ein Fax übertragen wurde.');
        }

        return match (true) {
            $error === '' || $error === 'NO_ERROR' => t('Übertragung fehlgeschlagen.'),
            str_contains($error, 'NEGOTIATION') || str_contains($error, 'T30_ERR_RETRYDCN')
                || str_contains($error, 'INCOMPATIBLE')
                => t('Gegenstelle ist kein Faxgerät oder nicht kompatibel ({error}).', ['error' => $error]),
            default => t('Übertragung fehlgeschlagen ({error}).', ['error' => $error]),
        };
    }

    public static function dialError(string $status): string
    {
        return match ($status) {
            'BUSY' => t('Besetzt.'),
            'NOANSWER', 'CANCEL' => t('Keine Annahme.'),
            'CONGESTION' => t('Nummer nicht erreichbar oder Leitung überlastet.'),
            'CHANUNAVAIL' => t('Kein Trunk erreichbar.'),
            '' => t('Wahl nicht möglich: Berechtigung, Sperre oder kein Trunk.'),
            default => t('Verbindung fehlgeschlagen ({status}).', ['status' => $status]),
        };
    }

    private static function localTime(string $utc): string
    {
        $time = strtotime($utc . ' UTC');

        return $time === false ? $utc : date('d.m.Y H:i', $time);
    }
}
