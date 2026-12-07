<?php

declare(strict_types=1);

namespace Tx9\Provisioning;

/**
 * Telefonbuch der Anlage im Format der Tischtelefone (F-END-02, F-USR-02).
 */
final class Phonebook
{
    /**
     * @param list<array{name: string, numbers: array<string, string>}> $entries
     */
    public static function yealink(array $entries): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<YealinkIPPhoneDirectory>\n";
        foreach ($entries as $entry) {
            $out .= '<DirectoryEntry><Name>' . PhoneConfig::xml($entry['name']) . '</Name>';
            foreach ($entry['numbers'] as $number) {
                $out .= '<Telephone>' . PhoneConfig::xml($number) . '</Telephone>';
            }
            $out .= "</DirectoryEntry>\n";
        }

        return $out . "</YealinkIPPhoneDirectory>\n";
    }

    /**
     * @param list<array{name: string, numbers: array<string, string>}> $entries
     */
    public static function snom(array $entries): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<tbook e=\"2\">\n";
        $i = 0;
        foreach ($entries as $entry) {
            foreach ($entry['numbers'] as $type => $number) {
                $out .= '<item context="active" type="none" fav="false" mod="true" index="' . $i++ . '">'
                    . '<name>' . PhoneConfig::xml($entry['name']) . '</name>'
                    . '<number>' . PhoneConfig::xml($number) . '</number>'
                    . '<number_type>' . ($type === 'mobile' ? 'mobile' : 'business') . "</number_type></item>\n";
            }
        }

        return $out . "</tbook>\n";
    }

    /**
     * @param list<array{name: string, numbers: array<string, string>}> $entries
     */
    public static function grandstream(array $entries): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<AddressBook>\n";
        foreach ($entries as $entry) {
            $out .= '<Contact><LastName>' . PhoneConfig::xml($entry['name']) . '</LastName>';
            foreach ($entry['numbers'] as $type => $number) {
                $out .= '<Phone type="' . ($type === 'mobile' ? 'Cell' : 'Work') . '"><phonenumber>'
                    . PhoneConfig::xml($number) . '</phonenumber><accountindex>1</accountindex></Phone>';
            }
            $out .= "</Contact>\n";
        }

        return $out . "</AddressBook>\n";
    }

    /**
     * Yealink-Vorlage (Firmware bis V81) für die Liste unter der Taste „Verzeichnis“:
     * externes Telefonbuch zuerst, dann lokales Verzeichnis und Anrufliste.
     */
    public static function yealinkDirectorySetting(): string
    {
        return self::yealinkTemplate('root_favorite_set', [
            ['remotedirectory', 'Externes Telefonbuch', 1],
            ['localdirectory', 'Lokales Verzeichnis', 1],
            ['history', 'Anrufliste', 1],
            ['networkcalllog', 'Netzwerk-Anrufliste', 0],
            ['ldap', 'LDAP', 0],
            ['networkdirectory', 'Netzwerk-Verzeichnis', 0],
        ]);
    }

    /**
     * Yealink-Vorlage (Firmware bis V81): wo das Telefon beim Wählen nach Namen sucht.
     */
    public static function yealinkSuperSearch(): string
    {
        return self::yealinkTemplate('root_super_search', [
            ['local_directory_search', 'Lokales Verzeichnis', 1],
            ['remote_directory_search', 'Externes Telefonbuch', 1],
            ['calllog_search', 'Anrufliste', 1],
            ['ldap_search', 'LDAP', 0],
            ['Network_directory_search', 'Netzwerk-Verzeichnis', 0],
        ]);
    }

    /**
     * @param list<array{0: string, 1: string, 2: int}> $items id_name, Anzeigename, eingeschaltet
     */
    private static function yealinkTemplate(string $root, array $items): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<{$root}>\n";
        foreach ($items as $i => [$id, $name, $enable]) {
            $out .= '<item id_name="' . $id . '" display_name="' . PhoneConfig::xml($name)
                . '" priority="' . ($i + 1) . '" enable="' . $enable . "\" />\n";
        }

        return $out . "</{$root}>\n";
    }
}
