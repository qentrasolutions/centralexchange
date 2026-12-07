<?php

declare(strict_types=1);

namespace Tx9\Dashboard;

use PDO;

/**
 * Anordnung der Dashboard-Kacheln je Konto: Reihenfolge, sichtbar oder
 * ausgeblendet und Breite. Gespeichert als JSON in users.dashboard_layout;
 * NULL steht für die Standard-Anordnung.
 *
 * Neue Kacheln späterer Versionen erscheinen bei gespeicherten Anordnungen an
 * ihrer Standard-Position und mit ihrer Standard-Sichtbarkeit; unbekannte
 * Einträge (entfernte Kacheln) fallen weg.
 */
final class DashboardLayout
{
    /** Breiten im Raster aus sechs Spalten */
    public const SIZES = ['third' => 2, 'half' => 3, 'two-thirds' => 4, 'full' => 6];

    /**
     * Standard: Reihenfolge, Sichtbarkeit, Breite und Titel (nicht übersetzt).
     *
     * @var array<string, array{visible: bool, size: string, title: string}>
     */
    public const TILES = [
        'system' => ['visible' => true, 'size' => 'third', 'title' => 'Systemstatus'],
        'pbx' => ['visible' => true, 'size' => 'third', 'title' => 'Anlagenstatus'],
        'info' => ['visible' => true, 'size' => 'third', 'title' => 'Informationen'],
        'phones' => ['visible' => true, 'size' => 'half', 'title' => 'Telefone: angemeldet, aber nicht erreichbar'],
        'nodes' => ['visible' => true, 'size' => 'half', 'title' => 'Knotenverbund'],
        'tls' => ['visible' => false, 'size' => 'third', 'title' => 'Verschlüsselung (TLS)'],
        'quicklinks' => ['visible' => true, 'size' => 'full', 'title' => 'Schnellzugriff'],
        'events' => ['visible' => true, 'size' => 'full', 'title' => 'Ereignisprotokoll'],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array{id: string, visible: bool, size: string}>
     */
    public static function defaults(): array
    {
        $tiles = [];
        foreach (self::TILES as $id => $tile) {
            $tiles[] = ['id' => $id, 'visible' => $tile['visible'], 'size' => $tile['size']];
        }

        return $tiles;
    }

    /**
     * Bereinigt eine Anordnung: nur bekannte Kacheln, jede einmal, fehlende an
     * ihrer Standard-Position ergänzt.
     *
     * @param mixed $tiles Liste aus dem Browser oder der Datenbank
     * @return list<array{id: string, visible: bool, size: string}>
     */
    public static function normalize(mixed $tiles): array
    {
        $result = [];
        foreach (is_array($tiles) ? $tiles : [] as $tile) {
            if (!is_array($tile)) {
                continue;
            }
            $id = $tile['id'] ?? null;
            if (!is_string($id) || !isset(self::TILES[$id]) || isset($result[$id])) {
                continue;
            }
            $size = $tile['size'] ?? null;
            $visible = $tile['visible'] ?? self::TILES[$id]['visible'];
            $result[$id] = [
                'id' => $id,
                'visible' => $visible === true || $visible === 1 || $visible === '1' || $visible === 'true',
                'size' => is_string($size) && isset(self::SIZES[$size]) ? $size : self::TILES[$id]['size'],
            ];
        }

        // Fehlende Kacheln hinter ihren Standard-Vorgänger setzen
        $ordered = array_values($result);
        $previous = null;
        foreach (self::defaults() as $default) {
            if (!isset($result[$default['id']])) {
                $at = 0;
                if ($previous !== null) {
                    foreach ($ordered as $i => $tile) {
                        if ($tile['id'] === $previous) {
                            $at = $i + 1;
                            break;
                        }
                    }
                }
                array_splice($ordered, $at, 0, [$default]);
            }
            $previous = $default['id'];
        }

        return $ordered;
    }

    /**
     * @return list<array{id: string, visible: bool, size: string}>
     */
    public function forUser(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT dashboard_layout FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $raw = $stmt->fetchColumn();
        if (!is_string($raw) || $raw === '') {
            return self::defaults();
        }

        return self::normalize(json_decode($raw, true));
    }

    /**
     * @return list<array{id: string, visible: bool, size: string}> gespeicherte Anordnung
     */
    public function save(int $userId, mixed $tiles): array
    {
        $layout = self::normalize($tiles);
        $this->pdo->prepare('UPDATE users SET dashboard_layout = ? WHERE id = ?')->execute([
            $layout === self::defaults() ? null : json_encode($layout, JSON_THROW_ON_ERROR),
            $userId,
        ]);

        return $layout;
    }

    /**
     * @return list<array{id: string, visible: bool, size: string}>
     */
    public function reset(int $userId): array
    {
        $this->pdo->prepare('UPDATE users SET dashboard_layout = NULL WHERE id = ?')->execute([$userId]);

        return self::defaults();
    }
}
