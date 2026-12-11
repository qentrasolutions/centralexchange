<?php

declare(strict_types=1);

namespace Tx9\Navigation;

/**
 * Seitennavigation des Admin-Webinterface in der Reihenfolge von F-UI-01.
 */
final class AdminNavigation
{
    /**
     * Jeder Eintrag führt zu einer funktionierenden Seite; "also" sind
     * Unterseiten (Reiter), bei denen der Eintrag ebenfalls hervorgehoben wird.
     *
     * @return list<array{path: string, label: string, icon: string, also?: list<string>}>
     */
    public static function items(): array
    {
        return [
            ['path' => '/', 'label' => 'Dashboard', 'icon' => 'dashboard'],
            ['path' => '/phones', 'label' => 'Telefone', 'icon' => 'phone'],
            ['path' => '/extensions', 'label' => 'Benutzer und Nebenstellen', 'icon' => 'user', 'also' => ['/users']],
            ['path' => '/groups', 'label' => 'Gruppen', 'icon' => 'groups', 'also' => ['/chat-groups']],
            ['path' => '/contacts', 'label' => 'Kontakte', 'icon' => 'contacts'],
            ['path' => '/trunks', 'label' => 'SIP-Trunks', 'icon' => 'trunk'],
            ['path' => '/inbound-rules', 'label' => 'Eingehende Regeln', 'icon' => 'inbound',
                'also' => ['/schedules', '/blocked-numbers']],
            ['path' => '/outbound-rules', 'label' => 'Ausgehende Regeln', 'icon' => 'outbound',
                'also' => ['/call-restrictions', '/emergency-numbers']],
            ['path' => '/ivr', 'label' => 'Sprachmenü (IVR)', 'icon' => 'ivr', 'also' => ['/prompts']],
            ['path' => '/ring-groups', 'label' => 'Klingelgruppen', 'icon' => 'ring'],
            ['path' => '/queues', 'label' => 'Warteschlangen', 'icon' => 'queue'],
            ['path' => '/parking', 'label' => 'Parken', 'icon' => 'parking'],
            ['path' => '/conferences', 'label' => 'Konferenzräume', 'icon' => 'conference'],
            ['path' => '/paging', 'label' => 'Durchsagen', 'icon' => 'paging'],
            ['path' => '/fax', 'label' => 'Fax', 'icon' => 'fax'],
            ['path' => '/bridges', 'label' => 'Standortverbindungen', 'icon' => 'bridge'],
            ['path' => '/mesh', 'label' => 'Knotenverbund', 'icon' => 'mesh'],
            ['path' => '/recordings', 'label' => 'Aufzeichnungen', 'icon' => 'record'],
            ['path' => '/backup', 'label' => 'Backup und Wiederherstellung', 'icon' => 'backup'],
            ['path' => '/call-log', 'label' => 'Anrufliste', 'icon' => 'calllog'],
            ['path' => '/reports', 'label' => 'Berichte', 'icon' => 'reports'],
            ['path' => '/settings', 'label' => 'Einstellungen', 'icon' => 'settings'],
        ];
    }

    /**
     * Reiter der Einstellungen (deutscher Text, übersetzt wird beim Anzeigen).
     *
     * @return array<string, string> Pfad => Text
     */
    public static function settingsTabs(): array
    {
        return [
            '/settings' => 'Allgemein',
            '/settings/branding' => 'Logo und Kopfleiste',
            '/settings/colors' => 'Farben',
            '/settings/feature-codes' => 'Funktionscodes',
            '/settings/wakeup' => 'Weckrufe',
            '/settings/codecs' => 'Codecs',
            '/settings/network' => 'Netzwerk und Server-Firewall',
            '/settings/firewall-check' => 'Firewall-Prüfung',
            '/settings/certificate' => 'Zertifikat',
            '/settings/meetings' => 'Videokonferenzen',
            '/settings/mail' => 'E-Mail',
        ];
    }
}
