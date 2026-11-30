<?php

declare(strict_types=1);

namespace CentralExchange\Controller;

use CentralExchange\Audit\AuditLogger;
use CentralExchange\Auth\AuthService;
use CentralExchange\Auth\TwoFactorService;
use CentralExchange\Auth\User;
use CentralExchange\Http\Request;
use CentralExchange\Http\Response;
use CentralExchange\Http\Session;
use CentralExchange\Security\QrCode;
use CentralExchange\Security\Totp;
use CentralExchange\View\View;

/**
 * Eigenes Konto: zweiten Faktor einrichten, Wiederherstellungscodes, abschalten.
 */
final class AccountController
{
    private const PENDING_SECRET = 'totp_enrollment_secret';
    private const FLASH_CODES = 'flash_recovery_codes';
    private const WRONG_CODE = 'Der Code passt nicht. Bitte die Uhrzeit am Handy prüfen und erneut versuchen.';
    private const REQUIRED = 'Für Admin-Konten ist der zweite Faktor Pflicht. '
        . 'Ein Systemadministrator kann das unter Einstellungen ändern.';

    public function __construct(
        private readonly AuthService $auth,
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly View $view,
        private readonly string $issuer,
    ) {
    }

    public function show(Request $request, User $user, ?string $error = null, int $status = 200): Response
    {
        $enabled = $this->twoFactor->isEnabled($user->id);
        $data = [
            'title' => 'Mein Konto',
            'user' => $user,
            'enabled' => $enabled,
            'mode' => $this->twoFactor->mode(),
            'mustEnroll' => $this->twoFactor->mustEnroll($user),
            'canDisable' => $this->twoFactor->canDisable($user),
            'error' => $error,
            'recoveryCodes' => $this->pullFlashCodes(),
            'remainingCodes' => $enabled ? $this->twoFactor->remainingRecoveryCodes($user->id) : 0,
            'secret' => null,
            'qrSvg' => null,
        ];

        if (!$enabled) {
            $secret = $this->session->get(self::PENDING_SECRET);
            if (!is_string($secret) || $secret === '') {
                $secret = Totp::generateSecret();
                $this->session->set(self::PENDING_SECRET, $secret);
            }
            $data['secret'] = $secret;
            $data['qrSvg'] = QrCode::svg(Totp::provisioningUri($this->issuer, $user->username, $secret));
        }

        return new Response($this->view->render('account', $data, 'layout'), $status);
    }

    public function enable(Request $request, User $user): Response
    {
        $secret = $this->session->get(self::PENDING_SECRET);
        if (!is_string($secret) || $secret === '' || $this->twoFactor->isEnabled($user->id)) {
            return Response::redirect('/account');
        }

        $codes = $this->twoFactor->enable($user->id, $secret, $request->input('code'), time());
        if ($codes === null) {
            return $this->show($request, $user, self::WRONG_CODE, 422);
        }

        $this->session->remove(self::PENDING_SECRET);
        $this->session->set(self::FLASH_CODES, $codes);
        $this->auditUser($user, 'two_factor.enabled', $request);

        return Response::redirect('/account');
    }

    public function disable(Request $request, User $user): Response
    {
        if (!$this->twoFactor->canDisable($user)) {
            return $this->show($request, $user, self::REQUIRED, 403);
        }
        if (!$this->auth->confirmPassword($user, $request->input('password'))) {
            return $this->show($request, $user, 'Das Passwort ist falsch.', 422);
        }

        $this->twoFactor->disable($user->id);
        $this->auditUser($user, 'two_factor.disabled', $request);

        return Response::redirect('/account');
    }

    public function regenerateCodes(Request $request, User $user): Response
    {
        if (!$this->twoFactor->isEnabled($user->id)) {
            return Response::redirect('/account');
        }
        if (!$this->auth->confirmPassword($user, $request->input('password'))) {
            return $this->show($request, $user, 'Das Passwort ist falsch.', 422);
        }

        $this->session->set(self::FLASH_CODES, $this->twoFactor->regenerateRecoveryCodes($user->id));
        $this->auditUser($user, 'two_factor.recovery_codes_regenerated', $request);

        return Response::redirect('/account');
    }

    private function auditUser(User $user, string $action, Request $request): void
    {
        $this->audit->log($user->id, $user->username, $action, 'user', (string) $user->id, ip: $request->clientIp());
    }

    /**
     * @return list<string>
     */
    private function pullFlashCodes(): array
    {
        $codes = $this->session->get(self::FLASH_CODES);
        $this->session->remove(self::FLASH_CODES);

        return is_array($codes) ? array_values(array_filter($codes, 'is_string')) : [];
    }
}
