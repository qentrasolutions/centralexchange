<?php

declare(strict_types=1);

use Tx9\View\View;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return View::escape($value);
    }
}

if (!function_exists('asset')) {
    /**
     * Adresse einer Datei unter public/ mit Versionsangabe (?v=…), damit
     * Browser nach einem Update die neuen Stylesheets und Skripte laden statt
     * veralteter Kopien aus ihrem Zwischenspeicher.
     */
    function asset(string $path): string
    {
        static $versions = [];
        if (!isset($versions[$path])) {
            $file = dirname(__DIR__, 2) . '/public' . $path;
            $stat = is_file($file) ? @stat($file) : false;
            $versions[$path] = $stat === false ? '' : substr(md5($stat['mtime'] . '-' . $stat['size']), 0, 10);
        }

        return $versions[$path] === '' ? $path : $path . '?v=' . $versions[$path];
    }
}

if (!function_exists('format_bytes')) {
    function format_bytes(int|float|null $bytes): string
    {
        if ($bytes === null) {
            return '–';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        $german = (\Tx9\I18n\Translator::current()?->locale() ?? 'de') === 'de';

        return number_format($bytes, $i === 0 ? 0 : 1, $german ? ',' : '.', $german ? '.' : ',') . ' ' . $units[$i];
    }
}

if (!function_exists('t')) {
    /**
     * Übersetzt einen deutschen Text in die Sprache der Anfrage (siehe Translator).
     *
     * @param array<string, string|int|float> $params Platzhalter {name}
     */
    function t(string $text, array $params = []): string
    {
        $translator = \Tx9\I18n\Translator::current();
        if ($translator !== null) {
            return $translator->translate($text, $params);
        }
        $replace = [];
        foreach ($params as $key => $value) {
            $replace['{' . $key . '}'] = (string) $value;
        }

        return strtr($text, $replace);
    }
}

if (!function_exists('tx9_duration')) {
    /**
     * Dauer in Sekunden als m:ss bzw. h:mm:ss.
     */
    function tx9_duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }
}

if (!function_exists('tx9_disposition')) {
    /**
     * Ergebnis eines Anrufs aus dem CDR, lesbar.
     */
    function tx9_disposition(string $disposition): string
    {
        return match ($disposition) {
            'ANSWERED' => t('angenommen'),
            'NO ANSWER' => t('nicht angenommen'),
            'BUSY' => t('besetzt'),
            'FAILED' => t('fehlgeschlagen'),
            'CONGESTION' => t('überlastet'),
            default => $disposition,
        };
    }
}
