<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Branding\Logo;
use Cenx\Http\Request;
use Cenx\Http\Response;
use InvalidArgumentException;

/**
 * Eigenes Logo hochladen, austauschen und ausliefern. Das Logo wird auch als
 * Browser-Icon verwendet, deshalb ist die Auslieferung ohne Anmeldung möglich.
 */
final class BrandingController
{
    public function __construct(
        private readonly Logo $logo,
        private readonly SettingsController $settings,
        private readonly AuditLogger $audit,
        private readonly string $defaultIcon,
    ) {
    }

    public function show(Request $request): Response
    {
        $logo = $this->logo->load();
        if ($logo === null) {
            $svg = is_file($this->defaultIcon) ? (string) file_get_contents($this->defaultIcon) : '';

            return new Response($svg, $svg === '' ? 404 : 200, [
                'Content-Type' => 'image/svg+xml',
                'Cache-Control' => 'no-cache',
            ]);
        }

        $etag = '"' . $logo['hash'] . '"';
        $headers = [
            'Content-Type' => $logo['mime_type'],
            'Cache-Control' => $request->query('v') !== '' ? 'public, max-age=31536000, immutable' : 'no-cache',
            'ETag' => $etag,
        ];
        if ($request->header('If-None-Match') === $etag) {
            return new Response('', 304, $headers);
        }

        return new Response($logo['data'], 200, $headers);
    }

    public function upload(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }

        $file = $request->file('logo');
        if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return $this->settings->show($request, $user, null, t('Bitte eine Bilddatei auswählen.'));
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return $this->settings->show($request, $user, null, t('Das Logo darf höchstens 1 MB groß sein.'));
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_file($file['tmp_name'])) {
            return $this->settings->show($request, $user, null, t('Das Hochladen ist fehlgeschlagen.'));
        }

        try {
            $mime = $this->logo->store((string) file_get_contents($file['tmp_name']));
        } catch (InvalidArgumentException $e) {
            return $this->settings->show($request, $user, null, $e->getMessage());
        }

        $this->audit->log($user->id, $user->username, 'settings.logo', 'settings', 'logo', [
            'type' => $mime,
            'size' => $file['size'],
        ], $request->clientIp());

        return Response::redirect('/settings?saved=logo');
    }

    public function remove(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }

        $this->logo->remove();
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.logo_removed',
            'settings',
            'logo',
            [],
            $request->clientIp(),
        );

        return Response::redirect('/settings?saved=logo');
    }
}
