<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Admin\Modules\FaxBoxesModule;
use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\User;
use Cenx\Fax\FaxException;
use Cenx\Fax\FaxJobs;
use Cenx\Fax\FaxService;
use Cenx\Fax\FaxSettings;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Settings\SettingsRepository;
use Cenx\View\View;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Fax im Admin-Webinterface: Faxjournal aller Boxen (Status, Versuche, PDF,
 * erneut senden, abbrechen) und Einstellungen (Wiederholungen, Übertragung,
 * Aufbewahrung, Mail-to-Fax).
 */
final class FaxController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly FaxBoxesModule $module,
        private readonly FaxService $fax,
        private readonly SettingsRepository $settings,
        private readonly AsteriskConfigurator $configurator,
        private readonly ModuleController $modules,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    public function journal(Request $request, User $user): Response
    {
        $direction = $request->query('direction');
        $status = $request->query('status');
        $box = (int) $request->query('box');
        $rows = array_map(FaxJobs::present(...), $this->fax->jobs()->search($direction, $status, $box));

        return new Response($this->view->render('fax/journal', [
            'title' => t('Faxjournal'),
            'module' => $this->module,
            'rows' => $rows,
            'boxes' => $this->pdo->query('SELECT id, name FROM fax_boxes ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR),
            'filter' => ['direction' => $direction, 'status' => $status, 'box' => $box],
            'canEdit' => $this->module->canEdit($user),
        ] + $this->modules->flash(), 'layout'));
    }

    public function file(Request $request, User $user): Response
    {
        $job = $this->fax->jobs()->find((int) $request->query('id'));
        $path = $job === null ? null : $this->fax->archivePath($job);
        if ($job === null || $path === null) {
            return new Response(t('Nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return self::pdfResponse($path, $job, $request->query('download') === '1');
    }

    /**
     * PDF zum Ansehen im Browser oder als Download.
     *
     * @param array<string, mixed> $job
     */
    public static function pdfResponse(string $path, array $job, bool $download): Response
    {
        $isPdf = str_ends_with($path, '.pdf');
        $name = FaxService::downloadName($job);
        if (!$isPdf) {
            $name = substr($name, 0, -4) . '.tif';
        }
        $response = Response::download($path, $name)
            ->withHeader('Content-Type', $isPdf ? 'application/pdf' : 'image/tiff')
            ->withHeader('Cache-Control', 'private, no-store');
        if (!$download && $isPdf) {
            $response = $response->withHeader('Content-Disposition', 'inline; filename="' . $name . '"');
        }

        return $response;
    }

    public function action(Request $request, User $user): Response
    {
        if (!$this->module->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->input('id');
        $action = $request->input('action');
        try {
            match ($action) {
                'retry' => $this->fax->retry($id),
                'cancel' => $this->fax->cancel($id),
                default => throw new FaxException(t('Unbekannte Aktion.')),
            };
            $this->audit->log(
                $user->id,
                $user->username,
                'fax.' . $action,
                'fax_job',
                (string) $id,
                [],
                $request->clientIp(),
            );
            $this->modules->setFlash($action === 'retry'
                ? t('Das Fax wird erneut gesendet.')
                : t('Die Sendung wurde abgebrochen.'));
        } catch (FaxException $e) {
            $this->modules->setFlash(null, $e->getMessage());
        }

        return Response::redirect('/fax/journal');
    }

    public function showSettings(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        int $status = 200,
    ): Response {
        $flash = $this->modules->flash();

        return new Response($this->view->render('fax/settings', [
            'title' => t('Fax-Einstellungen'),
            'module' => $this->module,
            'fax' => FaxSettings::fromSettings($this->settings->all()),
            'input' => $input,
            'canEdit' => $this->module->canEdit($user),
            'notice' => $flash['notice'],
            'error' => $error ?? $flash['error'],
            'mailReady' => ($this->settings->get('mail_enabled') === '1'),
        ], 'layout'), $status);
    }

    public function saveSettings(Request $request, User $user): Response
    {
        if (!$this->module->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $keys = ['max_attempts', 'retry_minutes', 'parallel', 'ecm', 'max_rate', 'keep_days', 'mail_enabled',
            'mail_secret'];
        $input = [];
        foreach ($keys as $key) {
            $input[$key] = $request->input($key);
        }
        try {
            $fax = FaxSettings::fromInput($input);
        } catch (InvalidArgumentException $e) {
            return $this->showSettings($request, $user, $e->getMessage(), $input, 422);
        }
        $before = FaxSettings::fromSettings($this->settings->all())->toSettings();
        $changes = [];
        foreach ($fax->toSettings() as $name => $value) {
            if (($before[$name] ?? '') !== $value) {
                $secret = $name === 'fax_mail_secret';
                $changes[$name] = ['from' => $secret ? '***' : $before[$name], 'to' => $secret ? '***' : $value];
            }
            $this->settings->set($name, $value);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.fax',
            'settings',
            'fax',
            $changes,
            $request->clientIp(),
        );
        $error = null;
        try {
            $this->configurator->apply();
        } catch (RuntimeException | InvalidArgumentException $e) {
            $error = t('Gespeichert, aber Asterisk konnte nicht übernommen werden: {reason}', [
                'reason' => $e->getMessage(),
            ]);
        }
        $this->modules->setFlash(t('Einstellungen gespeichert.'), $error);

        return Response::redirect('/fax/settings');
    }
}
