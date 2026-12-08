<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Branding\Branding;
use Tx9\Branding\Logo;
use Tx9\Branding\LogoBackground;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\View\View;
use InvalidArgumentException;

/**
 * Einstellungen > Logo und Kopfleiste: eigene Logos und Browser-Symbol
 * hochladen, Name und Inhalt der Kopfleiste festlegen. Die Bilder werden auch
 * auf der Anmeldeseite und als Browser-Icon gebraucht, deshalb ist die
 * Auslieferung ohne Anmeldung möglich.
 */
final class BrandingController
{
    /** Pfad unter /branding/ => Bild, ersatzweise weitere Bilder in dieser Reihenfolge */
    private const ROUTES = [
        'logo' => [Logo::LOGO],
        'logo-light' => [Logo::LOGO_LIGHT, Logo::LOGO],
        'icon' => [Logo::ICON, Logo::LOGO],
    ];

    public function __construct(
        private readonly Branding $branding,
        private readonly AuditLogger $audit,
        private readonly View $view,
        private readonly string $publicDir,
    ) {
    }

    public function page(Request $request, User $user, ?string $error = null, ?array $values = null): Response
    {
        $notice = match ($request->query('saved')) {
            '1' => t('Gespeichert. Die Kopfleiste zeigt die Änderung beim nächsten Seitenaufruf.'),
            'logo' => t('Bild gespeichert.'),
            'transparent' => t('Hintergrund entfernt, das Logo ist jetzt transparent.'),
            'removed' => t('Eigenes Bild entfernt, es gilt wieder das Standardbild.'),
            default => null,
        };
        $saved = $this->branding->load();

        return new Response($this->view->render('settings/branding', [
            'title' => t('Logo und Kopfleiste'),
            'values' => $values ?? $saved,
            'brandingView' => $this->branding->view(),
            'canEdit' => $user->role === Role::SystemAdmin,
            'notice' => $error === null ? $notice : null,
            'error' => $error,
            'maxBytes' => Logo::MAX_BYTES,
            'withBackground' => $this->branding->logosWithBackground(),
        ], 'layout'), $error === null ? 200 : 422);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }

        $input = [
            'title' => $request->input('title'),
            'display' => $request->input('display'),
            'buttons' => $request->inputArray('buttons'),
            'help_url' => $request->input('help_url'),
            'links' => $request->inputRows('links'),
        ];
        try {
            $values = Branding::normalize($input);
        } catch (InvalidArgumentException $e) {
            return $this->page($request, $user, $e->getMessage(), self::echoInput($input));
        }

        $old = $this->branding->load();
        $this->branding->save($values);
        $this->audit->log($user->id, $user->username, 'settings.branding', 'settings', 'branding', [
            'from' => $old,
            'to' => $values,
        ], $request->clientIp());

        return Response::redirect('/settings/branding?saved=1');
    }

    public function show(Request $request, string $route): Response
    {
        foreach (self::ROUTES[$route] ?? [] as $slot) {
            $image = $this->branding->image($slot)->load();
            if ($image !== null) {
                return $this->deliver($request, $image['data'], $image['mime_type'], $image['hash']);
            }
        }

        // Mitgeliefertes Bild
        [$path, $mime] = Branding::DEFAULT_ASSETS[match ($route) {
            'logo-light' => Logo::LOGO_LIGHT,
            'icon' => Logo::ICON,
            default => Logo::LOGO,
        }];
        $file = $this->publicDir . $path;
        $data = is_file($file) ? (string) file_get_contents($file) : '';
        if ($data === '') {
            return new Response('', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return $this->deliver($request, $data, $mime, sha1(Branding::DEFAULT_VERSION . $path));
    }

    public function upload(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }

        $slot = $request->input('slot') !== '' ? $request->input('slot') : Logo::LOGO;
        if (!in_array($slot, Logo::SLOTS, true)) {
            return $this->page($request, $user, t('Ungültige Auswahl.'));
        }
        $file = $request->file('logo');
        if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return $this->page($request, $user, t('Bitte eine Bilddatei auswählen.'));
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return $this->page($request, $user, t('Das Logo darf höchstens 1 MB groß sein.'));
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_file($file['tmp_name'])) {
            return $this->page($request, $user, t('Das Hochladen ist fehlgeschlagen.'));
        }

        try {
            $mime = $this->branding->image($slot)->store(
                (string) file_get_contents($file['tmp_name']),
                $request->input('transparent') === '1',
            );
        } catch (InvalidArgumentException $e) {
            return $this->page($request, $user, $e->getMessage());
        }

        $this->audit->log($user->id, $user->username, 'settings.logo', 'settings', $slot, [
            'type' => $mime,
            'size' => $file['size'],
        ], $request->clientIp());

        return Response::redirect('/settings/branding?saved=logo');
    }

    /**
     * Hintergrund eines schon gespeicherten Logos nachträglich entfernen.
     */
    public function transparent(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }

        $slot = $request->input('slot');
        if (!in_array($slot, [Logo::LOGO, Logo::LOGO_LIGHT], true)) {
            return $this->page($request, $user, t('Ungültige Auswahl.'));
        }
        $logo = $this->branding->image($slot);
        $image = $logo->load();
        $clean = $image === null ? null : LogoBackground::process($image['data'], $image['mime_type']);
        if ($clean === null || !$clean['removed']) {
            return $this->page(
                $request,
                $user,
                t('Kein einfarbiger Hintergrund gefunden: Logo ist schon transparent oder farbig hinterlegt.'),
            );
        }
        $logo->store($clean['data']);
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.logo_transparent',
            'settings',
            $slot,
            [],
            $request->clientIp(),
        );

        return Response::redirect('/settings/branding?saved=transparent');
    }

    public function remove(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }

        $slot = $request->input('slot') !== '' ? $request->input('slot') : Logo::LOGO;
        if (!in_array($slot, Logo::SLOTS, true)) {
            return $this->page($request, $user, t('Ungültige Auswahl.'));
        }
        $this->branding->image($slot)->remove();
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.logo_removed',
            'settings',
            $slot,
            [],
            $request->clientIp(),
        );

        return Response::redirect('/settings/branding?saved=removed');
    }

    private function deliver(Request $request, string $data, string $mime, string $hash): Response
    {
        $etag = '"' . $hash . '"';
        $headers = [
            'Content-Type' => $mime,
            'Cache-Control' => $request->query('v') !== '' ? 'public, max-age=31536000, immutable' : 'no-cache',
            'ETag' => $etag,
        ];
        if ($request->header('If-None-Match') === $etag) {
            return new Response('', 304, $headers);
        }

        return new Response($data, 200, $headers);
    }

    /**
     * Eingaben nach einem Fehler wieder ins Formular, damit nichts verloren geht.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function echoInput(array $input): array
    {
        $buttons = [];
        $chosen = is_array($input['buttons']) ? $input['buttons'] : [];
        foreach (array_keys(Branding::BUTTONS) as $key) {
            $buttons[$key] = in_array($key, $chosen, true);
        }
        $links = [];
        foreach (is_array($input['links']) ? $input['links'] : [] as $row) {
            if (is_array($row)) {
                $links[] = [
                    'label' => (string) ($row['label'] ?? ''),
                    'url' => (string) ($row['url'] ?? ''),
                    'place' => (string) ($row['place'] ?? Branding::PLACE_BOTH),
                ];
            }
        }

        return [
            'title' => (string) $input['title'],
            'display' => (string) $input['display'],
            'buttons' => $buttons,
            'help_url' => (string) $input['help_url'],
            'links' => $links,
        ];
    }
}
