<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\TwoFactorMode;
use Tx9\Auth\TwoFactorService;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\View\View;

/**
 * Einstellungen > Allgemein: Sicherheit und eigenes Logo.
 */
final class SettingsController
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    public function show(Request $request, User $user, ?string $notice = null, ?string $error = null): Response
    {
        $saved = $request->query('saved');
        $notice ??= match ($saved) {
            '1' => t('Gespeichert.'),
            'logo' => t('Logo gespeichert. Es erscheint auch als Symbol im Browser-Tab.'),
            default => null,
        };

        return new Response($this->view->render('settings', [
            'title' => t('Einstellungen'),
            'mode' => $this->twoFactor->mode(),
            'modes' => TwoFactorMode::cases(),
            'canEdit' => $user->role === Role::SystemAdmin,
            'notice' => $notice,
            'error' => $error,
            'logoMaxBytes' => \Tx9\Branding\Logo::MAX_BYTES,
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
}
