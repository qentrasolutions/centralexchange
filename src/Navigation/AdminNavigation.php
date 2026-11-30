<?php

declare(strict_types=1);

namespace CentralExchange\Navigation;

/**
 * Seitennavigation des Admin-Webinterface in der Reihenfolge von F-UI-01.
 */
final class AdminNavigation
{
    /**
     * @return list<array{path: string, label: string, icon: string, ready: bool}>
     */
    public static function items(): array
    {
        return [
            ['path' => '/', 'label' => 'Dashboard', 'icon' => 'dashboard', 'ready' => true],
            ['path' => '/phones', 'label' => 'Telefone', 'icon' => 'phone', 'ready' => false],
            ['path' => '/extensions', 'label' => 'Nebenstellen', 'icon' => 'extension', 'ready' => false],
            ['path' => '/groups', 'label' => 'Gruppen', 'icon' => 'groups', 'ready' => false],
            ['path' => '/contacts', 'label' => 'Kontakte', 'icon' => 'contacts', 'ready' => false],
            ['path' => '/trunks', 'label' => 'SIP-Trunks', 'icon' => 'trunk', 'ready' => false],
            ['path' => '/inbound-rules', 'label' => 'Eingehende Regeln', 'icon' => 'inbound', 'ready' => false],
            ['path' => '/outbound-rules', 'label' => 'Ausgehende Regeln', 'icon' => 'outbound', 'ready' => false],
            ['path' => '/ivr', 'label' => 'Sprachmenü (IVR)', 'icon' => 'ivr', 'ready' => false],
            ['path' => '/ring-groups', 'label' => 'Klingelgruppen', 'icon' => 'ring', 'ready' => false],
            ['path' => '/queues', 'label' => 'Warteschlangen', 'icon' => 'queue', 'ready' => false],
            ['path' => '/bridges', 'label' => 'Standortverbindungen', 'icon' => 'bridge', 'ready' => false],
            ['path' => '/recordings', 'label' => 'Aufzeichnungen', 'icon' => 'record', 'ready' => false],
            ['path' => '/backup', 'label' => 'Backup und Wiederherstellung', 'icon' => 'backup', 'ready' => false],
            ['path' => '/call-log', 'label' => 'Anrufliste', 'icon' => 'calllog', 'ready' => false],
            ['path' => '/reports', 'label' => 'Berichte', 'icon' => 'reports', 'ready' => false],
            ['path' => '/settings', 'label' => 'Einstellungen', 'icon' => 'settings', 'ready' => false],
        ];
    }
}
