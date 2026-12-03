<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\View\UiDesign;

/**
 * Umschalten zwischen klassischem und modernem Design, gespeichert am Konto.
 * Admin-Webinterface per Formular (zurück zur Seite, von der aus umgeschaltet
 * wurde), Webclient per JSON ohne Neuladen.
 */
final class DesignController
{
    public function __construct(private readonly UiDesign $designs)
    {
    }

    public function save(Request $request, User $user): Response
    {
        $design = $request->input('design');
        if (UiDesign::isValid($design)) {
            $this->designs->save($user->id, $design);
        }

        return Response::redirect(self::safeReturn($request->input('return')))
            ->withHeader('Set-Cookie', UiDesign::cookieHeader(
                $this->designs->forUser($user->id),
                $request->isHttps(),
            ));
    }

    public function api(Request $request, User $user): Response
    {
        $design = $request->input('design');
        if (!UiDesign::isValid($design)) {
            return Response::json(['error' => t('Unbekanntes Design.')], 422);
        }
        $this->designs->save($user->id, $design);

        return Response::json(['design' => $design])
            ->withHeader('Set-Cookie', UiDesign::cookieHeader($design, $request->isHttps()));
    }

    /**
     * Nur Pfade dieser Anlage, keine fremden Ziele (offene Weiterleitung).
     */
    public static function safeReturn(string $path): string
    {
        if (
            $path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')
            || preg_match('/[\x00-\x1f]/', $path) === 1
        ) {
            return '/account';
        }

        return $path;
    }
}
