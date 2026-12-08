<?php

declare(strict_types=1);

namespace Tx9\Branding;

use GdImage;

/**
 * Macht den Hintergrund eines hochgeladenen Logos transparent.
 *
 * Viele Logos kommen als JPEG oder als PNG ohne Alphakanal: mit weißem,
 * schwarzem oder grauem Hintergrund oder sogar mit einem eingebrannten
 * „Transparenz“-Karomuster. In der Kopfleiste erscheint dann ein Kasten.
 * Hier wird ein einfarbiger (oder zweifarbig karierter) neutraler Hintergrund
 * vom Bildrand aus entfernt und der leere Rand abgeschnitten. Farbige Flächen,
 * etwa ein blaues Badge-Logo, bleiben unverändert. Bilder mit echtem
 * transparentem Rand werden nur zugeschnitten.
 */
final class LogoBackground
{
    /** Längste Kante nach dem Verkleinern (Kopfleiste zeigt 2 rem Höhe) */
    public const MAX_EDGE = 1200;
    /** Farbabstand, bis zu dem ein Pixel noch als Hintergrund gilt */
    private const TOLERANCE = 48;
    /** Höchstens so bunt (max − min der Kanäle) darf ein Hintergrund sein */
    private const MAX_CHROMA = 40;
    /** Anteil der Randpixel, den der Hintergrund abdecken muss */
    private const MIN_COVERAGE = 0.9;
    private const PADDING = 2;
    /** Grautöne knapp außerhalb der beiden Karofarben zählen noch zum Karomuster */
    private const CHECKER_MARGIN = 16;

    private const RASTER = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    /**
     * Hat das Bild einen einfarbigen oder karierten neutralen Hintergrund, den
     * process() entfernen würde? Prüft nur den Rand, ohne das Bild umzurechnen.
     * Damit weisen die Einstellungen auf Logos hin, die noch vor dieser Funktion
     * gespeichert wurden und in der Kopfleiste als Kasten erscheinen.
     */
    public static function hasRemovableBackground(string $data, string $mime): bool
    {
        if (!in_array($mime, self::RASTER, true) || !function_exists('imagecreatefromstring')) {
            return false;
        }
        $image = @imagecreatefromstring($data);
        if (!$image instanceof GdImage) {
            return false;
        }
        $image = self::truecolor($image);
        $width = imagesx($image);
        $height = imagesy($image);

        return $width >= 3 && $height >= 3
            && !self::hasTransparentBorder($image, $width, $height)
            && self::backgroundPalette($image, $width, $height) !== null;
    }

    /**
     * @return array{data: string, mime: string, removed: bool}|null null, wenn nichts zu tun ist
     */
    public static function process(string $data, string $mime): ?array
    {
        if (!in_array($mime, self::RASTER, true) || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $image = @imagecreatefromstring($data);
        if (!$image instanceof GdImage) {
            return null;
        }
        $image = self::truecolor($image);
        $width = imagesx($image);
        $height = imagesy($image);
        if ($width < 3 || $height < 3) {
            return null;
        }

        $removed = false;
        if (!self::hasTransparentBorder($image, $width, $height)) {
            $palette = self::backgroundPalette($image, $width, $height);
            if ($palette === null) {
                return null; // Kein einheitlicher neutraler Hintergrund: Bild so lassen
            }
            if (!self::floodFill($image, $width, $height, $palette)) {
                return null;
            }
            if (count($palette) > 1) {
                // Karomuster liegt auch in Innenräumen (Schleifen von 9, O, A …)
                self::clearEverywhere($image, $width, $height, $palette);
            }
            $removed = true;
        }

        $box = self::contentBox($image, $width, $height);
        if ($box === null) {
            return null; // Nach dem Entfernen bliebe nichts übrig
        }
        [$x0, $y0, $x1, $y1] = $box;
        $trimmed = $x0 > 0 || $y0 > 0 || $x1 < $width - 1 || $y1 < $height - 1;
        if (!$removed && !$trimmed) {
            return null;
        }
        $image = self::crop($image, $x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1);

        ob_start();
        imagepng($image, null, 9);
        $png = (string) ob_get_clean();

        return $png === '' ? null : ['data' => $png, 'mime' => 'image/png', 'removed' => $removed];
    }

    private static function truecolor(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1.0, self::MAX_EDGE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $out = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $out;
    }

    /**
     * @return array{int, int, int, int} r, g, b, alpha (0 deckend … 127 transparent)
     */
    private static function rgba(GdImage $image, int $x, int $y): array
    {
        $c = imagecolorat($image, $x, $y);

        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, ($c >> 24) & 0x7F];
    }

    /**
     * @return iterable<array{int, int}>
     */
    private static function border(int $width, int $height): iterable
    {
        for ($x = 0; $x < $width; $x++) {
            yield [$x, 0];
            yield [$x, $height - 1];
        }
        for ($y = 1; $y < $height - 1; $y++) {
            yield [0, $y];
            yield [$width - 1, $y];
        }
    }

    private static function hasTransparentBorder(GdImage $image, int $width, int $height): bool
    {
        $total = 0;
        $clear = 0;
        foreach (self::border($width, $height) as [$x, $y]) {
            $total++;
            if (self::rgba($image, $x, $y)[3] >= 64) {
                $clear++;
            }
        }

        return $clear >= $total * 0.25;
    }

    /**
     * Ein bis zwei neutrale Farben, die zusammen fast den ganzen Rand ausmachen
     * (einfarbig oder Karomuster).
     *
     * @return list<array{int, int, int}>|null
     */
    private static function backgroundPalette(GdImage $image, int $width, int $height): ?array
    {
        /** @var list<array{sum: array{int, int, int}, n: int}> $clusters */
        $clusters = [];
        $total = 0;
        foreach (self::border($width, $height) as [$x, $y]) {
            [$r, $g, $b] = self::rgba($image, $x, $y);
            $total++;
            $found = false;
            foreach ($clusters as $i => $cluster) {
                $n = $cluster['n'];
                $center = [$cluster['sum'][0] / $n, $cluster['sum'][1] / $n, $cluster['sum'][2] / $n];
                if (self::distance([$r, $g, $b], $center) <= self::TOLERANCE) {
                    $clusters[$i]['sum'] = [$cluster['sum'][0] + $r, $cluster['sum'][1] + $g, $cluster['sum'][2] + $b];
                    $clusters[$i]['n']++;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                if (count($clusters) >= 16) {
                    return null; // Zu bunter Rand, etwa ein Foto
                }
                $clusters[] = ['sum' => [$r, $g, $b], 'n' => 1];
            }
        }
        usort($clusters, static fn (array $a, array $b): int => $b['n'] <=> $a['n']);

        $palette = [];
        $covered = 0;
        foreach (array_slice($clusters, 0, 2) as $cluster) {
            $n = $cluster['n'];
            $color = [
                (int) round($cluster['sum'][0] / $n),
                (int) round($cluster['sum'][1] / $n),
                (int) round($cluster['sum'][2] / $n),
            ];
            if (max($color) - min($color) > self::MAX_CHROMA || $n < $total * 0.05) {
                continue;
            }
            $palette[] = $color;
            $covered += $n;
        }

        return $palette !== [] && $covered >= $total * self::MIN_COVERAGE ? $palette : null;
    }

    /**
     * @param array{int|float, int|float, int|float} $a
     * @param array{int|float, int|float, int|float} $b
     */
    private static function distance(array $a, array $b): float
    {
        return sqrt(($a[0] - $b[0]) ** 2 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2);
    }

    /**
     * Hintergrundpixel: nahe an einer Hintergrundfarbe oder, beim Karomuster,
     * ein neutraler Grauton zwischen den beiden Karofarben (Übergänge, Gitterlinien).
     *
     * @param list<array{int, int, int}> $palette
     */
    private static function matches(GdImage $image, int $x, int $y, array $palette): bool
    {
        [$r, $g, $b, $a] = self::rgba($image, $x, $y);
        if ($a >= 120) {
            return true;
        }
        foreach ($palette as $color) {
            if (self::distance([$r, $g, $b], $color) <= self::TOLERANCE) {
                return true;
            }
        }
        if (count($palette) > 1 && max($r, $g, $b) - min($r, $g, $b) <= self::MAX_CHROMA / 2) {
            $levels = array_map(static fn (array $c): int => intdiv($c[0] + $c[1] + $c[2], 3), $palette);
            $level = intdiv($r + $g + $b, 3);

            return $level >= min($levels) - self::CHECKER_MARGIN && $level <= max($levels) + self::CHECKER_MARGIN;
        }

        return false;
    }

    /**
     * @param list<array{int, int, int}> $palette
     */
    private static function clearEverywhere(GdImage $image, int $width, int $height, array $palette): void
    {
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (self::matches($image, $x, $y, $palette)) {
                    imagesetpixel($image, $x, $y, $transparent);
                }
            }
        }
    }

    /**
     * Färbt alle vom Rand aus erreichbaren Hintergrundpixel transparent.
     *
     * @param list<array{int, int, int}> $palette
     */
    private static function floodFill(GdImage $image, int $width, int $height, array $palette): bool
    {
        $seen = str_repeat("\0", $width * $height);
        $stack = [];
        foreach (self::border($width, $height) as [$x, $y]) {
            $i = $y * $width + $x;
            if ($seen[$i] === "\0" && self::matches($image, $x, $y, $palette)) {
                $seen[$i] = "\1";
                $stack[] = $i;
            }
        }
        if ($stack === []) {
            return false;
        }

        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        while ($stack !== []) {
            $i = array_pop($stack);
            $x = $i % $width;
            $y = intdiv($i, $width);
            imagesetpixel($image, $x, $y, $transparent);
            foreach ([[$x - 1, $y], [$x + 1, $y], [$x, $y - 1], [$x, $y + 1]] as [$nx, $ny]) {
                if ($nx < 0 || $ny < 0 || $nx >= $width || $ny >= $height) {
                    continue;
                }
                $n = $ny * $width + $nx;
                if ($seen[$n] === "\0" && self::matches($image, $nx, $ny, $palette)) {
                    $seen[$n] = "\1";
                    $stack[] = $n;
                }
            }
        }

        return true;
    }

    /**
     * @return array{int, int, int, int}|null x0, y0, x1, y1 des sichtbaren Inhalts
     */
    private static function contentBox(GdImage $image, int $width, int $height): ?array
    {
        $x0 = $width;
        $y0 = $height;
        $x1 = -1;
        $y1 = -1;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) < 120) {
                    $x0 = min($x0, $x);
                    $x1 = max($x1, $x);
                    $y0 = min($y0, $y);
                    $y1 = max($y1, $y);
                }
            }
        }
        if ($x1 < 0) {
            return null;
        }

        return [
            max(0, $x0 - self::PADDING),
            max(0, $y0 - self::PADDING),
            min($width - 1, $x1 + self::PADDING),
            min($height - 1, $y1 + self::PADDING),
        ];
    }

    private static function crop(GdImage $image, int $x, int $y, int $width, int $height): GdImage
    {
        $out = imagecreatetruecolor($width, $height);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopy($out, $image, 0, 0, $x, $y, $width, $height);

        return $out;
    }
}
