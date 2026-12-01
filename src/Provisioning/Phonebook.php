<?php

declare(strict_types=1);

namespace Cenx\Provisioning;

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
}
