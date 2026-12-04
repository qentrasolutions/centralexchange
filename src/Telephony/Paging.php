<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use InvalidArgumentException;

/**
 * Strategien, Codecs und Prüfungen für Durchsage-Gruppen (Tabelle paging_groups).
 *
 * Für später vorgesehen: Strategie 'ptt' (Sprechgruppe, Lastenheft M-PTT-02/03).
 * Sie nutzt dieselben Gruppen, Mitglieder, Berechtigten (senders), Priorität und
 * Auto-Answer, verbindet die Mitglieder aber in einen ConfBridge-Raum, in dem alle
 * stumm beginnen; die PTT-Taste hebt die Stummschaltung auf (Sprechrecht).
 */
final class Paging
{
    public const UNICAST = 'unicast';
    public const MULTICAST = 'multicast';

    /** Codec => [Asterisk-Name, Yealink, Grandstream P1568] */
    public const CODECS = [
        'g722' => ['g722', 'G722', '9'],
        'alaw' => ['alaw', 'PCMA', '8'],
        'ulaw' => ['ulaw', 'PCMU', '0'],
    ];

    /**
     * @return array<string, string>
     */
    public static function modes(): array
    {
        return [
            self::UNICAST => t('Paging (Unicast): jedes Telefon einzeln'),
            self::MULTICAST => t('Paging Multicast: einmal ins Netz, Telefone hören mit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function codecs(): array
    {
        return [
            'g722' => t('G.722 (HD)'),
            'alaw' => t('G.711 A-law'),
            'ulaw' => t('G.711 µ-law'),
        ];
    }

    public static function codec(string $codec): string
    {
        return isset(self::CODECS[$codec]) ? $codec : 'g722';
    }

    /**
     * IPv4-Multicast 224.0.0.0/4 ohne den Steuerbereich 224.0.0.x (Routing-Protokolle).
     */
    public static function assertMulticastAddress(string $address): string
    {
        $address = trim($address);
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw new InvalidArgumentException(t('„{address}“ ist keine IPv4-Adresse.', ['address' => $address]));
        }
        $parts = array_map('intval', explode('.', $address));
        if ($parts[0] < 224 || $parts[0] > 239 || ($parts[0] === 224 && $parts[1] === 0 && $parts[2] === 0)) {
            throw new InvalidArgumentException(t(
                '„{address}“ ist keine nutzbare Multicast-Adresse (224.0.1.0 bis 239.255.255.255).',
                ['address' => $address],
            ));
        }

        return implode('.', $parts);
    }
}
