<?php

declare(strict_types=1);

namespace Tx9\I18n;

/**
 * Übersetzungen für Webinterface und Installer (F-ADM-08).
 *
 * Quellsprache ist Deutsch: Der deutsche Text ist zugleich der Schlüssel.
 * Jede weitere Sprache liegt als lang/<code>.php und gibt ein Array
 * deutsch => übersetzt zurück, dazu '@name' mit dem Namen der Sprache in ihr
 * selbst. Fehlt ein Eintrag, erscheint der deutsche Text. Platzhalter
 * schreibt man {name} und übergibt sie als $params.
 *
 * Eine neue Sprache hinzufügen: lang/en.php nach lang/<code>.php kopieren,
 * '@name' anpassen und die Werte übersetzen. Mehr braucht es nicht.
 *
 * Große Kataloge dürfen aufgeteilt werden: Alle Dateien in lang/<code>/*.php
 * werden zusätzlich geladen (z. B. lang/en/backup.php), damit parallele
 * Arbeiten nicht dieselbe Datei ändern.
 */
final class Translator
{
    public const SOURCE = 'de';
    public const COOKIE = 'tx9_lang';
    /** Cookie aus der Zeit vor der Umbenennung, wird gelesen, bis der neue gesetzt ist */
    public const LEGACY_COOKIE = 'cenx_lang';

    private static ?self $current = null;

    /** @var array<string, array<string, string>> */
    private array $catalogs = [];

    /** @var array<string, string>|null */
    private ?array $available = null;

    private string $locale = self::SOURCE;

    public function __construct(private readonly string $langDir)
    {
    }

    /**
     * Übersetzer, den t() verwendet. Ohne gesetzten Übersetzer gibt t() den
     * deutschen Text zurück (z. B. in der Kommandozeile).
     */
    public static function current(): ?self
    {
        return self::$current;
    }

    public static function setCurrent(?self $translator): void
    {
        self::$current = $translator;
    }

    public function locale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $this->isAvailable($locale) ? $locale : self::SOURCE;
    }

    public function isAvailable(string $locale): bool
    {
        return isset($this->available()[$locale]);
    }

    /**
     * Alle Sprachen als Code => Name in der jeweiligen Sprache, Deutsch zuerst.
     *
     * @return array<string, string>
     */
    public function available(): array
    {
        if ($this->available !== null) {
            return $this->available;
        }

        $languages = [self::SOURCE => 'Deutsch'];
        foreach (glob($this->langDir . '/*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            if (!preg_match('/^[a-z]{2}$/', $code)) {
                continue;
            }
            $languages[$code] = (string) ($this->catalog($code)['@name'] ?? $code);
        }
        $first = [self::SOURCE => $languages[self::SOURCE]];
        unset($languages[self::SOURCE]);
        ksort($languages);

        return $this->available = $first + $languages;
    }

    /**
     * @param array<string, string|int|float> $params
     */
    public function translate(string $text, array $params = []): string
    {
        $translated = $this->catalog($this->locale)[$text] ?? $text;
        if ($translated === '') {
            $translated = $text;
        }
        if ($params === []) {
            return $translated;
        }
        $replace = [];
        foreach ($params as $key => $value) {
            $replace['{' . $key . '}'] = (string) $value;
        }

        return strtr($translated, $replace);
    }

    /**
     * Wählt aus einem Accept-Language-Header die beste verfügbare Sprache.
     */
    public function negotiate(?string $header): ?string
    {
        if ($header === null || trim($header) === '') {
            return null;
        }

        $candidates = [];
        foreach (explode(',', $header) as $i => $part) {
            $pieces = explode(';', trim($part));
            $code = strtolower(substr(trim($pieces[0]), 0, 2));
            $quality = 1.0;
            foreach (array_slice($pieces, 1) as $param) {
                if (preg_match('/^\s*q=([0-9.]+)\s*$/', $param, $m)) {
                    $quality = (float) $m[1];
                }
            }
            if ($quality > 0 && $this->isAvailable($code)) {
                // Bei gleicher Gewichtung gewinnt die frühere Angabe
                $candidates[] = [$quality, -$i, $code];
            }
        }
        if ($candidates === []) {
            return null;
        }
        rsort($candidates);

        return $candidates[0][2];
    }

    /**
     * Übersetzungen der aktuellen Sprache (ohne Metadaten), z. B. für JavaScript.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_filter(
            $this->catalog($this->locale),
            static fn (string $key): bool => !str_starts_with($key, '@'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return array<string, string>
     */
    public function catalog(string $locale): array
    {
        if ($locale === self::SOURCE || !preg_match('/^[a-z]{2}$/', $locale)) {
            return [];
        }
        if (!isset($this->catalogs[$locale])) {
            $files = [$this->langDir . '/' . $locale . '.php'];
            $parts = glob($this->langDir . '/' . $locale . '/*.php') ?: [];
            sort($parts);
            $messages = [];
            foreach (array_merge($files, $parts) as $file) {
                $data = is_file($file) ? require $file : [];
                if (is_array($data)) {
                    $messages += array_map('strval', array_filter($data, 'is_scalar'));
                }
            }
            $this->catalogs[$locale] = $messages;
        }

        return $this->catalogs[$locale];
    }
}
