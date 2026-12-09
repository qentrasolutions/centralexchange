<?php

declare(strict_types=1);

namespace Tx9\Branding;

use InvalidArgumentException;
use PDO;
use Throwable;
use Tx9\Settings\SettingsRepository;

/**
 * Erscheinungsbild der Anlage (Einstellungen > Logo und Kopfleiste):
 * Logos, Browser-Symbol, Name und Inhalt der Kopfleiste in Admin-Webinterface
 * und Webclient.
 *
 * Ohne eigene Bilder gilt das mitgelieferte TX9-Logo, in einer Fassung mit
 * weißer Schrift für dunkle Kopfleisten und einer mit dunkler Schrift für
 * helle Flächen. Welche sichtbar ist, entscheidet das Farbschema per CSS.
 */
final class Branding
{
    public const DISPLAY_BOTH = 'both';
    public const DISPLAY_LOGO = 'logo';
    public const DISPLAY_TITLE = 'title';
    public const DISPLAYS = [self::DISPLAY_BOTH, self::DISPLAY_LOGO, self::DISPLAY_TITLE];

    /** Schaltflächen der Kopfleiste, die sich ausblenden lassen (Schlüssel => Bezeichnung). */
    public const BUTTONS = [
        'design' => 'Umschalter klassisch/modern',
        'theme' => 'Umschalter Nachtmodus',
        'language' => 'Sprachauswahl',
        'help' => 'Hilfe',
    ];

    public const PLACE_ADMIN = 'admin';
    public const PLACE_WEBCLIENT = 'webclient';
    public const PLACE_BOTH = 'both';
    public const PLACES = [self::PLACE_ADMIN, self::PLACE_WEBCLIENT, self::PLACE_BOTH];

    public const MAX_LINKS = 6;
    public const MAX_TITLE = 40;
    public const MAX_LABEL = 30;
    public const DEFAULT_HELP_URL = 'https://github.com/qentrasolutions/centralexchange#readme';

    /** Mitgelieferte Bilder unter public/ (Pfad, MIME-Typ). */
    public const DEFAULT_ASSETS = [
        Logo::LOGO => ['/assets/img/tx9-logo.png', 'image/png'],
        Logo::LOGO_LIGHT => ['/assets/img/tx9-logo-dark.png', 'image/png'],
        Logo::ICON => ['/favicon.png', 'image/png'],
    ];

    /** Bei Austausch der mitgelieferten Bilder erhöhen (Cache-Busting). */
    public const DEFAULT_VERSION = 'tx9-2026-12';

    private const PREFIX = 'branding_';

    /** @var array<string, Logo> */
    private array $images = [];

    /** @var array<string, mixed>|null */
    private ?array $cachedView = null;

    public function __construct(
        PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly string $defaultTitle = 'TX9',
    ) {
        foreach (Logo::SLOTS as $slot) {
            $this->images[$slot] = new Logo($pdo, $slot);
        }
    }

    public function image(string $slot): Logo
    {
        return $this->images[$slot] ?? throw new InvalidArgumentException('Unbekanntes Branding-Bild: ' . $slot);
    }

    /**
     * Eigene Logos (Haupt- und helle Variante), die noch einen einfarbigen
     * neutralen Hintergrund haben und deshalb als Kasten in der Kopfleiste stehen.
     *
     * @return list<string> Slots
     */
    public function logosWithBackground(): array
    {
        $slots = [];
        foreach ([Logo::LOGO, Logo::LOGO_LIGHT] as $slot) {
            $image = $this->image($slot)->load();
            if ($image !== null && LogoBackground::hasRemovableBackground($image['data'], $image['mime_type'])) {
                $slots[] = $slot;
            }
        }

        return $slots;
    }

    /**
     * Gespeicherte Einstellungen, ergänzt um Vorgaben.
     *
     * @return array{title: string, display: string, buttons: array<string, bool>, help_url: string,
     *     links: list<array{label: string, url: string, place: string}>}
     */
    public function load(): array
    {
        $raw = [];
        try {
            foreach ($this->settings->all() as $name => $value) {
                if (str_starts_with($name, self::PREFIX)) {
                    $raw[substr($name, strlen(self::PREFIX))] = $value;
                }
            }
        } catch (Throwable) {
            // Vor der Einrichtung gibt es die Tabelle noch nicht
        }

        $display = $raw['display'] ?? '';
        if (!in_array($display, self::DISPLAYS, true)) {
            // Mitgeliefertes Logo enthält den Namen schon, ein eigenes (oft quadratisches) meist nicht
            $display = $this->image(Logo::LOGO)->version() === null ? self::DISPLAY_LOGO : self::DISPLAY_BOTH;
        }
        $buttons = [];
        $hidden = array_filter(explode(',', $raw['hidden_buttons'] ?? ''));
        foreach (array_keys(self::BUTTONS) as $key) {
            $buttons[$key] = !in_array($key, $hidden, true);
        }
        $links = [];
        $decoded = json_decode($raw['links'] ?? '[]', true);
        foreach (is_array($decoded) ? $decoded : [] as $link) {
            if (is_array($link) && isset($link['label'], $link['url'], $link['place'])) {
                $links[] = [
                    'label' => (string) $link['label'],
                    'url' => (string) $link['url'],
                    'place' => (string) $link['place'],
                ];
            }
        }

        return [
            'title' => ($raw['title'] ?? '') !== '' ? $raw['title'] : $this->defaultTitle,
            'display' => $display,
            'buttons' => $buttons,
            'help_url' => $raw['help_url'] ?? self::DEFAULT_HELP_URL,
            'links' => $links,
        ];
    }

    /**
     * Prüft die Eingaben aus dem Formular und gibt die bereinigten Werte zurück.
     *
     * @param array<string, mixed> $input title, display, buttons (Liste), help_url,
     *     links (Liste aus label, url, place)
     * @return array{title: string, display: string, buttons: array<string, bool>, help_url: string,
     *     links: list<array{label: string, url: string, place: string}>}
     * @throws InvalidArgumentException mit einer Meldung für den Administrator
     */
    public static function normalize(array $input): array
    {
        $title = self::clean((string) ($input['title'] ?? ''));
        if (mb_strlen($title) > self::MAX_TITLE) {
            throw new InvalidArgumentException(
                t('Der Name darf höchstens {n} Zeichen lang sein.', ['n' => self::MAX_TITLE]),
            );
        }
        $display = (string) ($input['display'] ?? self::DISPLAY_BOTH);
        if (!in_array($display, self::DISPLAYS, true)) {
            throw new InvalidArgumentException(t('Ungültige Auswahl.'));
        }
        $chosen = array_map('strval', is_array($input['buttons'] ?? null) ? $input['buttons'] : []);
        $buttons = [];
        foreach (array_keys(self::BUTTONS) as $key) {
            $buttons[$key] = in_array($key, $chosen, true);
        }
        $help = trim((string) ($input['help_url'] ?? ''));
        if ($help !== '' && !self::isSafeUrl($help)) {
            throw new InvalidArgumentException(t('Der Hilfe-Link muss mit https://, http:// oder / beginnen.'));
        }
        if ($help === '') {
            $buttons['help'] = false;
        }

        $links = [];
        foreach (is_array($input['links'] ?? null) ? $input['links'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = self::clean((string) ($row['label'] ?? ''));
            $url = trim((string) ($row['url'] ?? ''));
            if ($label === '' && $url === '') {
                continue; // leere Zeile
            }
            if ($label === '' || $url === '') {
                throw new InvalidArgumentException(t('Jeder Link braucht eine Beschriftung und eine Adresse.'));
            }
            if (mb_strlen($label) > self::MAX_LABEL) {
                throw new InvalidArgumentException(
                    t('Die Beschriftung „{label}“ ist zu lang (höchstens {n} Zeichen).', [
                        'label' => $label,
                        'n' => self::MAX_LABEL,
                    ]),
                );
            }
            if (!self::isSafeUrl($url)) {
                throw new InvalidArgumentException(
                    t('Die Adresse „{url}“ muss mit https://, http:// oder / beginnen.', ['url' => $url]),
                );
            }
            $place = (string) ($row['place'] ?? self::PLACE_BOTH);
            if (!in_array($place, self::PLACES, true)) {
                $place = self::PLACE_BOTH;
            }
            $links[] = ['label' => $label, 'url' => $url, 'place' => $place];
        }
        if (count($links) > self::MAX_LINKS) {
            throw new InvalidArgumentException(t('Höchstens {n} eigene Links.', ['n' => self::MAX_LINKS]));
        }

        return [
            'title' => $title,
            'display' => $display,
            'buttons' => $buttons,
            'help_url' => $help,
            'links' => $links,
        ];
    }

    /**
     * @param array{title: string, display: string, buttons: array<string, bool>, help_url: string,
     *     links: list<array{label: string, url: string, place: string}>} $values aus normalize()
     */
    public function save(array $values): void
    {
        $hidden = array_keys(array_filter($values['buttons'], static fn (bool $on): bool => !$on));
        $this->settings->set(self::PREFIX . 'title', $values['title']);
        $this->settings->set(self::PREFIX . 'display', $values['display']);
        $this->settings->set(self::PREFIX . 'hidden_buttons', implode(',', $hidden));
        $this->settings->set(self::PREFIX . 'help_url', $values['help_url']);
        $this->settings->set(
            self::PREFIX . 'links',
            (string) json_encode($values['links'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
        $this->cachedView = null;
    }

    /**
     * Alles, was Templates für Logo und Kopfleiste brauchen.
     *
     * @return array{title: string, showLogo: bool, showTitle: bool, logoUrl: string, logoLightUrl: string|null,
     *     iconUrl: string, iconCustom: bool, touchIconUrl: string, buttons: array<string, bool>, helpUrl: string,
     *     links: list<array{label: string, url: string, place: string, external: bool}>, custom: array<string, bool>}
     */
    public function view(): array
    {
        if ($this->cachedView !== null) {
            return $this->cachedView;
        }
        $s = $this->load();
        $logo = $this->image(Logo::LOGO)->version();
        $light = $this->image(Logo::LOGO_LIGHT)->version();
        $icon = $this->image(Logo::ICON)->version();

        if ($light !== null) {
            $lightUrl = '/branding/logo-light?v=' . $light;
        } elseif ($logo === null) {
            $lightUrl = '/branding/logo-light?v=' . self::DEFAULT_VERSION;
        } else {
            $lightUrl = null; // eigenes Logo ohne helle Variante: überall dasselbe Bild
        }
        $iconVersion = $icon ?? $logo;
        $links = [];
        foreach ($s['links'] as $link) {
            $links[] = $link + ['external' => !str_starts_with($link['url'], '/')];
        }

        return $this->cachedView = [
            'title' => $s['title'],
            'showLogo' => $s['display'] !== self::DISPLAY_TITLE,
            'showTitle' => $s['display'] !== self::DISPLAY_LOGO,
            'logoUrl' => '/branding/logo?v=' . ($logo ?? self::DEFAULT_VERSION),
            'logoLightUrl' => $lightUrl,
            'iconUrl' => '/branding/icon?v=' . ($iconVersion ?? self::DEFAULT_VERSION),
            'iconCustom' => $iconVersion !== null,
            'touchIconUrl' => $iconVersion !== null
                ? '/branding/icon?v=' . $iconVersion
                : '/assets/img/app-icon-180.png',
            'buttons' => $s['buttons'],
            'helpUrl' => $s['help_url'],
            'links' => $links,
            'custom' => [
                Logo::LOGO => $logo !== null,
                Logo::LOGO_LIGHT => $light !== null,
                Logo::ICON => $icon !== null,
            ],
        ];
    }

    /**
     * Eigene Links für eine Oberfläche (admin oder webclient).
     *
     * @param array{links: list<array{label: string, url: string, place: string, external: bool}>} $view
     * @return list<array{label: string, url: string, place: string, external: bool}>
     */
    public static function linksFor(array $view, string $place): array
    {
        return array_values(array_filter(
            $view['links'],
            static fn (array $l): bool => $l['place'] === self::PLACE_BOTH || $l['place'] === $place,
        ));
    }

    /**
     * Nur Web-Adressen und Pfade auf demselben Server, kein javascript: o. ä.
     */
    public static function isSafeUrl(string $url): bool
    {
        if (preg_match('/[\x00-\x20"<>\\\\]/', $url) === 1 || mb_strlen($url) > 500) {
            return false;
        }
        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }

        return preg_match('#^https?://[^/?\#]+#i', $url) === 1;
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
