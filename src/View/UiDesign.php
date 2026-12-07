<?php

declare(strict_types=1);

namespace Tx9\View;

use Tx9\Http\Request;
use PDO;

/**
 * Erscheinungsbild der Oberfläche je Konto: das bisherige („classic“) oder
 * das moderne Design. Das moderne Design ist eine reine Theme-Schicht
 * (modern.css), die nur greift, wenn <html data-design="modern"> gesetzt ist;
 * das klassische Design bleibt dadurch unverändert.
 *
 * Gespeichert wird die Wahl am Konto (users.ui_design). Ein Cookie spiegelt
 * sie, damit schon die Anmeldeseite im gewählten Design erscheint.
 */
final class UiDesign
{
    public const CLASSIC = 'classic';
    public const MODERN = 'modern';
    public const COOKIE = 'tx9_design';
    /** Cookie aus der Zeit vor der Umbenennung, wird gelesen, bis der neue gesetzt ist */
    public const LEGACY_COOKIE = 'cenx_design';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, string> Wert => Bezeichnung (nicht übersetzt)
     */
    public static function options(): array
    {
        return [
            self::CLASSIC => 'Klassisch',
            self::MODERN => 'Modern',
        ];
    }

    public static function normalize(?string $design): string
    {
        return $design === self::MODERN ? self::MODERN : self::CLASSIC;
    }

    public static function isValid(string $design): bool
    {
        return $design === self::CLASSIC || $design === self::MODERN;
    }

    public static function fromCookie(Request $request): string
    {
        return self::normalize($request->cookie(self::COOKIE) ?? $request->cookie(self::LEGACY_COOKIE));
    }

    /**
     * Set-Cookie-Wert, der die Wahl ein Jahr in diesem Browser merkt.
     */
    public static function cookieHeader(string $design, bool $https): string
    {
        return sprintf(
            '%s=%s; Path=/; Max-Age=31536000; SameSite=Lax; HttpOnly%s',
            self::COOKIE,
            self::normalize($design),
            $https ? '; Secure' : '',
        );
    }

    public function forUser(int $userId): string
    {
        $stmt = $this->pdo->prepare('SELECT ui_design FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $value = $stmt->fetchColumn();

        return self::normalize(is_string($value) ? $value : null);
    }

    public function save(int $userId, string $design): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET ui_design = ? WHERE id = ?');
        $stmt->execute([self::normalize($design), $userId]);
    }
}
