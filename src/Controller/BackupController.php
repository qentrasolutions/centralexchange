<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Backup\ArchiveCipher;
use Tx9\Backup\ArchiveName;
use Tx9\Backup\BackupFactory;
use Tx9\Backup\BackupService;
use Tx9\Backup\Retention;
use Tx9\Backup\Schedule;
use Tx9\Backup\Target\TargetRepository;
use Tx9\Backup\Target\TargetTypes;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\View\View;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

/**
 * Backup und Wiederherstellung (F-ADM-05): Sicherungen erstellen, herunterladen,
 * hochladen und einspielen, Zeitplan, Verschlüsselung und Speicherziele.
 *
 * Sichern und Einspielen erledigt der Backup-Dienst (bin/tx9 backup:worker, root);
 * das Webinterface legt nur Aufträge an. Alles hier dürfen nur Systemadministratoren,
 * weil Sicherungen sämtliche Zugangsdaten der Anlage enthalten.
 */
final class BackupController
{
    /** Ohne Lebenszeichen des Dienstes seit so vielen Sekunden gilt er als nicht eingerichtet. */
    private const WORKER_TIMEOUT = 180;

    private readonly BackupService $service;

    public function __construct(
        private readonly BackupFactory $backup,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
        $this->service = $backup->service(false);
    }

    public function show(Request $request, User $user, ?string $notice = null, ?string $error = null): Response
    {
        $now = new DateTimeImmutable();
        $schedule = $this->backup->settings->schedule();
        $seen = $this->backup->settings->workerSeenAt();
        $targets = $this->backup->targets->all();

        return new Response($this->view->render('backup', [
            'title' => t('Backup und Wiederherstellung'),
            'canEdit' => $user->role === Role::SystemAdmin,
            'notice' => $notice ?? $this->noticeFromQuery($request),
            'error' => $error,
            'archives' => $this->service->localArchives(),
            'jobs' => $this->backup->jobs->latest(15),
            'pending' => $this->backup->jobs->hasPending(),
            'workerOk' => $seen !== null && $now->getTimestamp() - $seen->getTimestamp() < self::WORKER_TIMEOUT,
            'workerSeen' => $seen,
            'schedule' => $schedule,
            'nextRun' => $schedule->nextSlot($now),
            'timezone' => Schedule::serverTimezone()->getName(),
            'keepLocal' => $this->backup->settings->keepLocal(),
            'retention' => $this->backup->settings->localRetention(),
            'targetRetention' => TargetRepository::retention(...),
            'includeFax' => $this->backup->settings->includeFax(),
            'verifyAfter' => $this->backup->settings->verifyAfterBackup(),
            'includeVoicemail' => $this->backup->settings->includeVoicemail(),
            'includeRecordings' => $this->backup->settings->includeRecordings(),
            'includeCdr' => $this->backup->settings->includeCdr(),
            'encrypted' => $this->backup->settings->hasPassphrase(),
            'targets' => $targets,
            'targetTypes' => TargetTypes::all(),
            'describe' => TargetRepository::describe(...),
            'uploadLimit' => $this->uploadLimit(),
            'archiveDir' => $this->backup->paths->archiveDir,
        ], 'layout'));
    }

    /** Für die automatische Aktualisierung, solange ein Auftrag läuft. */
    public function status(Request $request, User $user): Response
    {
        return Response::json(['pending' => $this->backup->jobs->hasPending()]);
    }

    public function run(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $upload = $request->input('upload') === '1';
        $id = $this->backup->jobs->enqueue('backup', 'manual', $user->username, $upload);
        $this->audit->log($user->id, $user->username, 'backup.create', 'backup_job', (string) $id, [
            'upload' => $upload,
        ], $request->clientIp());

        return Response::redirect('/backup?notice=queued');
    }

    public function download(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $name = $request->query('name');
        $path = $this->service->localPath($name);
        if ($path === null || !is_readable($path)) {
            return new Response(t('Sicherung nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $this->audit->log($user->id, $user->username, 'backup.download', 'backup', $name, [], $request->clientIp());

        return Response::download($path, $name);
    }

    public function delete(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $name = $request->input('name');
        if (!$this->service->deleteLocal($name)) {
            return $this->show($request, $user, error: t('Sicherung konnte nicht gelöscht werden.'));
        }
        $this->audit->log($user->id, $user->username, 'backup.delete', 'backup', $name, [], $request->clientIp());

        return Response::redirect('/backup?notice=deleted');
    }

    public function confirmRestore(Request $request, User $user, ?string $error = null): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $name = $request->query('name') ?: $request->input('name');
        if ($this->service->localPath($name) === null) {
            return Response::redirect('/backup');
        }

        return new Response($this->view->render('backup-restore', [
            'title' => t('Sicherung einspielen'),
            'name' => $name,
            'encrypted' => ArchiveName::isEncrypted($name),
            'error' => $error,
            'parts' => $this->parts($request),
        ], 'layout'));
    }

    public function restore(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $name = $request->input('name');
        if ($this->service->localPath($name) === null) {
            return Response::redirect('/backup');
        }
        if ($request->input('confirm') !== '1') {
            return $this->confirmRestore($request, $user, t('Bitte bestätigen, dass der aktuelle Stand ersetzt wird.'));
        }
        $passphrase = $request->input('passphrase');
        if (ArchiveName::isEncrypted($name) && $passphrase === '') {
            return $this->confirmRestore($request, $user, t('Die Sicherung ist verschlüsselt: Passphrase angeben.'));
        }
        $parts = $this->parts($request);
        if (!in_array(true, $parts, true)) {
            return $this->confirmRestore($request, $user, t('Bitte mindestens einen Bereich zum Einspielen wählen.'));
        }

        $this->queueRestore($name, $passphrase, $user, $request, null, $parts);

        return Response::redirect('/backup?notice=restore');
    }

    /**
     * Sicherung prüfen lassen, ohne sie einzuspielen (Auftrag an den Backup-Dienst).
     */
    public function verify(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $name = $request->input('name');
        if ($this->service->localPath($name) === null) {
            return Response::redirect('/backup');
        }
        $passphrase = $request->input('passphrase');
        $id = $this->backup->jobs->enqueue(
            'verify',
            'manual',
            $user->username,
            false,
            $name,
            $passphrase === '' ? null : $this->backup->secrets->seal($passphrase),
        );
        $this->audit->log($user->id, $user->username, 'backup.verify', 'backup_job', (string) $id, [
            'archive' => $name,
        ], $request->clientIp());

        return Response::redirect('/backup?notice=verify');
    }

    /**
     * Wiederherstellungs- oder Prüfbericht eines Auftrags.
     */
    public function report(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $id = (int) $request->query('id');
        $job = $id > 0 ? $this->backup->jobs->find($id) : null;
        $report = $job === null ? null : $this->backup->jobs->report($id);
        if ($job === null || $report === null) {
            return new Response(t('Bericht nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return new Response($this->view->render('backup-report', [
            'title' => $report->kind === 'verify' ? t('Prüfbericht') : t('Wiederherstellungsbericht'),
            'job' => $job,
            'report' => $report,
            'timezone' => Schedule::serverTimezone()->getName(),
        ], 'layout'));
    }

    public function upload(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $file = $request->file('archive');
        if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return $this->show($request, $user, error: t('Bitte eine Sicherungsdatei auswählen.'));
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $message = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? t(
                    'Die Datei ist größer als erlaubt ({limit}). Große Sicherungen mit '
                    . 'bin/tx9 backup:restore auf dem Server einspielen.',
                    ['limit' => $this->uploadLimit()],
                )
                : t('Hochladen fehlgeschlagen (Fehler {code}).', ['code' => $file['error']]);

            return $this->show($request, $user, error: $message);
        }
        if ($request->input('confirm') !== '1') {
            return $this->show($request, $user, error: t('Bitte bestätigen, dass der aktuelle Stand ersetzt wird.'));
        }

        $encrypted = ArchiveCipher::isEncrypted($file['tmp_name']);
        if (!$encrypted && !self::isGzip($file['tmp_name'])) {
            return $this->show($request, $user, error: t('Die Datei ist keine TX9-Sicherung (.tar.gz, .tar.gz.enc).'));
        }
        $passphrase = $request->input('passphrase');
        if ($encrypted && $passphrase === '') {
            return $this->show($request, $user, error: t('Die Sicherung ist verschlüsselt: Passphrase angeben.'));
        }

        try {
            $this->service->ensureDirectories();
            $name = $this->service->uploadName($encrypted);
            $target = $this->backup->paths->archive($name);
            if (!$this->moveUpload($file['tmp_name'], $target)) {
                throw new RuntimeException(t('Datei konnte nicht gespeichert werden.'));
            }
            @chmod($target, 0640);
        } catch (RuntimeException $e) {
            return $this->show($request, $user, error: $e->getMessage());
        }

        $this->queueRestore($name, $passphrase, $user, $request, $file['name'], $this->parts($request));

        return Response::redirect('/backup?notice=restore');
    }

    public function saveSchedule(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $keep = $request->input('keep_local');
        if (!ctype_digit($keep) || (int) $keep < 1 || (int) $keep > 365) {
            return $this->show($request, $user, error: t('Aufbewahrung auf dem Server: 1 bis 365 Sicherungen.'));
        }
        $rules = [];
        foreach (
            ['keep_daily' => Retention::MAX_DAILY, 'keep_weekly' => Retention::MAX_WEEKLY,
            'keep_monthly' => Retention::MAX_MONTHLY] as $field => $max
        ) {
            $value = trim($request->input($field, '0'));
            $value = $value === '' ? '0' : $value;
            if (!ctype_digit($value) || (int) $value > $max) {
                return $this->show(
                    $request,
                    $user,
                    error: t('Aufbewahrung je Tag, Woche und Monat: 0 (aus) bis {max}.', ['max' => $max]),
                );
            }
            $rules[$field] = (int) $value;
        }
        try {
            $schedule = new Schedule(
                $request->input('schedule'),
                $request->input('time'),
                (int) $request->input('weekday', '7'),
                Schedule::serverTimezone(),
            );
        } catch (InvalidArgumentException $e) {
            return $this->show($request, $user, error: $e->getMessage());
        }

        $settings = $this->backup->settings;
        $settings->saveSchedule($schedule, new DateTimeImmutable());
        $settings->saveContents(
            (int) $keep,
            $request->input('include_voicemail') === '1',
            $request->input('include_recordings') === '1',
            $request->input('include_cdr') === '1',
            $request->input('include_fax') === '1',
            $request->input('verify') === '1',
        );
        $settings->saveRetention(
            new Retention((int) $keep, $rules['keep_daily'], $rules['keep_weekly'], $rules['keep_monthly']),
        );
        $this->audit->log($user->id, $user->username, 'backup.schedule', 'settings', 'backup', [
            'schedule' => $schedule->frequency,
            'time' => $schedule->time,
            'weekday' => $schedule->weekday,
            'keep_local' => (int) $keep,
        ] + $rules, $request->clientIp());

        return Response::redirect('/backup?notice=saved');
    }

    public function savePassphrase(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        if ($request->input('disable') === '1') {
            if ($this->hasRemoteTargets()) {
                return $this->show(
                    $request,
                    $user,
                    error: t('Solange Speicherziele eingerichtet sind, bleibt die Verschlüsselung Pflicht.'),
                );
            }
            $this->backup->settings->setPassphrase('');
            $this->audit->log($user->id, $user->username, 'backup.encryption_off', ip: $request->clientIp());

            return Response::redirect('/backup?notice=saved');
        }

        $passphrase = $request->input('passphrase');
        if (mb_strlen($passphrase) < 12) {
            return $this->show($request, $user, error: t('Die Passphrase muss mindestens 12 Zeichen lang sein.'));
        }
        if (!hash_equals($passphrase, $request->input('passphrase_repeat'))) {
            return $this->show($request, $user, error: t('Die beiden Eingaben der Passphrase stimmen nicht überein.'));
        }
        $this->backup->settings->setPassphrase($passphrase);
        $this->audit->log($user->id, $user->username, 'backup.encryption_on', ip: $request->clientIp());

        return Response::redirect('/backup?notice=passphrase');
    }

    public function editTarget(Request $request, User $user, ?string $error = null, ?array $values = null): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $id = (int) ($request->query('id') ?: $request->input('id'));
        $target = $id > 0 ? $this->backup->targets->find($id) : null;
        $type = $target['type'] ?? ($request->query('type') ?: $request->input('type'));
        if (!TargetTypes::exists($type)) {
            return Response::redirect('/backup');
        }

        return new Response($this->view->render('backup-target', [
            'title' => $target === null ? t('Speicherziel hinzufügen') : t('Speicherziel bearbeiten'),
            'target' => $target,
            'type' => $type,
            'spec' => TargetTypes::all()[$type],
            'values' => $values ?? $this->formValues($target),
            'error' => $error,
            'encrypted' => $this->backup->settings->hasPassphrase(),
        ], 'layout'));
    }

    public function saveTarget(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $id = (int) $request->input('id');
        $existing = $id > 0 ? $this->backup->targets->find($id) : null;
        if ($id > 0 && $existing === null) {
            return Response::redirect('/backup');
        }
        $input = $this->targetInput($request, $existing['type'] ?? $request->input('type'));

        try {
            if (!$this->backup->settings->hasPassphrase()) {
                throw new InvalidArgumentException(t(
                    'Bitte zuerst unter „Verschlüsselung“ eine Passphrase festlegen: Sicherungen enthalten alle '
                    . 'Zugangsdaten der Anlage und verlassen den Server nur verschlüsselt.',
                ));
            }
            $data = $this->backup->targets->validate($input, $existing);
            $id = $this->backup->targets->save($data, $existing === null ? null : $id);
        } catch (InvalidArgumentException | RuntimeException $e) {
            return $this->editTarget($request, $user, $e->getMessage(), $input);
        }
        $action = $existing === null ? 'backup.target_create' : 'backup.target_update';
        $this->audit->log($user->id, $user->username, $action, 'backup_target', (string) $id, [
            'name' => $data['name'],
            'type' => $data['type'],
        ], $request->clientIp());

        return Response::redirect('/backup?notice=target#targets');
    }

    public function deleteTarget(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $id = (int) $request->input('id');
        $target = $this->backup->targets->find($id);
        if ($target !== null) {
            $this->backup->targets->delete($id);
            $this->audit->log($user->id, $user->username, 'backup.target_delete', 'backup_target', (string) $id, [
                'name' => $target['name'],
            ], $request->clientIp());
        }

        return Response::redirect('/backup?notice=target_deleted#targets');
    }

    public function testTarget(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $target = $this->backup->targets->find((int) $request->input('id'));
        if ($target === null) {
            return Response::redirect('/backup');
        }
        try {
            $connection = $this->backup->targets->connect($target);
            $connection->test();
            $count = count($connection->list());
            $message = t(
                'Verbindung zu „{name}“ funktioniert. Dort liegen {count} Sicherung(en).',
                ['name' => $target['name'], 'count' => $count],
            );
            if ($target['type'] === 'directory') {
                $message .= ' ' . t('Geschrieben wird vom Backup-Dienst als root.');
            }

            return $this->show($request, $user, $message);
        } catch (RuntimeException $e) {
            $message = t(
                'Test von „{name}“ fehlgeschlagen: {error}',
                ['name' => $target['name'], 'error' => $e->getMessage()],
            );

            return $this->show($request, $user, error: $message);
        }
    }

    private function queueRestore(
        string $name,
        string $passphrase,
        User $user,
        Request $request,
        ?string $original = null,
        ?array $parts = null,
    ): void {
        $id = $this->backup->jobs->enqueue(
            'restore',
            'manual',
            $user->username,
            false,
            $name,
            $passphrase === '' ? null : $this->backup->secrets->seal($passphrase),
            $parts,
        );
        $this->audit->log($user->id, $user->username, 'backup.restore', 'backup_job', (string) $id, array_filter([
            'archive' => $name,
            'uploaded_as' => $original,
            'parts' => $parts === null ? null : array_keys(array_filter($parts)),
        ]), $request->clientIp());
    }

    /**
     * Gewählte Bereiche zum Einspielen (Formularfelder part_database …).
     *
     * @return array<string, bool>
     */
    private function parts(Request $request): array
    {
        $parts = [];
        foreach (BackupService::RESTORE_PARTS as $part) {
            $parts[$part] = $request->input('part_' . $part) === '1';
        }
        // Formulare ohne Auswahl (ältere Seiten, Kommandozeile): alles einspielen.
        return $request->input('parts') === '1' ? $parts : BackupService::normalizeParts(null);
    }

    private function deny(User $user): ?Response
    {
        if ($user->role === Role::SystemAdmin) {
            return null;
        }

        return new Response(t('Nur Systemadministratoren dürfen Sicherungen verwalten.'), 403, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }

    private function noticeFromQuery(Request $request): ?string
    {
        return match ($request->query('notice')) {
            'queued' => t('Sicherung beauftragt. Der Backup-Dienst beginnt innerhalb einer Minute.'),
            'restore' => t(
                'Wiederherstellung beauftragt. Der Backup-Dienst erstellt zuerst eine Sicherheitskopie und '
                . 'spielt dann die Sicherung ein. Danach ist eine neue Anmeldung nötig.',
            ),
            'verify' => t(
                'Prüfung beauftragt. Der Backup-Dienst entschlüsselt und prüft die Sicherung innerhalb einer '
                . 'Minute; der Bericht erscheint unter „Aufträge“.',
            ),
            'deleted' => t('Sicherung gelöscht.'),
            'saved' => t('Gespeichert.'),
            'passphrase' => t(
                'Passphrase gespeichert. Neue Sicherungen werden verschlüsselt. Bitte die Passphrase '
                . 'getrennt vom Server aufbewahren: ohne sie lässt sich eine Sicherung nicht einspielen.',
            ),
            'target' => t('Speicherziel gespeichert. Mit „Testen“ die Verbindung prüfen.'),
            'target_deleted' => t('Speicherziel entfernt. Bereits übertragene Sicherungen bleiben dort liegen.'),
            default => null,
        };
    }

    private function hasRemoteTargets(): bool
    {
        return $this->backup->targets->all() !== [];
    }

    /**
     * @return array<string, string>
     */
    private function targetInput(Request $request, string $type): array
    {
        $input = [
            'type' => $type,
            'name' => $request->input('name'),
            'enabled' => $request->input('enabled'),
            'keep_count' => $request->input('keep_count'),
            'keep_daily' => $request->input('keep_daily'),
            'keep_weekly' => $request->input('keep_weekly'),
            'keep_monthly' => $request->input('keep_monthly'),
        ];
        foreach (TargetTypes::all()[$type]['fields'] ?? [] as $field => $spec) {
            $input[$field] = $request->input($field);
        }

        return $input;
    }

    /**
     * @param array<string, mixed>|null $target
     * @return array<string, string>
     */
    private function formValues(?array $target): array
    {
        if ($target === null) {
            return ['name' => '', 'enabled' => '1', 'keep_count' => '7', 'keep_daily' => '14', 'keep_weekly' => '8',
                'keep_monthly' => '12'];
        }
        $values = [
            'name' => $target['name'],
            'enabled' => $target['enabled'] ? '1' : '0',
            'keep_count' => (string) $target['keep_count'],
            'keep_daily' => (string) $target['keep_daily'],
            'keep_weekly' => (string) $target['keep_weekly'],
            'keep_monthly' => (string) $target['keep_monthly'],
        ];
        foreach (TargetTypes::all()[$target['type']]['fields'] as $field => $spec) {
            // Geheimnisse nie zurück in das Formular schreiben.
            $values[$field] = $spec['kind'] === 'secret' ? '' : (string) ($target['config'][$field] ?? '');
        }

        return $values;
    }

    private function uploadLimit(): string
    {
        $limits = array_map(static function (string $value): int {
            $value = trim($value);
            $number = (int) $value;

            return match (strtolower(substr($value, -1))) {
                'g' => $number * 1073741824,
                'm' => $number * 1048576,
                'k' => $number * 1024,
                default => $number,
            };
        }, [(string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size')]);
        $limits = array_filter($limits, static fn (int $v): bool => $v > 0);

        return $limits === [] ? 'unbegrenzt' : format_bytes(min($limits));
    }

    private function moveUpload(string $tmp, string $target): bool
    {
        // In Tests (und bei der CLI) ist die Datei kein echter HTTP-Upload.
        return PHP_SAPI === 'cli' ? rename($tmp, $target) : move_uploaded_file($tmp, $target);
    }

    private static function isGzip(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $magic = fread($handle, 2);
        fclose($handle);

        return $magic === "\x1f\x8b";
    }
}
