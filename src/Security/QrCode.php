<?php

declare(strict_types=1);

namespace CentralExchange\Security;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR-Code als SVG, serverseitig erzeugt. Das TOTP-Geheimnis verlässt den
 * Server also nie Richtung eines fremden QR-Dienstes.
 */
final class QrCode
{
    public static function svg(string $data, int $size = 220): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));
        $svg = $writer->writeString($data);

        // XML-Deklaration entfernen, damit das SVG direkt ins HTML eingebettet werden kann.
        return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }
}
