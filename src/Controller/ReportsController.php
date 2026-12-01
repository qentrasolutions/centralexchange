<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Admin\Csv;
use Cenx\Admin\Modules\PromptsModule;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Pbx\PbxEngine;
use Cenx\Reports\CallRecords;
use Cenx\Settings\SettingsRepository;
use Cenx\View\View;
use PDO;

/**
 * Anrufliste (F-REP-02), Berichte (F-REP-03, F-CC-03) und Aufzeichnungen
 * (F-CC-01, NF-DS-04).
 */
final class ReportsController
{
    private readonly CallRecords $records;

    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly PbxEngine $engine,
        private readonly AuditLogger $audit,
        private readonly ModuleController $modules,
        private readonly View $view,
        private readonly string $recordingsDir,
    ) {
        $this->records = new CallRecords($pdo);
    }

    private function mask(): bool
    {
        return $this->settings->get('report_mask_numbers') === '1';
    }

    // ---------------------------------------------------------- Anrufliste

    public function callLog(Request $request, User $user): Response
    {
        $filter = CallRecords::filter($request->query(...));
        $page = max(1, (int) $request->query('page', '1'));
        $result = $this->records->search($filter, $page);

        return new Response($this->view->render('reports/call-log', [
            'title' => t('Anrufliste'),
            'filter' => $filter,
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'perPage' => 50,
            'mask' => $this->mask(),
            'canSettings' => $user->role === Role::SystemAdmin,
        ] + $this->modules->flash(), 'layout'));
    }

    public function exportCallLog(Request $request, User $user): Response
    {
        $filter = CallRecords::filter($request->query(...));
        $mask = $this->mask();
        $this->audit->log($user->id, $user->username, 'cdr.export', 'cdr', null, $filter, $request->clientIp());
        $rows = (function () use ($filter, $mask): \Generator {
            foreach ($this->records->export($filter) as $row) {
                yield [
                    $row['calldate'],
                    $row['direction'],
                    CallRecords::mask((string) $row['src'], $mask),
                    $row['clid'],
                    CallRecords::mask((string) $row['dst'], $mask),
                    $row['duration'],
                    $row['billsec'],
                    $row['disposition'],
                ];
            }
        })();

        return Csv::download(
            'anrufliste-' . $filter['from'] . '-' . $filter['to'] . '.csv',
            ['calldate', 'direction', 'src', 'clid', 'dst', 'duration', 'billsec', 'disposition'],
            $rows,
        );
    }

    public function saveMasking(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }
        $value = $request->input('mask') === '1' ? '1' : '0';
        $this->settings->set('report_mask_numbers', $value);
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.report_mask',
            'settings',
            'report_mask_numbers',
            ['to' => $value],
            $request->clientIp(),
        );
        $this->modules->setFlash(t('Gespeichert.'));

        return Response::redirect('/call-log');
    }

    // ------------------------------------------------------------- Berichte

    public function reports(Request $request, User $user): Response
    {
        $filter = CallRecords::filter($request->query(...), 30);
        $names = [];
        foreach ($this->pdo->query('SELECT id, name FROM queues')->fetchAll() as $q) {
            $names['cenx-queue-' . $q['id']] = (string) $q['name'];
        }

        return new Response($this->view->render('reports/reports', [
            'title' => t('Berichte'),
            'filter' => $filter,
            'report' => $this->records->report($filter),
            'live' => $this->engine->queues(),
            'queueNames' => $names,
            'mask' => $this->mask(),
        ], 'layout'));
    }

    // ------------------------------------------------------- Aufzeichnungen

    private static function canRecordings(User $user): bool
    {
        return in_array($user->role, [Role::SystemAdmin, Role::Supervisor], true);
    }

    public function recordings(Request $request, User $user): Response
    {
        if (!self::canRecordings($user)) {
            return new Response(
                $this->view->render('reports/recordings-denied', ['title' => t('Aufzeichnungen')], 'layout'),
                403,
            );
        }
        $filter = CallRecords::filter($request->query(...), 30);
        $page = max(1, (int) $request->query('page', '1'));
        $result = $this->records->search($filter, $page, 50, true);

        return new Response($this->view->render('reports/recordings', [
            'title' => t('Aufzeichnungen'),
            'filter' => $filter,
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'perPage' => 50,
            'mask' => $this->mask(),
            'canSettings' => $user->role === Role::SystemAdmin,
            'announcement' => $this->settings->get('recording_announcement_id'),
            'retention' => $this->settings->get('recording_retention_days', '90'),
            'prompts' => PromptsModule::choices($this->pdo, 'prompt', t('– kein Hinweis –')),
            'recording' => $this->pdo->query(
                'SELECT (SELECT COUNT(*) FROM extensions WHERE recording_enabled = 1)'
                . ' + (SELECT COUNT(*) FROM queues WHERE record_calls = 1) + (SELECT COUNT(*) FROM trunks WHERE '
                . 'record_calls = 1)',
            )->fetchColumn(),
        ] + $this->modules->flash(), 'layout'));
    }

    public function recordingFile(Request $request, User $user): Response
    {
        if (!self::canRecordings($user)) {
            return ModuleController::forbidden();
        }
        $row = $this->records->recording((int) $request->query('id'));
        $path = $row === null ? null : $this->recordingsDir . '/' . $row['file'];
        if ($path === null || !is_file($path) || !is_readable($path)) {
            return new Response(
                t('Die Datei gibt es nicht mehr.'),
                404,
                ['Content-Type' => 'text/plain; charset=utf-8'],
            );
        }
        // Jeder Zugriff wird protokolliert (NF-DS-04).
        $download = $request->query('download') === '1';
        $this->audit->log(
            $user->id,
            $user->username,
            $download ? 'recording.download' : 'recording.play',
            'recording',
            (string) $row['id'],
            ['file' => $row['file']],
            $request->clientIp(),
        );
        $response = Response::download($path, $row['file'])->withHeader('Content-Type', 'audio/wav');

        return $download ? $response : $response->withHeader(
            'Content-Disposition',
            'inline; filename="' . $row['file'] . '"',
        );
    }

    public function deleteRecording(Request $request, User $user): Response
    {
        if (!self::canRecordings($user)) {
            return ModuleController::forbidden();
        }
        $row = $this->records->recording((int) $request->input('id'));
        if ($row !== null) {
            $path = $this->recordingsDir . '/' . $row['file'];
            if (is_file($path) && !@unlink($path)) {
                $this->modules->setFlash(
                    null,
                    t('Die Datei konnte nicht gelöscht werden (Rechte im Aufzeichnungsverzeichnis prüfen).'),
                );

                return Response::redirect('/recordings');
            }
            $this->records->forgetRecording($row['file']);
            $this->audit->log(
                $user->id,
                $user->username,
                'recording.delete',
                'recording',
                (string) $row['id'],
                ['file' => $row['file']],
                $request->clientIp(),
            );
            $this->modules->setFlash(t('Gelöscht.'));
        }

        return Response::redirect('/recordings');
    }

    public function saveRecordingSettings(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }
        $announcement = $request->input('announcement');
        $choices = PromptsModule::choices($this->pdo, 'prompt', '');
        if (!array_key_exists($announcement, $choices)) {
            $announcement = '';
        }
        $retention = max(0, min(3650, (int) $request->input('retention')));
        $this->settings->set('recording_announcement_id', $announcement);
        $this->settings->set('recording_retention_days', (string) $retention);
        $this->audit->log($user->id, $user->username, 'settings.recordings', 'settings', 'recordings', [
            'announcement' => $announcement,
            'retention_days' => $retention,
        ], $request->clientIp());
        $this->modules->apply(new \Cenx\Admin\Modules\PromptsModule($this->pdo), t('Gespeichert.'));

        return Response::redirect('/recordings');
    }

    /**
     * Alte Aufzeichnungen löschen (bin/cenx recordings:cleanup, täglich per Cron).
     *
     * @return int Anzahl gelöschter Dateien
     */
    public static function cleanup(PDO $pdo, string $dir, int $days): int
    {
        if ($days <= 0 || !is_dir($dir)) {
            return 0;
        }
        $limit = time() - $days * 86400;
        $deleted = 0;
        $forget = $pdo->prepare("UPDATE cdr SET userfield = '' WHERE userfield = ?");
        foreach (glob($dir . '/*.wav') ?: [] as $file) {
            if (filemtime($file) < $limit && @unlink($file)) {
                $forget->execute(['rec:' . basename($file)]);
                $deleted++;
            }
        }

        return $deleted;
    }
}
