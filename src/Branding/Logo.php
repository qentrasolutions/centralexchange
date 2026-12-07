<?php

declare(strict_types=1);

namespace Tx9\Branding;

use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Eigenes Bild der Anlage (Logo, Logo für helle Flächen, Browser-Symbol).
 * Liegt in der Datenbank, damit es mit jeder Sicherung mitwandert.
 */
final class Logo
{
    public const MAX_BYTES = 1048576;

    /** Hauptlogo, für die Kopfleiste (meist dunkler Untergrund) */
    public const LOGO = 'logo';
    /** Optionale Variante für helle Untergründe (Anmeldung, helle Kopfleiste) */
    public const LOGO_LIGHT = 'logo_light';
    /** Optionales Browser- und App-Symbol, sonst dient das Logo als Symbol */
    public const ICON = 'icon';
    public const SLOTS = [self::LOGO, self::LOGO_LIGHT, self::ICON];

    private const TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    /** @var array{mime_type: string, data: string, hash: string}|false|null */
    private array|false|null $cached = null;

    public function __construct(private readonly PDO $pdo, private readonly string $name = self::LOGO)
    {
        if (!in_array($name, self::SLOTS, true)) {
            throw new InvalidArgumentException('Unbekanntes Branding-Bild: ' . $name);
        }
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * Kurzer Hash des aktuellen Logos für Cache-Busting, null ohne eigenes Logo.
     */
    public function version(): ?string
    {
        $logo = $this->load();

        return $logo === null ? null : substr($logo['hash'], 0, 12);
    }

    /**
     * @return array{mime_type: string, data: string, hash: string}|null
     */
    public function load(): ?array
    {
        if ($this->cached === null) {
            try {
                $stmt = $this->pdo->prepare('SELECT mime_type, data, hash FROM branding_assets WHERE name = ?');
                $stmt->execute([$this->name]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                $this->cached = is_array($row) ? [
                    'mime_type' => (string) $row['mime_type'],
                    'data' => (string) $row['data'],
                    'hash' => (string) $row['hash'],
                ] : false;
            } catch (Throwable) {
                $this->cached = false; // Tabelle vor der Einrichtung noch nicht da
            }
        }

        return $this->cached === false ? null : $this->cached;
    }

    /**
     * Prüft die Datei und speichert sie als neues Logo. Mit $transparent wird ein
     * einfarbiger oder karierter neutraler Hintergrund entfernt (siehe LogoBackground),
     * damit das Logo in jeder Kopfleiste ohne Kasten erscheint.
     *
     * @throws InvalidArgumentException bei ungeeigneter Datei
     */
    public function store(string $data, bool $transparent = false): string
    {
        if ($data === '') {
            throw new InvalidArgumentException(t('Die Datei ist leer.'));
        }
        if (strlen($data) > self::MAX_BYTES) {
            throw new InvalidArgumentException(t('Das Logo darf höchstens 1 MB groß sein.'));
        }

        $mime = self::detect($data);
        if ($mime === null) {
            throw new InvalidArgumentException(t('Bitte ein Bild als PNG, JPEG, WebP, GIF, SVG oder ICO hochladen.'));
        }
        if ($mime === 'image/svg+xml' && !self::isSafeSvg($data)) {
            throw new InvalidArgumentException(
                t('Das SVG enthält Skripte oder externe Inhalte und wird nicht übernommen.'),
            );
        }

        if ($transparent && $this->name !== self::ICON) {
            $clean = LogoBackground::process($data, $mime);
            if ($clean !== null && strlen($clean['data']) <= self::MAX_BYTES) {
                $data = $clean['data'];
                $mime = $clean['mime'];
            }
        }

        $hash = sha1($data);
        $stmt = $this->pdo->prepare(
            'INSERT INTO branding_assets (name, mime_type, data, hash) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE mime_type = VALUES(mime_type), data = VALUES(data), hash = VALUES(hash)',
        );
        $stmt->bindValue(1, $this->name);
        $stmt->bindValue(2, $mime);
        $stmt->bindValue(3, $data, PDO::PARAM_LOB);
        $stmt->bindValue(4, $hash);
        $stmt->execute();
        $this->cached = null;

        return $mime;
    }

    public function remove(): void
    {
        $this->pdo->prepare('DELETE FROM branding_assets WHERE name = ?')->execute([$this->name]);
        $this->cached = null;
    }

    public static function extension(string $mime): string
    {
        return self::TYPES[$mime] ?? 'bin';
    }

    /**
     * Erkennt das Format am Inhalt, nicht am Dateinamen.
     */
    public static function detect(string $data): ?string
    {
        if (str_starts_with($data, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }
        if (str_starts_with($data, "\xff\xd8\xff")) {
            return 'image/jpeg';
        }
        if (str_starts_with($data, 'GIF87a') || str_starts_with($data, 'GIF89a')) {
            return 'image/gif';
        }
        if (str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        if (str_starts_with($data, "\x00\x00\x01\x00")) {
            return 'image/x-icon';
        }
        $head = ltrim(substr($data, 0, 2048), "\xEF\xBB\xBF \t\r\n");
        if (
            (str_starts_with($head, '<?xml') || str_starts_with($head, '<svg') || str_starts_with($head, '<!--'))
            && preg_match('/<svg[\s>]/i', $data) === 1
        ) {
            return 'image/svg+xml';
        }

        return null;
    }

    private static function isSafeSvg(string $svg): bool
    {
        return preg_match(
            '/<\s*(script|foreignObject|iframe|embed|object)\b|\bon[a-z]+\s*=|javascript:|<!ENTITY'
            . '|xlink:href\s*=\s*["\'](?!#|data:image\/)|\bhref\s*=\s*["\'](?!#|data:image\/)/i',
            $svg,
        ) !== 1;
    }
}
