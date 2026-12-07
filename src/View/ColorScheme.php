<?php

declare(strict_types=1);

namespace Tx9\View;

use Tx9\Settings\SettingsRepository;
use InvalidArgumentException;

/**
 * Farbschemen der Oberfläche, anlagenweit (Einstellungen > Farben).
 *
 * Ein Schema besteht aus wenigen Grundfarben (Akzent, Kopfleiste, Hintergrund,
 * Flächen, Schrift …), die ein Administrator ohne CSS-Kenntnisse per Farbwähler
 * setzt. Daraus entstehen alle CSS-Variablen von Admin-Webinterface, Anmeldung
 * und Webclient (--tx9-* und --wc-*), ausgeliefert als /theme.css.
 *
 * Es gibt zwei Schemen: eines für den Tag (hell) und eines für den Nachtmodus
 * (dunkel). Welches gilt, entscheidet jeder Browser selbst (UiTheme).
 * „Standard“ heißt: keine Änderung, die Designs (klassisch/modern) bringen
 * ihre eigenen Farben mit.
 */
final class ColorScheme
{
    public const SETTING = 'ui_color_scheme';
    public const STANDARD = 'standard';
    public const CUSTOM = 'custom';
    public const DAY = 'day';
    public const NIGHT = 'night';

    /** Grundfarben, die im Admin per Farbwähler einstellbar sind (Reihenfolge = Formular). */
    public const TOKENS = ['accent', 'chrome', 'chrome_text', 'bg', 'surface', 'text', 'muted', 'border'];

    /** Geprüfte Paare: Bezeichnung, Schrift, Untergrund (Schlüssel aus derive()). */
    public const CONTRAST_PAIRS = [
        ['Schrift auf Flächen', 'text', 'surface'],
        ['Schrift auf Hintergrund', 'text', 'bg'],
        ['Nebenschrift auf Flächen', 'muted', 'surface'],
        ['Links in Akzentfarbe', 'accent', 'surface'],
        ['Schrift auf Akzent-Knöpfen', 'on_accent', 'accent'],
        ['Schrift in der Kopfleiste', 'chrome_text', 'chrome'],
    ];

    /** Mindestkontrast nach WCAG 2.1 AA für normale Schrift. */
    public const MIN_CONTRAST = 4.5;

    /**
     * Farben der Designs ohne Schema, damit „Standard“ im Nachtmodus und als
     * Ausgangspunkt für eigene Farben dieselben Werte hat wie die CSS-Dateien.
     */
    private const BUILTIN = [
        'classic' => [
            self::DAY => [
                'accent' => '#0f6e6a', 'chrome' => '#1d2733', 'chrome_text' => '#ffffff', 'bg' => '#f3f5f7',
                'surface' => '#ffffff', 'text' => '#1d2733', 'muted' => '#5d6b7a', 'border' => '#dde2e7',
            ],
            self::NIGHT => [
                'accent' => '#3fb3ad', 'chrome' => '#0d1217', 'chrome_text' => '#e6ebf0', 'bg' => '#12181f',
                'surface' => '#1b232c', 'text' => '#e6ebf0', 'muted' => '#9aa8b6', 'border' => '#2f3b47',
            ],
        ],
        'modern' => [
            self::DAY => [
                'accent' => '#1a5fff', 'chrome' => '#0a0a0a', 'chrome_text' => '#ffffff', 'bg' => '#f2f2f2',
                'surface' => '#ffffff', 'text' => '#111111', 'muted' => '#6b6b6b', 'border' => '#e2e2e2',
            ],
            self::NIGHT => [
                'accent' => '#6b97ff', 'chrome' => '#000000', 'chrome_text' => '#f2f2f2', 'bg' => '#0b0b0b',
                'surface' => '#161616', 'text' => '#f2f2f2', 'muted' => '#9a9a9a', 'border' => '#2b2b2b',
            ],
        ],
    ];

    /**
     * Fertige Schemen. „extra“ überschreibt abgeleitete Farben, etwa Status-
     * und Präsenzfarben der Rotlicht-Variante.
     *
     * @var array<string, array{mode: string, label: string, hint: string, colors: array<string, string>,
     *     extra?: array<string, string>}>
     */
    private const PRESETS = [
        'tx9' => [
            'mode' => self::DAY,
            'label' => 'TX9 Türkis',
            'hint' => 'Passend zum TX9-Logo: tiefe Nachtblau-Kopfleiste, Türkis als Akzent',
            'colors' => [
                'accent' => '#0b7285', 'chrome' => '#0c151c', 'chrome_text' => '#e4f3f6', 'bg' => '#edf3f5',
                'surface' => '#ffffff', 'text' => '#0f1b23', 'muted' => '#4c606c', 'border' => '#cfdde3',
            ],
            'extra' => ['chrome_accent' => '#22c3d6'],
        ],
        'tx9-nacht' => [
            'mode' => self::NIGHT,
            'label' => 'TX9 Türkis Nacht',
            'hint' => 'Passend zum TX9-Logo: Schwarzblau mit leuchtendem Cyan',
            'colors' => [
                'accent' => '#2cc4d8', 'chrome' => '#05090c', 'chrome_text' => '#dcecf0', 'bg' => '#091015',
                'surface' => '#111c23', 'text' => '#dbe8ec', 'muted' => '#8ea4ae', 'border' => '#213139',
            ],
            'extra' => ['chrome_accent' => '#22c3d6'],
        ],
        'feldgrau' => [
            'mode' => self::DAY,
            'label' => 'Feldgrau',
            'hint' => 'Graugrün, ruhig und sachlich',
            'colors' => [
                'accent' => '#4a5a3a', 'chrome' => '#3a4136', 'chrome_text' => '#eceee6', 'bg' => '#e8e9e3',
                'surface' => '#f7f7f3', 'text' => '#1d2119', 'muted' => '#535a4d', 'border' => '#c8cbbe',
            ],
        ],
        'oliv' => [
            'mode' => self::DAY,
            'label' => 'Oliv',
            'hint' => 'Olivgrün mit dunkler Kopfleiste',
            'colors' => [
                'accent' => '#556b2f', 'chrome' => '#2c3519', 'chrome_text' => '#eef1df', 'bg' => '#ebede2',
                'surface' => '#fbfbf6', 'text' => '#1b2012', 'muted' => '#555c45', 'border' => '#cdd2bc',
            ],
        ],
        'sand' => [
            'mode' => self::DAY,
            'label' => 'Sand',
            'hint' => 'Wüstentarn, Coyote-Braun auf Sand',
            'colors' => [
                'accent' => '#7d5a2c', 'chrome' => '#4f3f2a', 'chrome_text' => '#f4ecdc', 'bg' => '#eee6d4',
                'surface' => '#fbf7ee', 'text' => '#2a2317', 'muted' => '#65573f', 'border' => '#d8cab0',
            ],
        ],
        'marine' => [
            'mode' => self::DAY,
            'label' => 'Marine',
            'hint' => 'Marineblau mit Messing',
            'colors' => [
                'accent' => '#1f3f7a', 'chrome' => '#121d36', 'chrome_text' => '#e9edf6', 'bg' => '#edf0f5',
                'surface' => '#ffffff', 'text' => '#111a2c', 'muted' => '#4f5a73', 'border' => '#cdd5e2',
            ],
            'extra' => ['chrome_accent' => '#c9a54b'],
        ],
        'anthrazit' => [
            'mode' => self::DAY,
            'label' => 'Anthrazit',
            'hint' => 'Stahlgrau, neutral und technisch',
            'colors' => [
                'accent' => '#3a5a75', 'chrome' => '#1e2226', 'chrome_text' => '#e7e9eb', 'bg' => '#eaecee',
                'surface' => '#ffffff', 'text' => '#15181b', 'muted' => '#555c63', 'border' => '#cfd3d7',
            ],
        ],
        'nacht' => [
            'mode' => self::NIGHT,
            'label' => 'Nacht gedämpft',
            'hint' => 'Dunkel, wenig Licht, gedämpftes Oliv',
            'colors' => [
                'accent' => '#9bb072', 'chrome' => '#090b0a', 'chrome_text' => '#c3cbbd', 'bg' => '#0d100e',
                'surface' => '#151916', 'text' => '#c9d0c3', 'muted' => '#8e978a', 'border' => '#29302b',
            ],
        ],
        'marine-nacht' => [
            'mode' => self::NIGHT,
            'label' => 'Marine Nacht',
            'hint' => 'Dunkles Marineblau für die Brücke',
            'colors' => [
                'accent' => '#7ea6e6', 'chrome' => '#060b15', 'chrome_text' => '#c6d0e4', 'bg' => '#0a111e',
                'surface' => '#111a2b', 'text' => '#d3dbea', 'muted' => '#8e9ab2', 'border' => '#24304a',
            ],
        ],
        'rotlicht' => [
            'mode' => self::NIGHT,
            'label' => 'Nachtsicht Rotlicht',
            'hint' => 'Nur Rottöne auf Schwarz, schont die Dunkelanpassung der Augen',
            'colors' => [
                'accent' => '#d4473a', 'chrome' => '#050000', 'chrome_text' => '#ec6352', 'bg' => '#080000',
                'surface' => '#120302', 'text' => '#e5594b', 'muted' => '#cd5446', 'border' => '#3a0e0a',
            ],
            'extra' => [
                'on_accent' => '#000000',
                'ok' => '#d9634e', 'warning' => '#e5794a', 'error' => '#ff4636', 'info' => '#d85c4d',
                'available' => '#e07650', 'away' => '#a85a32', 'dnd' => '#ff3b2e', 'busy' => '#ff3b2e',
                'lunch' => '#b8603e', 'trip' => '#9c3d33', 'ringing' => '#ff6a4f', 'offline' => '#5a2420',
                'avatar' => '#3a0e0a', 'avatar_fixed' => '#3a0e0a',
                'avatar_text' => '#e5594b', 'chrome_accent' => '#b3261e',
            ],
        ],
    ];

    /** Statusfarben für helle und dunkle Schemen (lesbar auf der jeweiligen Fläche). */
    private const STATUS = [
        self::DAY => ['ok' => '#196b3b', 'warning' => '#814d00', 'error' => '#b3261e', 'info' => '#2158a8'],
        self::NIGHT => ['ok' => '#6fcf97', 'warning' => '#f2b45c', 'error' => '#ff8a80', 'info' => '#8ab4ff'],
    ];

    /** Präsenzfarben im Webclient, unverändert gegenüber webclient.css. */
    private const PRESENCE = [
        'available' => '#1f9d55', 'away' => '#e08a00', 'dnd' => '#d64541', 'busy' => '#d64541',
        'lunch' => '#7cc242', 'trip' => '#8e44ad', 'ringing' => '#2463b4', 'offline' => '#9aa5b1',
    ];

    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    /**
     * Gespeicherte Wahl: je Tag und Nacht ein Schema-Schlüssel und, bei
     * „Eigene Farben“, die Grundfarben.
     *
     * @return array<string, array{preset: string, colors: array<string, string>}>
     */
    public function load(): array
    {
        $raw = json_decode($this->settings->get(self::SETTING, ''), true);
        $raw = is_array($raw) ? $raw : [];
        $result = [];
        foreach ([self::DAY, self::NIGHT] as $mode) {
            $entry = is_array($raw[$mode] ?? null) ? $raw[$mode] : [];
            $preset = is_string($entry['preset'] ?? null) ? $entry['preset'] : self::STANDARD;
            $colors = is_array($entry['colors'] ?? null) ? $entry['colors'] : [];
            try {
                $result[$mode] = self::normalizeChoice($mode, $preset, $colors);
            } catch (InvalidArgumentException) {
                $result[$mode] = ['preset' => self::STANDARD, 'colors' => []];
            }
        }

        return $result;
    }

    /**
     * @param array<string, array{preset: string, colors: array<string, string>}> $choice
     */
    public function save(array $choice): void
    {
        $this->settings->set(self::SETTING, json_encode($choice, JSON_THROW_ON_ERROR));
    }

    /**
     * Prüft eine Wahl aus dem Formular. Bei einem fertigen Schema zählen nur
     * dessen Farben, bei „Eigene Farben“ die übergebenen (#rrggbb).
     *
     * @param array<mixed> $colors
     * @return array{preset: string, colors: array<string, string>}
     */
    public static function normalizeChoice(string $mode, string $preset, array $colors): array
    {
        if ($preset === self::STANDARD) {
            return ['preset' => self::STANDARD, 'colors' => []];
        }
        if ($preset !== self::CUSTOM) {
            if (!isset(self::PRESETS[$preset]) || self::PRESETS[$preset]['mode'] !== $mode) {
                throw new InvalidArgumentException(t('Unbekanntes Farbschema.'));
            }

            return ['preset' => $preset, 'colors' => []];
        }
        $clean = [];
        foreach (self::TOKENS as $token) {
            $value = $colors[$token] ?? null;
            $hex = is_string($value) ? self::normalizeHex($value) : null;
            if ($hex === null) {
                throw new InvalidArgumentException(t('Ungültige Farbe bei „{field}“. Erwartet wird z. B. #3a4136.', [
                    'field' => t(self::tokenLabels()[$token]),
                ]));
            }
            $clean[$token] = $hex;
        }

        return ['preset' => self::CUSTOM, 'colors' => $clean];
    }

    public static function normalizeHex(string $value): ?string
    {
        $value = strtolower(trim($value));
        if (preg_match('/^#?([0-9a-f]{3})$/', $value, $m) === 1) {
            return '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
        }
        if (preg_match('/^#?([0-9a-f]{6})$/', $value, $m) === 1) {
            return '#' . $m[1];
        }

        return null;
    }

    /**
     * @return array<string, string> Grundfarbe => Bezeichnung (nicht übersetzt)
     */
    public static function tokenLabels(): array
    {
        return [
            'accent' => 'Akzent',
            'chrome' => 'Kopfleiste',
            'chrome_text' => 'Schrift in der Kopfleiste',
            'bg' => 'Hintergrund',
            'surface' => 'Flächen',
            'text' => 'Schrift',
            'muted' => 'Nebenschrift',
            'border' => 'Linien',
        ];
    }

    /**
     * @return array<string, string> Grundfarbe => Erklärung (nicht übersetzt)
     */
    public static function tokenHints(): array
    {
        return [
            'accent' => 'Knöpfe, Links, aktive Auswahl',
            'chrome' => 'Kopfleiste, im Webclient auch die Navigation',
            'chrome_text' => 'Name, Symbole und Menüs auf der Kopfleiste',
            'bg' => 'Seitenhintergrund hinter den Karten',
            'surface' => 'Karten, Tabellen, Eingabefelder',
            'text' => 'Normale Schrift',
            'muted' => 'Hinweise, Spaltenköpfe, Zeitangaben',
            'border' => 'Rahmen und Trennlinien',
        ];
    }

    /**
     * Schemen zur Auswahl für Tag oder Nacht, mit ihren Grundfarben.
     * „standard“ zeigt die Farben des klassischen Designs.
     *
     * @return array<string, array{label: string, hint: string, colors: array<string, string>,
     *     extra?: array<string, string>}>
     */
    public static function presets(string $mode): array
    {
        $list = [self::STANDARD => [
            'label' => 'Standard',
            'hint' => $mode === self::DAY ? 'Farben des gewählten Designs' : 'Dunkle Farben des gewählten Designs',
            'colors' => self::BUILTIN['classic'][$mode],
        ]];
        foreach (self::PRESETS as $key => $preset) {
            if ($preset['mode'] === $mode) {
                $list[$key] = [
                    'label' => $preset['label'],
                    'hint' => $preset['hint'],
                    'colors' => $preset['colors'],
                    'extra' => $preset['extra'] ?? [],
                ];
            }
        }

        return $list;
    }

    /**
     * Grundfarben einer Wahl (für Formular und Kontrastprüfung).
     *
     * @param array{preset: string, colors: array<string, string>} $choice
     * @return array<string, string>
     */
    public static function colorsOf(string $mode, array $choice, string $design = 'classic'): array
    {
        return match ($choice['preset']) {
            self::STANDARD => self::BUILTIN[$design === 'modern' ? 'modern' : 'classic'][$mode],
            self::CUSTOM => $choice['colors'],
            default => self::PRESETS[$choice['preset']]['colors'],
        };
    }

    /**
     * Kontrast der wichtigsten Paare nach WCAG 2.1.
     *
     * @param array<string, string> $colors Grundfarben
     * @return list<array{label: string, fg: string, bg: string, ratio: float, ok: bool}> fg/bg: abgeleitete Farbe
     */
    public static function contrastReport(array $colors, string $presetKey = self::CUSTOM): array
    {
        $vars = self::derive($colors, self::extraOf($presetKey));
        $report = [];
        foreach (self::CONTRAST_PAIRS as [$label, $fgKey, $bgKey]) {
            $ratio = self::contrast($vars[$fgKey], $vars[$bgKey]);
            $report[] = [
                'label' => $label,
                'fg' => $fgKey,
                'bg' => $bgKey,
                'ratio' => round($ratio, 1),
                'ok' => $ratio >= self::MIN_CONTRAST,
            ];
        }

        return $report;
    }

    /**
     * Vorgaben eines fertigen Schemas, die nicht aus den Grundfarben folgen.
     *
     * @return array<string, string>
     */
    public static function extraOf(string $presetKey): array
    {
        return self::PRESETS[$presetKey]['extra'] ?? [];
    }

    /**
     * Statusfarben hell/dunkel für die Vorschau im Browser.
     *
     * @return array<string, array<string, string>>
     */
    public static function statusColors(): array
    {
        return self::STATUS;
    }

    /**
     * Inhalt von /theme.css.
     */
    public function css(): string
    {
        return self::render($this->load());
    }

    /**
     * Kurzer Fingerabdruck der Einstellung, damit Browser /theme.css nach
     * jeder Änderung neu laden und es sonst lange zwischenspeichern.
     */
    public function version(): string
    {
        return substr(hash('sha256', self::render($this->load())), 0, 12);
    }

    /**
     * @param array<string, array{preset: string, colors: array<string, string>}> $choice
     */
    public static function render(array $choice): string
    {
        $css = "/* TX9 – Farbschema, erzeugt aus Einstellungen > Farben. Nicht von Hand ändern. */\n";

        // Tag: nur wenn ein Schema gewählt ist, sonst bleiben die Farben der Designs
        if ($choice[self::DAY]['preset'] !== self::STANDARD) {
            $css .= self::block(':root[lang]', self::DAY, $choice[self::DAY]);
        }

        // Nacht: das Admin-Webinterface hat ohne Schema keine dunklen Farben,
        // daher gibt es diesen Block immer. „Standard“ folgt dem Design.
        $night = $choice[self::NIGHT];
        $dark = ':root[data-theme="dark"][lang]';
        $auto = ':root[data-theme="auto"][lang], :root:not([data-theme])[lang]';
        if ($night['preset'] === self::STANDARD) {
            $modernNight = ['preset' => self::CUSTOM, 'colors' => self::BUILTIN['modern'][self::NIGHT]];
            $classicNight = ['preset' => self::CUSTOM, 'colors' => self::BUILTIN['classic'][self::NIGHT]];
            $css .= self::block($dark, self::NIGHT, $classicNight);
            $css .= self::block(':root[data-design="modern"][data-theme="dark"][lang]', self::NIGHT, $modernNight);
            $css .= "@media (prefers-color-scheme: dark) {\n"
                . self::block($auto, self::NIGHT, $classicNight)
                . self::block(
                    ':root[data-design="modern"][data-theme="auto"][lang], '
                    . ':root[data-design="modern"]:not([data-theme])[lang]',
                    self::NIGHT,
                    $modernNight,
                )
                . "}\n";
        } else {
            $css .= self::block($dark, self::NIGHT, $night);
            $css .= "@media (prefers-color-scheme: dark) {\n" . self::block($auto, self::NIGHT, $night) . "}\n";
        }

        return $css;
    }

    /**
     * @param array{preset: string, colors: array<string, string>} $choice
     */
    private static function block(string $selector, string $mode, array $choice): string
    {
        $colors = self::colorsOf($mode, $choice);
        $extra = self::extraOf($choice['preset']);
        $vars = self::variables(self::derive($colors, $extra));
        $lines = [];
        foreach ($vars as $name => $value) {
            $lines[] = "    --{$name}: {$value};";
        }
        $lines[] = '    color-scheme: ' . (self::isDark($colors['bg']) ? 'dark' : 'light') . ';';

        return $selector . " {\n" . implode("\n", $lines) . "\n}\n";
    }

    /**
     * Aus den Grundfarben abgeleitete Werte (Kontrastschrift, Abstufungen,
     * Status- und Präsenzfarben).
     *
     * @param array<string, string> $c Grundfarben
     * @param array<string, string> $extra Vorgaben eines fertigen Schemas
     * @return array<string, string>
     */
    public static function derive(array $c, array $extra = []): array
    {
        $dark = self::isDark($c['bg']);
        $status = self::STATUS[$dark ? self::NIGHT : self::DAY];
        $d = [
            'accent' => $c['accent'],
            'accent_strong' => self::mix($c['accent'], $dark ? '#ffffff' : '#000000', 0.18),
            'accent_bg' => self::mix($c['surface'], $c['accent'], $dark ? 0.22 : 0.12),
            'on_accent' => self::readableOn($c['accent']),
            'chrome' => $c['chrome'],
            'chrome_2' => self::mix($c['chrome'], $c['chrome_text'], 0.12),
            'chrome_line' => self::mix($c['chrome'], $c['chrome_text'], 0.2),
            'chrome_text' => $c['chrome_text'],
            'chrome_muted' => self::mix($c['chrome_text'], $c['chrome'], 0.25),
            'chrome_accent' => self::contrast($c['accent'], $c['chrome']) >= 3 ? $c['accent'] : $c['chrome_text'],
            'bg' => $c['bg'],
            'surface' => $c['surface'],
            'surface_2' => self::mix($c['surface'], $c['text'], 0.04),
            'border' => $c['border'],
            'line' => self::mix($c['border'], $c['surface'], 0.5),
            'field_border' => self::mix($c['border'], $c['text'], 0.15),
            'text' => $c['text'],
            'muted' => $c['muted'],
            'avatar' => self::mix($c['muted'], $c['chrome'], 0.35),
        ];
        // Dunkle Kopfleiste: Knöpfe des modernen Designs in Kopfleistenfarbe,
        // sonst (Nacht) in Schriftfarbe auf der Fläche.
        if (self::contrast($c['chrome'], $c['surface']) >= self::MIN_CONTRAST && !$dark) {
            $d['ink'] = $c['chrome'];
            $d['ink_text'] = $c['chrome_text'];
        } else {
            $d['ink'] = $c['text'];
            $d['ink_text'] = $c['surface'];
        }
        $d += $status + self::PRESENCE;
        $d = array_replace($d, $extra);
        $d['avatar_text'] ??= self::readableOn($d['avatar']);
        foreach (['ok', 'warning', 'error', 'info'] as $kind) {
            $d[$kind . '_bg'] = self::mix($c['surface'], $d[$kind], $dark ? 0.16 : 0.12);
        }
        $d['unknown_bg'] = self::mix($c['surface'], $c['muted'], 0.15);

        return $d;
    }

    /**
     * Abgeleitete Werte auf die CSS-Variablen beider Oberflächen.
     *
     * @param array<string, string> $d
     * @return array<string, string>
     */
    private static function variables(array $d): array
    {
        return [
            // Admin-Webinterface und Anmeldung
            'tx9-brand' => $d['accent'],
            'tx9-brand-dark' => $d['accent_strong'],
            'tx9-on-brand' => $d['on_accent'],
            'tx9-accent' => $d['accent'],
            'tx9-accent-dark' => $d['accent_strong'],
            'tx9-accent-bg' => $d['accent_bg'],
            'tx9-bg' => $d['bg'],
            'tx9-surface' => $d['surface'],
            'tx9-surface-2' => $d['surface_2'],
            'tx9-border' => $d['border'],
            'tx9-line' => $d['line'],
            'tx9-field-border' => $d['field_border'],
            'tx9-text' => $d['text'],
            'tx9-muted' => $d['muted'],
            'tx9-subtle' => $d['muted'],
            'tx9-ink' => $d['ink'],
            'tx9-ink-text' => $d['ink_text'],
            'tx9-ink-strong' => $d['ink'],
            'tx9-strong' => $d['text'],
            'tx9-nav-text' => $d['text'],
            'tx9-label' => $d['text'],
            'tx9-gauge-track' => $d['line'],
            'tx9-row-hover' => $d['surface_2'],
            'tx9-highlight-bg' => self::mix($d['surface'], $d['warning'], 0.06),
            'tx9-on-error' => self::readableOn($d['error']),
            'tx9-ok' => $d['ok'],
            'tx9-ok-bg' => $d['ok_bg'],
            'tx9-warning' => $d['warning'],
            'tx9-warning-bg' => $d['warning_bg'],
            'tx9-error' => $d['error'],
            'tx9-error-bg' => $d['error_bg'],
            'tx9-info' => $d['info'],
            'tx9-info-bg' => $d['info_bg'],
            'tx9-unknown' => $d['muted'],
            'tx9-unknown-bg' => $d['unknown_bg'],
            'tx9-chrome' => $d['chrome'],
            'tx9-chrome-2' => $d['chrome_2'],
            'tx9-chrome-line' => $d['chrome_line'],
            'tx9-chrome-text' => $d['chrome_muted'],
            'tx9-chrome-strong' => $d['chrome_text'],
            'tx9-chrome-accent' => $d['chrome_accent'],
            'tx9-topbar-bg' => $d['chrome'],
            'tx9-topbar-text' => $d['chrome_muted'],
            'tx9-topbar-strong' => $d['chrome_text'],
            'tx9-topbar-hover' => $d['chrome_2'],
            'tx9-topbar-line' => $d['chrome_line'],
            'tx9-brand-mark' => $d['chrome_accent'],
            // Logo-Variante je Untergrund (Hauptlogo hell beschriftet, Variante dunkel)
            'tx9-logo-chrome-main' => self::readableOn($d['chrome']) === '#ffffff' ? 'block' : 'none',
            'tx9-logo-chrome-alt' => self::readableOn($d['chrome']) === '#ffffff' ? 'none' : 'block',
            'tx9-logo-surface-main' => self::readableOn($d['surface']) === '#ffffff' ? 'block' : 'none',
            'tx9-logo-surface-alt' => self::readableOn($d['surface']) === '#ffffff' ? 'none' : 'block',
            'tx9-brand-mark-text' => self::readableOn($d['chrome_accent']),
            // Webclient
            'wc-brand' => $d['accent'],
            'wc-brand-strong' => $d['accent_strong'],
            'wc-on-brand' => $d['on_accent'],
            'wc-ink' => $d['ink'],
            'wc-ink-text' => $d['ink_text'],
            'wc-chrome' => $d['chrome'],
            'wc-chrome-2' => $d['chrome_2'],
            'wc-chrome-line' => $d['chrome_line'],
            'wc-chrome-text' => $d['chrome_muted'],
            'wc-chrome-strong' => $d['chrome_text'],
            'wc-chrome-accent' => $d['chrome_accent'],
            'wc-bg' => $d['bg'],
            'wc-surface' => $d['surface'],
            'wc-surface-2' => $d['surface_2'],
            'wc-border' => $d['border'],
            'wc-text' => $d['text'],
            'wc-muted' => $d['muted'],
            'wc-danger' => $d['error'],
            'wc-available' => $d['available'],
            'wc-away' => $d['away'],
            'wc-dnd' => $d['dnd'],
            'wc-lunch' => $d['lunch'],
            'wc-trip' => $d['trip'],
            'wc-busy' => $d['busy'],
            'wc-ringing' => $d['ringing'],
            'wc-offline' => $d['offline'],
            'wc-star' => $d['warning'],
            'wc-banner-bg' => $d['warning_bg'],
            'wc-banner-text' => $d['warning'],
            'wc-banner-error-bg' => $d['error_bg'],
            'wc-banner-error-text' => $d['error'],
            'wc-banner-line' => self::mix($d['warning_bg'], $d['warning'], 0.25),
            'wc-banner-error-line' => self::mix($d['error_bg'], $d['error'], 0.25),
            'wc-receipt-read' => $d['on_accent'],
            'wc-avatar' => $d['avatar'],
            'wc-avatar-text' => $d['avatar_text'],
            'wc-brand-mark' => $d['chrome_accent'],
            'wc-brand-mark-text' => self::readableOn($d['chrome_accent']),
        ] + (isset($d['avatar_fixed']) ? ['wc-avatar-fixed' => $d['avatar_fixed']] : []);
    }

    public static function isDark(string $hex): bool
    {
        return self::luminance($hex) < 0.2;
    }

    /**
     * Schwarz oder Weiß, je nachdem was auf der Farbe besser lesbar ist.
     */
    public static function readableOn(string $hex): string
    {
        return self::contrast('#ffffff', $hex) >= self::contrast('#111111', $hex) ? '#ffffff' : '#111111';
    }

    /**
     * Kontrastverhältnis nach WCAG 2.1 (1 bis 21).
     */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);
        $lin = static function (int $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    }

    /**
     * Mischung zweier Farben: $weight ist der Anteil von $b (0 bis 1).
     */
    public static function mix(string $a, string $b, float $weight): string
    {
        $ca = self::rgb($a);
        $cb = self::rgb($b);
        $out = '#';
        for ($i = 0; $i < 3; $i++) {
            $out .= sprintf('%02x', (int) round($ca[$i] * (1 - $weight) + $cb[$i] * $weight));
        }

        return $out;
    }

    /**
     * @return array{int, int, int}
     */
    private static function rgb(string $hex): array
    {
        $hex = self::normalizeHex($hex) ?? '#000000';

        return [
            (int) hexdec(substr($hex, 1, 2)),
            (int) hexdec(substr($hex, 3, 2)),
            (int) hexdec(substr($hex, 5, 2)),
        ];
    }
}
