<?php

declare(strict_types=1);

namespace Cenx\Navigation;

use Cenx\Admin\Module;
use Throwable;

/**
 * Schnellsuche oben im Admin-Menü: findet Seiten und Reiter des Menüs sowie
 * Einträge der Verwaltungsbereiche (Nebenstellen, Benutzer, Trunks …) und
 * liefert jeweils den Link dorthin.
 */
final class QuickSearch
{
    /** Höchstens so viele Einträge je Bereich */
    public const PER_MODULE = 5;

    /** Höchstens so viele Treffer insgesamt */
    public const LIMIT = 30;

    /**
     * @param list<Module> $modules
     */
    public function __construct(private readonly array $modules)
    {
    }

    /**
     * @return list<array{group: string, label: string, detail: string, url: string, icon: string}>
     */
    public function search(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $results = $this->pages($query);
        // Einträge erst ab zwei Zeichen, sonst passt fast alles
        if (mb_strlen($query) >= 2) {
            foreach ($this->modules as $module) {
                foreach ($this->entries($module, $query) as $entry) {
                    $results[] = $entry;
                }
            }
        }

        return array_slice($results, 0, self::LIMIT);
    }

    /**
     * Menüpunkte und ihre Reiter, deren Name (übersetzt oder deutsch) passt.
     * Treffer am Wortanfang stehen vorne.
     *
     * @return list<array{group: string, label: string, detail: string, url: string, icon: string}>
     */
    private function pages(string $query): array
    {
        $scored = [];
        foreach ($this->catalog() as $page) {
            $score = self::score($query, [$page['label'], $page['original'], $page['detail']]);
            if ($score !== null) {
                $scored[] = [$score, [
                    'group' => t('Seiten'),
                    'label' => $page['label'],
                    'detail' => $page['detail'],
                    'url' => $page['url'],
                    'icon' => $page['icon'],
                ]];
            }
        }
        usort($scored, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($scored, 1);
    }

    /**
     * Alle Seiten der Navigation samt Reitern (Einstellungen, Eingehende Regeln …).
     *
     * @return list<array{label: string, original: string, detail: string, url: string, icon: string}>
     */
    private function catalog(): array
    {
        $pages = [];
        $seen = [];
        $add = function (string $url, string $original, string $detail, string $icon) use (&$pages, &$seen): void {
            if (isset($seen[$url])) {
                return;
            }
            $seen[$url] = true;
            $pages[] = ['label' => t($original), 'original' => $original, 'detail' => $detail, 'url' => $url,
                'icon' => $icon];
        };

        foreach (AdminNavigation::items() as $item) {
            $add($item['path'], $item['label'], '', $item['icon']);
        }
        $sections = [];
        foreach (AdminNavigation::items() as $item) {
            foreach (array_merge([$item['path']], $item['also'] ?? []) as $path) {
                $sections[$path] = $item;
            }
        }
        foreach (AdminNavigation::settingsTabs() as $path => $label) {
            $add($path, $label, t('Einstellungen'), 'settings');
        }
        foreach ($this->modules as $module) {
            foreach ($module->tabs() as $path => $label) {
                $section = $sections[$path] ?? null;
                // Reiter, die selbst ein Menüpunkt sind, stehen schon oben
                $add($path, $label, $section !== null ? t($section['label']) : '', $section['icon'] ?? 'menu');
            }
        }
        $add('/account', 'Mein Konto', '', 'user');

        return $pages;
    }

    /**
     * @return list<array{group: string, label: string, detail: string, url: string, icon: string}>
     */
    private function entries(Module $module, string $query): array
    {
        try {
            $rows = $module->rows($query);
        } catch (Throwable) {
            return []; // ein Bereich mit Problemen soll die Suche nicht verhindern
        }
        $columns = array_keys($module->columns());
        $icon = 'menu';
        foreach (AdminNavigation::items() as $item) {
            if (in_array($module->path(), array_merge([$item['path']], $item['also'] ?? []), true)) {
                $icon = $item['icon'];
            }
        }

        $entries = [];
        foreach (array_slice($rows, 0, self::PER_MODULE) as $row) {
            if (!isset($row['id'])) {
                continue;
            }
            $label = isset($columns[0]) ? trim($module->cell($columns[0], $row)) : '';
            $detail = isset($columns[1]) ? trim($module->cell($columns[1], $row)) : '';
            if ($label === '') {
                $label = $detail !== '' ? $detail : '#' . $row['id'];
                $detail = '';
            }
            $entries[] = [
                'group' => $module->title(),
                'label' => $label,
                'detail' => $detail,
                'url' => $module->path() . '/edit?id=' . rawurlencode((string) $row['id']),
                'icon' => $icon,
            ];
        }

        return $entries;
    }

    /**
     * Kleinere Zahl = besserer Treffer, null = passt nicht.
     *
     * @param list<string> $texts
     */
    private static function score(string $query, array $texts): ?int
    {
        $best = null;
        foreach ($texts as $index => $text) {
            if ($text === '') {
                continue;
            }
            $position = mb_stripos($text, $query);
            if ($position === false) {
                continue;
            }
            $wordStart = $position === 0 || preg_match('/[\s(\/-]/u', mb_substr($text, $position - 1, 1)) === 1;
            // Name vor Bereich, Anfang vor Wortanfang vor Mitte
            $score = ($index === 2 ? 10 : 0) + ($position === 0 ? 0 : ($wordStart ? 1 : 2));
            $best = $best === null ? $score : min($best, $score);
        }

        return $best;
    }
}
