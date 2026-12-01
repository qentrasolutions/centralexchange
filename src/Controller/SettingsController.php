<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\TwoFactorMode;
use Cenx\Auth\TwoFactorService;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\View\View;

/**
 * Einstellungen. Vorerst nur der Abschnitt Sicherheit; weitere folgen.
 */
final class SettingsController
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    public function show(Request $request, User $user, ?string $notice = null): Response
    {
        return new Response($this->view->render('settings', [
            'title' => t('Einstellungen'),
            'mode' => $this->twoFactor->mode(),
            'modes' => TwoFactorMode::cases(),
            'canEdit' => $user->role === Role::SystemAdmin,
            'notice' => $notice ?? ($request->query('saved') === '1' ? t('Gespeichert.') : null),
        ], 'layout'));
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
}
