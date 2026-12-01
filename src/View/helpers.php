<?php

declare(strict_types=1);

use Cenx\View\View;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return View::escape($value);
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

        $german = (\Cenx\I18n\Translator::current()?->locale() ?? 'de') === 'de';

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
        $translator = \Cenx\I18n\Translator::current();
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
