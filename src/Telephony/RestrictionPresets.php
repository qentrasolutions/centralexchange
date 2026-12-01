<?php

declare(strict_types=1);

namespace Cenx\Telephony;

/**
 * Vorlagen für zentrale Anrufbeschränkungen: typische Nummernbereiche, die
 * teuer sind oder häufig für Gebührenbetrug missbraucht werden. Präfixe
 * stehen ohne Amtsholung (österreichischer Nummernplan, international mit 00).
 * Die Liste ist ein Startpunkt; jede Vorlage wird als normaler Eintrag
 * angelegt und kann danach angepasst werden.
 */
final class RestrictionPresets
{
    /**
     * @return array<string, array{name: string, description: string, prefixes: list<string>}>
     */
    public static function all(): array
    {
        return [
            'premium-at' => [
                'name' => t('Mehrwertnummern (0900, 0901, 0930, 0931, 0939)'),
                'description' => t(
                    'Kostenpflichtige Dienste mit frei festgelegtem Tarif, auch Erotik- und Gewinnspielnummern.',
                ),
                'prefixes' => ['0900', '0901', '0930', '0931', '0939'],
            ],
            'tariffed-at' => [
                'name' => t('Dienste mit Tarifobergrenze (0810, 0820, 0821, 0828)'),
                'description' => t('Service-Hotlines, die mehr als ein normales Gespräch kosten können.'),
                'prefixes' => ['0810', '0820', '0821', '0828'],
            ],
            'directory' => [
                'name' => t('Auskunftsdienste (118)'),
                'description' => t('Telefonauskünfte, die oft teuer weiterverbinden.'),
                'prefixes' => ['118'],
            ],
            'satellite' => [
                'name' => t('Satellitentelefone und internationale Netze'),
                'description' => t('Inmarsat, Iridium, Thuraya und andere Netze ohne Land (+870, +881, +882, +883). '
                    . 'Sehr hohe Minutenpreise.'),
                'prefixes' => ['00870', '00881', '00882', '00883'],
            ],
            'intl-premium' => [
                'name' => t('Internationale Sonderdienste'),
                'description' => t('Internationale Mehrwert- und Sondernummern (+979, +808, +878).'),
                'prefixes' => ['00979', '00808', '00878'],
            ],
            'fraud' => [
                'name' => t('Häufige Ziele von Gebührenbetrug'),
                'description' => t('Länder und Inselstaaten, die oft für Rückruf-Betrug („Ping-Anrufe“) und gekaperte '
                    . 'Anlagen genutzt werden. Eine Auswahl, keine vollständige Liste.'),
                'prefixes' => [
                    '0053', '00216', '00220', '00222', '00224', '00231', '00232', '00235', '00239', '00246', '00252',
                    '00269', '00674', '00675', '00677', '00678', '00682', '00683', '00688', '00690', '00850',
                    '001242', '001246', '001264', '001268', '001284', '001345', '001441', '001473', '001649',
                    '001664', '001758', '001767', '001784', '001809', '001829', '001849', '001868', '001869',
                    '001876', '001658',
                ],
            ],
            'international' => [
                'name' => t('Alle Auslandsgespräche'),
                'description' => t('Sperrt jedes Gespräch ins Ausland. Einzelne Nebenstellen oder Gruppen lassen sich '
                    . 'als Ausnahme freigeben.'),
                'prefixes' => ['00'],
            ],
        ];
    }
}
