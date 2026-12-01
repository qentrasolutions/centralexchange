<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Admin\Csv;
use Cenx\Admin\Modules\BlockedNumbersModule;
use Cenx\Admin\Modules\CallRestrictionsModule;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Telephony\BlocklistImport;
use Cenx\Telephony\CountryCodes;
use Cenx\Telephony\RestrictionPresets;
use Cenx\View\View;
use InvalidArgumentException;
use PDO;

/**
 * Vorlagen und Länder für zentrale Anrufbeschränkungen, Import und Export
 * der Sperrliste.
 */
final class CallRestrictionsController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly CallRestrictionsModule $restrictions,
        private readonly BlockedNumbersModule $blocked,
        private readonly ModuleController $modules,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    // ------------------------------------------------------------ Vorlagen

    public function presets(Request $request, User $user): Response
    {
        if (!$this->restrictions->canEdit($user)) {
            return ModuleController::forbidden();
        }

        return new Response($this->view->render('restrictions/presets', [
            'title' => t('Vorlagen und Länder'),
            'module' => $this->restrictions,
            'presets' => RestrictionPresets::all(),
            'countries' => CountryCodes::all(),
            'used' => $this->restrictions->usedPresets(),
        ] + $this->modules->flash(), 'layout'));
    }

    public function addPresets(Request $request, User $user): Response
    {
        if (!$this->restrictions->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $keys = $request->inputArray('preset');
        foreach ($request->inputArray('country') as $codes) {
            $keys[] = 'country:' . $codes;
        }
        $added = [];
        $error = null;
        foreach (array_unique($keys) as $key) {
            try {
                $result = $this->restrictions->addPreset($key);
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
                continue;
            }
            if ($result === null) {
                continue;
            }
            $added[] = $result['name'];
            $this->audit->log(
                $user->id,
                $user->username,
                'call_restriction.create',
                'call_restriction',
                (string) $result['id'],
                ['preset' => $key],
                $request->clientIp(),
            );
        }
        if ($added === []) {
            $this->modules->setFlash(null, $error ?? t('Nichts ausgewählt oder schon angelegt.'));

            return Response::redirect('/call-restrictions/presets');
        }
        $this->modules->apply($this->restrictions, t('Gesperrt: {list}', ['list' => implode(', ', $added)]));

        return Response::redirect('/call-restrictions');
    }

    // ------------------------------------------------------------ Sperrliste

    public function exportBlocked(Request $request, User $user): Response
    {
        $rows = [];
        foreach ($this->pdo->query('SELECT * FROM blocked_numbers ORDER BY number')->fetchAll() as $row) {
            $rows[] = [$row['number'], $row['direction'], $row['description'], $row['created_at']];
        }

        return Csv::download('sperrliste.csv', ['number', 'direction', 'description', 'created_at'], $rows);
    }

    public function importBlockedForm(Request $request, User $user): Response
    {
        if (!$this->blocked->canEdit($user)) {
            return ModuleController::forbidden();
        }

        return $this->renderImport();
    }

    public function importBlocked(Request $request, User $user): Response
    {
        if (!$this->blocked->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $content = $request->input('numbers');
        $file = $request->file('file');
        if ($file !== null && $file['error'] === UPLOAD_ERR_OK) {
            $content = (string) file_get_contents($file['tmp_name']);
        }
        $direction = BlockedNumbersModule::direction($request->input('direction')) ?? 'both';
        $replace = $request->input('update') === '1';
        try {
            $parsed = BlocklistImport::parse($content, $direction);
        } catch (InvalidArgumentException $e) {
            return $this->renderImport($e->getMessage(), status: 422);
        }

        $exists = $this->pdo->prepare('SELECT id FROM blocked_numbers WHERE number = ?');
        $insert = $this->pdo->prepare(
            'INSERT INTO blocked_numbers (number, direction, description) VALUES (?, ?, ?)',
        );
        $update = $this->pdo->prepare('UPDATE blocked_numbers SET direction = ?, description = ? WHERE id = ?');
        $added = 0;
        $updated = 0;
        $skipped = 0;
        $this->pdo->beginTransaction();
        foreach ($parsed['entries'] as $entry) {
            $exists->execute([$entry['number']]);
            $id = $exists->fetchColumn();
            if ($id === false) {
                $insert->execute([$entry['number'], $entry['direction'], $entry['description']]);
                $added++;
            } elseif ($replace) {
                $update->execute([$entry['direction'], $entry['description'], (int) $id]);
                $updated++;
            } else {
                $skipped++;
            }
        }
        $this->pdo->commit();

        $summary = t('{added} Nummern neu gesperrt, {updated} geändert, {skipped} schon vorhanden.', [
            'added' => $added,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
        if ($added + $updated > 0) {
            $this->audit->log(
                $user->id,
                $user->username,
                'blocked_number.import',
                'blocked_number',
                null,
                ['added' => $added, 'updated' => $updated, 'skipped' => $skipped],
                $request->clientIp(),
            );
            $this->modules->apply($this->blocked, $summary);
        } else {
            $this->modules->setFlash($summary);
        }
        if ($parsed['errors'] === []) {
            return Response::redirect('/blocked-numbers');
        }
        $this->modules->flash();

        return $this->renderImport(implode("\n", array_slice($parsed['errors'], 0, 50)), $summary, 422);
    }

    private function renderImport(?string $error = null, ?string $notice = null, int $status = 200): Response
    {
        return new Response($this->view->render('restrictions/import', [
            'title' => t('Sperrliste importieren'),
            'module' => $this->blocked,
            'directions' => BlockedNumbersModule::directionLabels(),
            'error' => $error,
            'notice' => $notice,
        ], 'layout'), $status);
    }
}
