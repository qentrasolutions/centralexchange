<?php

declare(strict_types=1);

namespace Cenx\Webclient;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\User;
use Cenx\Controller\FaxController as AdminFaxController;
use Cenx\Fax\FaxException;
use Cenx\Fax\FaxJobs;
use Cenx\Fax\FaxService;
use Cenx\Http\Request;
use Cenx\Http\Response;
use InvalidArgumentException;

/**
 * Fax im Webclient: Faxe der eigenen Boxen ansehen, PDF als Fax senden,
 * Sendungen abbrechen oder wiederholen. Sichtbar ist, was zu einer Box gehört,
 * deren Mitglied die Nebenstelle des Kontos ist, und was man selbst gesendet hat.
 */
final class FaxController
{
    public function __construct(
        private readonly FaxService $fax,
        private readonly AuditLogger $audit,
    ) {
    }

    public function list(Request $request, User $user): Response
    {
        $jobs = $this->fax->jobs();
        $boxes = array_map(static fn (array $box): array => [
            'id' => (int) $box['id'],
            'name' => (string) $box['name'],
            'number' => (string) ($box['number'] ?? ''),
            'station_id' => (string) $box['station_id'],
            'may_send' => (int) $box['may_send'] === 1,
        ], $jobs->boxesFor($user->id));

        return Response::json([
            'boxes' => $boxes,
            'jobs' => array_map(FaxJobs::present(...), $jobs->forUser($user->id)),
            'unseen' => $jobs->unseenCount($user->id),
            'max_mb' => (int) (FaxService::MAX_UPLOAD_BYTES / 1024 / 1024),
        ]);
    }

    public function send(Request $request, User $user): Response
    {
        $boxId = (int) $request->input('box_id');
        $box = null;
        foreach ($this->fax->jobs()->boxesFor($user->id) as $candidate) {
            if ((int) $candidate['id'] === $boxId) {
                $box = $candidate;
            }
        }
        if ($box === null || (int) $box['may_send'] !== 1) {
            return Response::json(['error' => t('Aus dieser Faxbox dürfen Sie nicht senden.')], 403);
        }
        $file = $request->file('document');
        if ($file === null || $file['error'] !== UPLOAD_ERR_OK || !is_file($file['tmp_name'])) {
            $tooBig = $file !== null && in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

            return Response::json(['error' => $tooBig
                ? t('Die PDF-Datei ist größer als 20 MB.')
                : t('Bitte eine PDF-Datei auswählen.')], 422);
        }
        try {
            $id = $this->fax->queue(
                $boxId,
                $user->id,
                $request->input('number'),
                [$file['tmp_name']],
                'web',
                $file['name'],
            );
        } catch (FaxException | InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
        $this->audit->log($user->id, $user->username, 'fax.send', 'fax_job', (string) $id, [
            'box' => $box['name'],
            'number' => $request->input('number'),
        ], $request->clientIp());
        $job = $this->fax->jobs()->find($id);

        return Response::json(['ok' => true, 'job' => $job === null ? null : FaxJobs::present($job)]);
    }

    public function action(Request $request, User $user): Response
    {
        $job = $this->fax->jobs()->find((int) $request->input('id'));
        if ($job === null || !$this->fax->jobs()->canAccess($user->id, $job)) {
            return Response::json(['error' => t('Nicht gefunden')], 404);
        }
        $action = $request->input('action');
        try {
            match ($action) {
                'cancel' => $this->fax->cancel((int) $job['id']),
                'retry' => $this->fax->retry((int) $job['id']),
                'seen' => $this->fax->jobs()->markSeen((int) $job['id']),
                default => throw new FaxException(t('Unbekannte Aktion.')),
            };
        } catch (FaxException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
        if ($action !== 'seen') {
            $this->audit->log(
                $user->id,
                $user->username,
                'fax.' . $action,
                'fax_job',
                (string) $job['id'],
                [],
                $request->clientIp(),
            );
        }

        return Response::json(['ok' => true]);
    }

    public function file(Request $request, User $user): Response
    {
        $job = $this->fax->jobs()->find((int) $request->query('id'));
        $path = $job === null ? null : $this->fax->archivePath($job);
        if ($job === null || $path === null || !$this->fax->jobs()->canAccess($user->id, $job)) {
            return new Response(t('Nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        if ($job['direction'] === FaxJobs::IN) {
            $this->fax->jobs()->markSeen((int) $job['id']);
        }

        return AdminFaxController::pdfResponse($path, $job, $request->query('download') === '1');
    }
}
