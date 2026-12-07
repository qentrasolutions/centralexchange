<?php

declare(strict_types=1);

namespace Tx9\View;

use Tx9\Http\Request;

/**
 * Nachtmodus je Browser: hell (Tag), dunkel (Nacht) oder automatisch wie das
 * Gerät. Gemerkt im Cookie tx9_theme, damit Admin-Webinterface, Anmeldung
 * und Webclient im selben Browser gleich erscheinen und schon die erste
 * Antwort des Servers das richtige Attribut <html data-theme> trägt.
 *
 * Das Cookie ist bewusst nicht HttpOnly: Der Webclient schaltet ohne
 * Neuladen um und schreibt es selbst. Es enthält nur light, dark oder auto.
 */
final class UiTheme
{
    public const LIGHT = 'light';
    public const DARK = 'dark';
    public const AUTO = 'auto';
    public const COOKIE = 'tx9_theme';
    /** Cookie aus der Zeit vor der Umbenennung, wird gelesen, bis der neue gesetzt ist */
    public const LEGACY_COOKIE = 'cenx_theme';

    /**
     * @return array<string, string> Wert => Bezeichnung (nicht übersetzt)
     */
    public static function options(): array
    {
        return [
            self::LIGHT => 'Tag (hell)',
            self::DARK => 'Nacht (dunkel)',
            self::AUTO => 'Wie das Gerät',
        ];
    }

    public static function isValid(string $theme): bool
    {
        return isset(self::options()[$theme]);
    }

    /**
     * Gewählter Modus oder null, wenn dieser Browser noch nichts gewählt hat.
     * Dann gilt im Admin-Webinterface hell, im Webclient wie bisher das Gerät.
     */
    public static function fromCookie(Request $request): ?string
    {
        $value = $request->cookie(self::COOKIE) ?? $request->cookie(self::LEGACY_COOKIE);

        return is_string($value) && self::isValid($value) ? $value : null;
    }

    public static function cookieHeader(string $theme, bool $https): string
    {
        return sprintf(
            '%s=%s; Path=/; Max-Age=31536000; SameSite=Lax%s',
            self::COOKIE,
            self::isValid($theme) ? $theme : self::LIGHT,
            $https ? '; Secure' : '',
        );
    }
}
