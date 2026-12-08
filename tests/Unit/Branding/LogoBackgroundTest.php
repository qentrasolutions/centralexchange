<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit\Branding;

use GdImage;
use PHPUnit\Framework\TestCase;
use Tx9\Branding\LogoBackground;

final class LogoBackgroundTest extends TestCase
{
    protected function setUp(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD fehlt');
        }
    }

    public function testWhiteBackgroundBecomesTransparentAndIsTrimmed(): void
    {
        $result = LogoBackground::process($this->png([255, 255, 255], [10, 60, 200]), 'image/png');

        self::assertNotNull($result);
        self::assertTrue($result['removed']);
        self::assertSame('image/png', $result['mime']);
        $image = $this->load($result['data']);
        self::assertSame(127, $this->alpha($image, 0, 0));
        self::assertSame(0, $this->alpha($image, (int) (imagesx($image) / 2), 4));
        self::assertLessThan(300, imagesx($image));
    }

    public function testCheckerboardJpegBecomesTransparentIncludingInnerHoles(): void
    {
        $image = imagecreatetruecolor(300, 120);
        for ($y = 0; $y < 120; $y += 10) {
            for ($x = 0; $x < 300; $x += 10) {
                $shade = (($x + $y) / 10) % 2 === 0 ? 35 : 115;
                imagefilledrectangle($image, $x, $y, $x + 9, $y + 9, imagecolorallocate($image, $shade, $shade, $shade));
            }
        }
        // Weißer Ring mit kariertem Innenraum
        imagefilledellipse($image, 150, 60, 80, 80, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 140, 50, 159, 69, imagecolorallocate($image, 35, 35, 35));
        ob_start();
        imagejpeg($image, null, 90);
        $jpeg = (string) ob_get_clean();

        $result = LogoBackground::process($jpeg, 'image/jpeg');

        self::assertNotNull($result);
        self::assertTrue($result['removed']);
        $out = $this->load($result['data']);
        $cx = intdiv(imagesx($out), 2);
        $cy = intdiv(imagesy($out), 2);
        self::assertSame(127, $this->alpha($out, $cx, $cy), 'Innenraum transparent');
        self::assertSame(0, $this->alpha($out, $cx, $cy - 30), 'Ring bleibt');
    }

    public function testDetectsPlainBackgroundOfStoredLogo(): void
    {
        self::assertTrue(LogoBackground::hasRemovableBackground($this->png([0, 0, 0], [0, 147, 255]), 'image/png'));
        self::assertTrue(LogoBackground::hasRemovableBackground($this->png([255, 255, 255], [10, 60, 200]), 'image/png'));
        self::assertFalse(LogoBackground::hasRemovableBackground($this->png([20, 80, 200], [255, 255, 255]), 'image/png'));

        $clean = LogoBackground::process($this->png([0, 0, 0], [0, 147, 255]), 'image/png');
        self::assertNotNull($clean);
        self::assertFalse(LogoBackground::hasRemovableBackground($clean['data'], $clean['mime']), 'nach dem Entfernen kein Hinweis mehr');
        self::assertFalse(LogoBackground::hasRemovableBackground('<svg/>', 'image/svg+xml'));
    }

    public function testColouredBackgroundIsKept(): void
    {
        self::assertNull(LogoBackground::process($this->png([20, 60, 200], [255, 255, 255]), 'image/png'));
    }

    public function testSvgIsLeftAlone(): void
    {
        self::assertNull(LogoBackground::process('<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml'));
    }

    /**
     * @param array{int, int, int} $background
     * @param array{int, int, int} $foreground
     */
    private function png(array $background, array $foreground): string
    {
        $image = imagecreatetruecolor(400, 150);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$background));
        imagefilledrectangle($image, 60, 40, 340, 110, imagecolorallocate($image, ...$foreground));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function load(string $data): GdImage
    {
        $image = imagecreatefromstring($data);
        self::assertInstanceOf(GdImage::class, $image);

        return $image;
    }

    private function alpha(GdImage $image, int $x, int $y): int
    {
        return (imagecolorat($image, $x, $y) >> 24) & 0x7F;
    }
}
