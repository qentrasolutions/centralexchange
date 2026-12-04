<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\I18n;

use Cenx\Backup\Schedule;
use Cenx\I18n\Translator;
use Cenx\Installer\InstallerController;
use Cenx\Navigation\AdminNavigation;
use Cenx\View\ColorScheme;
use Cenx\View\UiDesign;
use Cenx\View\UiTheme;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Jeder Text in t('…') braucht eine Übersetzung in jeder Sprachdatei.
 * Neue Texte also gleich in lang/en.php eintragen (und in jeder weiteren Sprache).
 */
final class CatalogTest extends TestCase
{
    public function testEveryLanguageTranslatesEveryText(): void
    {
        $root = dirname(__DIR__, 3);
        $texts = self::collect([$root . '/src', $root . '/templates']);
        foreach (glob($root . '/public/assets/js/*.js') ?: [] as $script) {
            // Im JavaScript heißt die Übersetzungsfunktion ebenfalls t('…') (window.cenxT)
            preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($script), $m);
            foreach ($m[1] as $text) {
                $texts[stripslashes($text)] = basename($script);
            }
        }
        foreach (Schedule::LABELS + Schedule::WEEKDAYS as $label) {
            $texts[$label] = 'Schedule';
        }
        foreach (AdminNavigation::items() as $item) {
            $texts[$item['label']] = 'AdminNavigation';
        }
        foreach (AdminNavigation::settingsTabs() as $label) {
            $texts[$label] = 'AdminNavigation::settingsTabs';
        }
        foreach (UiDesign::options() as $label) {
            $texts[$label] = 'UiDesign::options';
        }
        foreach (UiTheme::options() as $label) {
            $texts[$label] = 'UiTheme::options';
        }
        foreach ([...array_values(ColorScheme::tokenLabels()), ...array_values(ColorScheme::tokenHints())] as $label) {
            $texts[$label] = 'ColorScheme::tokens';
        }
        foreach (ColorScheme::CONTRAST_PAIRS as [$label]) {
            $texts[$label] = 'ColorScheme::CONTRAST_PAIRS';
        }
        foreach ([ColorScheme::DAY, ColorScheme::NIGHT] as $mode) {
            foreach (ColorScheme::presets($mode) as $preset) {
                $texts[$preset['label']] = 'ColorScheme::presets';
                $texts[$preset['hint']] = 'ColorScheme::presets';
            }
        }
        foreach (InstallerController::STEPS as $label) {
            $texts[$label] = 'InstallerController::STEPS';
        }
        self::assertGreaterThan(50, count($texts));

        $translator = new Translator($root . '/lang');
        foreach (array_keys($translator->available()) as $locale) {
            if ($locale === Translator::SOURCE) {
                continue;
            }
            $catalog = $translator->catalog($locale);
            $missing = [];
            foreach ($texts as $text => $where) {
                if (!isset($catalog[$text]) || $catalog[$text] === '') {
                    $missing[] = "{$where}: {$text}";
                }
            }
            self::assertSame([], $missing, "lang/{$locale}.php: Übersetzungen fehlen");

            foreach ($catalog as $text => $translated) {
                if (str_starts_with($text, '@')) {
                    continue;
                }
                preg_match_all('/\{(\w+)\}/', $text, $expected);
                preg_match_all('/\{(\w+)\}/', $translated, $actual);
                $want = $expected[1];
                $got = $actual[1];
                sort($want);
                sort($got);
                self::assertSame($want, $got, "lang/{$locale}.php: Platzhalter in „{$text}“");
            }
        }
    }

    public function testExtractorReadsConcatenatedLiterals(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cenx-i18n');
        file_put_contents($file, "<?php t('Eins'); t(\n 'Zwei, '\n . 'drei', ['a' => 1]); t(\$dynamisch); \$x->t('nicht');");
        $texts = self::extract($file);
        unlink($file);

        self::assertSame(['Eins', 'Zwei, drei'], array_keys($texts));
    }

    /**
     * @param list<string> $dirs
     * @return array<string, string> Text => Datei
     */
    private static function collect(array $dirs): array
    {
        $texts = [];
        foreach ($dirs as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($files as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $texts += self::extract($file->getPathname());
                }
            }
        }

        return $texts;
    }

    /**
     * Literale (auch mit . verkettet) als erstes Argument von t().
     *
     * @return array<string, string>
     */
    private static function extract(string $path): array
    {
        $tokens = array_values(array_filter(
            token_get_all((string) file_get_contents($path)),
            static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));
        $texts = [];
        $count = count($tokens);
        for ($i = 0; $i < $count - 2; $i++) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_STRING || $token[1] !== 't' || $tokens[$i + 1] !== '(') {
                continue;
            }
            $before = $tokens[$i - 1] ?? null;
            if (is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                continue;
            }
            $text = '';
            $j = $i + 2;
            $literal = true;
            while ($j < $count && $tokens[$j] !== ',' && $tokens[$j] !== ')') {
                $part = $tokens[$j];
                if (is_array($part) && $part[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $text .= (string) eval('return ' . $part[1] . ';');
                } elseif ($part !== '.') {
                    $literal = false;
                    break;
                }
                $j++;
            }
            if ($literal && $text !== '') {
                $texts[$text] = basename($path);
            }
        }

        return $texts;
    }
}
