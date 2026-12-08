<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Branding\Branding;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\View\ColorScheme;
use Tx9\View\UiTheme;
use Tx9\View\View;
use InvalidArgumentException;

/**
 * Einstellungen > Farben: Farbschema für Tag und Nacht per Farbwähler,
 * fertige Schemen, Kontrastprüfung. Dazu /theme.css (für alle Seiten,
 * auch die Anmeldung) und das Umschalten des Nachtmodus je Browser.
 */
final class ColorSchemeController
{
    public function __construct(
        private readonly ColorScheme $schemes,
        private readonly AuditLogger $audit,
        private readonly View $view,
        private readonly ?Branding $branding = null,
    ) {
    }

    /**
     * @param array<string, array{preset: string, colors: array<string, string>}>|null $input
     */
    public function show(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        int $status = 200,
    ): Response {
        $choice = $input ?? $this->schemes->load();
        $modes = [];
        foreach ([ColorScheme::DAY, ColorScheme::NIGHT] as $mode) {
            $colors = ColorScheme::colorsOf($mode, $choice[$mode]);
            $modes[$mode] = [
                'preset' => $choice[$mode]['preset'],
                'colors' => $colors,
                'presets' => ColorScheme::presets($mode),
                'report' => ColorScheme::contrastReport($colors, $choice[$mode]['preset']),
            ];
        }

        return new Response($this->view->render('settings/colors', [
            'title' => t('Farben'),
            'modes' => $modes,
            'labels' => ColorScheme::tokenLabels(),
            'hints' => ColorScheme::tokenHints(),
            'canEdit' => $user->role === Role::SystemAdmin,
            'logoBox' => $this->branding !== null && $this->branding->logosWithBackground() !== [],
            'error' => $error,
            'notice' => match ($request->query('saved')) {
                '1' => t('Farben gespeichert. Sie gelten sofort für alle Benutzer, '
                    . 'auch im Webclient und bei der Anmeldung.'),
                'defaults' => t('Standardfarben wiederhergestellt.'),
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
        $before = $this->schemes->load();
        $raw = [];
        foreach ([ColorScheme::DAY, ColorScheme::NIGHT] as $mode) {
            $raw[$mode] = [
                'preset' => $reset ? ColorScheme::STANDARD : $request->input($mode . '_preset', ColorScheme::STANDARD),
                'colors' => $request->inputArray($mode . '_colors'),
            ];
        }
        $choice = [];
        try {
            foreach ($raw as $mode => $entry) {
                $choice[$mode] = ColorScheme::normalizeChoice($mode, $entry['preset'], $entry['colors']);
            }
        } catch (InvalidArgumentException $e) {
            // Eingaben behalten, ungültige Felder auf den bisherigen Wert
            $back = [];
            foreach ($raw as $mode => $entry) {
                $keep = [];
                foreach (ColorScheme::colorsOf($mode, $before[$mode]) as $token => $old) {
                    $keep[$token] = ColorScheme::normalizeHex($entry['colors'][$token] ?? '') ?? $old;
                }
                $back[$mode] = ['preset' => ColorScheme::CUSTOM, 'colors' => $keep];
            }

            return $this->show($request, $user, $e->getMessage(), $back, 422);
        }

        $this->schemes->save($choice);
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.color_scheme',
            'settings',
            ColorScheme::SETTING,
            ['from' => $before, 'to' => $choice],
            $request->clientIp(),
        );

        return Response::redirect('/settings/colors?saved=' . ($reset ? 'defaults' : '1'));
    }

    /**
     * Erzeugtes Stylesheet. Mit passender Version (?v=…) lange zwischen-
     * speicherbar, weil sich die Adresse bei jeder Änderung ändert.
     */
    public function stylesheet(Request $request): Response
    {
        $css = $this->schemes->css();
        $current = substr(hash('sha256', $css), 0, 12);
        $cache = $request->query('v') === $current
            ? 'public, max-age=31536000, immutable'
            : 'no-cache';

        return new Response($css, 200, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => $cache,
        ]);
    }

    /**
     * Nachtmodus in diesem Browser setzen (Kopfleiste, Mein Konto). Ohne
     * JavaScript per Formular, zurück zur Seite, von der aus geschaltet wurde.
     */
    public function theme(Request $request): Response
    {
        $theme = $request->input('theme');
        if (!UiTheme::isValid($theme)) {
            $theme = UiTheme::LIGHT;
        }

        return Response::redirect(DesignController::safeReturn($request->input('return')))
            ->withHeader('Set-Cookie', UiTheme::cookieHeader($theme, $request->isHttps()));
    }
}
