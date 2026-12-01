<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Settings\SettingsRepository;
use Cenx\Telephony\FeatureCodes;
use Cenx\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Einstellungen > Funktionscodes: Kennziffern der Telefonfunktionen anzeigen
 * und systemweit ändern. Nach dem Speichern wird der Wählplan neu erzeugt.
 */
final class FeatureCodesController
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AsteriskConfigurator $asterisk,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    /**
     * @param array<string, string>|null $input Formularwerte nach einem Fehler
     */
    public function show(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        int $status = 200,
    ): Response {
        return new Response($this->view->render('settings/feature-codes', [
            'title' => t('Funktionscodes'),
            'codes' => $input ?? FeatureCodes::fromSettings($this->settings->all())->all(),
            'defaults' => FeatureCodes::DEFAULTS,
            'labels' => FeatureCodes::labels(),
            'usage' => FeatureCodes::usage(),
            'canEdit' => $user->role === Role::SystemAdmin,
            'error' => $error,
            'notice' => match ($request->query('saved')) {
                '1' => t('Gespeichert. Der Wählplan verwendet ab sofort die neuen Codes.'),
                'defaults' => t('Standardcodes wiederhergestellt.'),
                default => null,
            },
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        $reset = $request->input('reset') === '1';
        $input = [];
        foreach (array_keys(FeatureCodes::DEFAULTS) as $key) {
            $input[$key] = $reset ? '' : $request->input('code_' . $key);
        }
        try {
            $codes = FeatureCodes::fromInput($input);
        } catch (InvalidArgumentException $e) {
            foreach ($input as $key => $value) {
                $input[$key] = trim($value) === '' ? FeatureCodes::DEFAULTS[$key] : $value;
            }

            return $this->show($request, $user, $e->getMessage(), $input, 422);
        }

        $before = FeatureCodes::fromSettings($this->settings->all())->all();
        $changes = [];
        foreach ($codes->all() as $key => $code) {
            if ($before[$key] !== $code) {
                $changes[$key] = ['from' => $before[$key], 'to' => $code];
            }
        }
        foreach ($codes->toSettings() as $name => $value) {
            $this->settings->set($name, $value);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.feature_codes',
            'settings',
            'feature_codes',
            $changes,
            $request->clientIp(),
        );

        try {
            $this->asterisk->apply();
        } catch (RuntimeException $e) {
            return $this->show(
                $request,
                $user,
                t('Gespeichert, aber: {problems}', ['problems' => 'Asterisk: ' . $e->getMessage()]),
                status: 500,
            );
        }

        return Response::redirect('/settings/feature-codes?saved=' . ($reset ? 'defaults' : '1'));
    }
}
