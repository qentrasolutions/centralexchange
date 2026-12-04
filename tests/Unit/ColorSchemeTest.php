<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\View\ColorScheme;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Farbschemen: fertige Schemen gut lesbar, Eingaben geprüft, theme.css
 * überschreibt die Designs nur, wenn ein Schema gewählt ist.
 */
final class ColorSchemeTest extends TestCase
{
    private const STANDARD = [
        'day' => ['preset' => 'standard', 'colors' => []],
        'night' => ['preset' => 'standard', 'colors' => []],
    ];

    public function testEveryPresetIsLegible(): void
    {
        foreach ([ColorScheme::DAY, ColorScheme::NIGHT] as $mode) {
            foreach (ColorScheme::presets($mode) as $key => $preset) {
                self::assertSame(ColorScheme::TOKENS, array_keys($preset['colors']), $key);
                foreach (ColorScheme::contrastReport($preset['colors'], $key) as $row) {
                    self::assertTrue($row['ok'], "{$mode}/{$key}: {$row['label']} nur {$row['ratio']}:1");
                }
                // Statusmarken (Text auf getöntem Grund) ebenfalls lesbar
                $d = ColorScheme::derive($preset['colors'], ColorScheme::extraOf($key));
                foreach (['ok', 'warning', 'error', 'info'] as $kind) {
                    self::assertGreaterThanOrEqual(
                        ColorScheme::MIN_CONTRAST,
                        ColorScheme::contrast($d[$kind], $d[$kind . '_bg']),
                        "{$mode}/{$key}: {$kind}",
                    );
                }
            }
        }
    }

    public function testDayAndNightPresetsAreLightAndDark(): void
    {
        foreach (ColorScheme::presets(ColorScheme::DAY) as $key => $preset) {
            self::assertFalse(ColorScheme::isDark($preset['colors']['bg']), $key);
        }
        foreach (ColorScheme::presets(ColorScheme::NIGHT) as $key => $preset) {
            self::assertTrue(ColorScheme::isDark($preset['colors']['bg']), $key);
        }
        self::assertArrayHasKey('rotlicht', ColorScheme::presets(ColorScheme::NIGHT));
        self::assertArrayNotHasKey('rotlicht', ColorScheme::presets(ColorScheme::DAY));
    }

    public function testRedLightUsesOnlyRedTones(): void
    {
        $preset = ColorScheme::presets(ColorScheme::NIGHT)['rotlicht'];
        $d = ColorScheme::derive($preset['colors'], ColorScheme::extraOf('rotlicht'));
        foreach (['text', 'muted', 'accent', 'chrome_text', 'ok', 'warning', 'error', 'info', 'available', 'ringing'] as $key) {
            $hex = $d[$key];
            $r = hexdec(substr($hex, 1, 2));
            $g = hexdec(substr($hex, 3, 2));
            $b = hexdec(substr($hex, 5, 2));
            self::assertGreaterThan(max($g, $b) * 1.5, $r, "{$key} {$hex} ist nicht rot genug");
        }
    }

    public function testNormalizesHexColors(): void
    {
        self::assertSame('#aabbcc', ColorScheme::normalizeHex('#ABC'));
        self::assertSame('#3a4136', ColorScheme::normalizeHex(' 3A4136 '));
        self::assertNull(ColorScheme::normalizeHex('red'));
        self::assertNull(ColorScheme::normalizeHex('#12345'));
        self::assertNull(ColorScheme::normalizeHex('#123456; background: url(x)'));
    }

    public function testChoiceValidation(): void
    {
        self::assertSame(
            ['preset' => 'oliv', 'colors' => []],
            ColorScheme::normalizeChoice('day', 'oliv', ['accent' => 'ignoriert']),
        );
        $custom = ColorScheme::normalizeChoice('night', 'custom', array_fill_keys(ColorScheme::TOKENS, '#ABC'));
        self::assertSame('#aabbcc', $custom['colors']['accent']);

        foreach ([['day', 'rotlicht', []], ['night', 'neon', []], ['day', 'custom', ['accent' => '#fff']]] as [$m, $p, $c]) {
            try {
                ColorScheme::normalizeChoice($m, $p, $c);
                self::fail("{$m}/{$p} hätte abgelehnt werden müssen");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testStandardKeepsDesignColorsAndAddsNight(): void
    {
        $css = ColorScheme::render(self::STANDARD);
        self::assertStringNotContainsString(":root[lang] {", $css);
        self::assertStringContainsString(':root[data-theme="dark"][lang] {', $css);
        self::assertStringContainsString(':root[data-design="modern"][data-theme="dark"][lang] {', $css);
        self::assertStringContainsString('@media (prefers-color-scheme: dark)', $css);
        self::assertStringContainsString('color-scheme: dark;', $css);
        self::assertStringNotContainsString('color-scheme: light;', $css);
    }

    public function testCustomSchemeSetsAllVariables(): void
    {
        $css = ColorScheme::render([
            'day' => ['preset' => 'marine', 'colors' => []],
            'night' => ['preset' => 'rotlicht', 'colors' => []],
        ]);
        self::assertStringContainsString(":root[lang] {\n    --cenx-brand: #1f3f7a;", $css);
        self::assertStringContainsString('--wc-brand: #1f3f7a;', $css);
        self::assertStringContainsString('--cenx-topbar-bg: #121d36;', $css);
        // Nacht: Rotlicht, nicht das dunkle Standardschema des modernen Designs
        self::assertStringNotContainsString('[data-design="modern"]', $css);
        self::assertStringContainsString('--wc-available: #e07650;', $css);
        self::assertStringContainsString('--cenx-on-brand: #000000;', $css);
    }

    public function testDarkHeaderTintsModernButtons(): void
    {
        $oliv = ColorScheme::presets(ColorScheme::DAY)['oliv']['colors'];
        $d = ColorScheme::derive($oliv);
        self::assertSame($oliv['chrome'], $d['ink']);
        self::assertSame($oliv['chrome_text'], $d['ink_text']);

        $night = ColorScheme::presets(ColorScheme::NIGHT)['nacht']['colors'];
        $d = ColorScheme::derive($night);
        self::assertSame($night['text'], $d['ink']);
        self::assertSame('#111111', $d['on_accent']);
    }

    public function testContrastMatchesWcag(): void
    {
        self::assertEqualsWithDelta(21.0, ColorScheme::contrast('#000000', '#ffffff'), 0.01);
        self::assertEqualsWithDelta(4.54, ColorScheme::contrast('#767676', '#ffffff'), 0.01);
        self::assertSame('#808080', ColorScheme::mix('#000000', '#ffffff', 0.5));
    }
}
