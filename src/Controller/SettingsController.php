<?php

declare(strict_types=1);

namespace Tx9\Controller;

use RuntimeException;
use Tx9\Asterisk\AsteriskConfigurator;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\TwoFactorMode;
use Tx9\Auth\TwoFactorService;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Settings\SettingsRepository;
use Tx9\View\View;

/**
 * Einstellungen > Allgemein: Sicherheit und Sprache der Ansagen.
 */
final class SettingsController
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
        private readonly View $view,
        private readonly ?SettingsRepository $settings = null,
        private readonly ?AsteriskConfigurator $asterisk = null,
    ) {
    }

    public function show(Request $request, User $user, ?string $notice = null, ?string $error = null): Response
    {
        $saved = $request->query('saved');
        $notice ??= match ($saved) {
            '1' => t('Gespeichert.'),
            default => null,
        };

        return new Response($this->view->render('settings', [
            'title' => t('Einstellungen'),
            'mode' => $this->twoFactor->mode(),
            'modes' => TwoFactorMode::cases(),
            'promptLanguage' => ConfigGenerator::promptLanguage($this->settings?->all() ?? []),
            'promptLanguages' => self::promptLanguageLabels(),
            'canEdit' => $user->role === Role::SystemAdmin,
            'notice' => $notice,
            'error' => $error,
        ], 'layout'), $error === null ? 200 : 422);
    }

    public function saveSecurity(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        $mode = TwoFactorMode::tryFrom($request->input('two_factor_mode'));
        if ($mode === null) {
            return $this->show($request, $user, t('Ungültige Auswahl.'));
        }

        $old = $this->twoFactor->mode();
        $this->twoFactor->setMode($mode);
        $this->audit->log($user->id, $user->username, 'settings.two_factor_mode', 'settings', 'two_factor_mode', [
            'from' => $old->value,
            'to' => $mode->value,
        ], $request->clientIp());

        return Response::redirect('/settings?saved=1');
    }

    public function savePrompts(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin || $this->settings === null) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        $language = $request->input('prompt_language');
        if (!in_array($language, ConfigGenerator::PROMPT_LANGUAGES, true)) {
            return $this->show($request, $user, error: t('Ungültige Auswahl.'));
        }

        $old = ConfigGenerator::promptLanguage($this->settings->all());
        $this->settings->set('prompt_language', $language);
        $this->audit->log($user->id, $user->username, 'settings.prompt_language', 'settings', 'prompt_language', [
            'from' => $old,
            'to' => $language,
        ], $request->clientIp());

        try {
            $this->asterisk?->apply();
        } catch (RuntimeException $e) {
            return $this->show(
                $request,
                $user,
                error: t('Gespeichert, aber: {problems}', ['problems' => 'Asterisk: ' . $e->getMessage()]),
            );
        }

        return Response::redirect('/settings?saved=1');
    }

    /**
     * @return array<string, string>
     */
    public static function promptLanguageLabels(): array
    {
        return ['de' => t('Deutsch'), 'en' => t('Englisch')];
    }
}
