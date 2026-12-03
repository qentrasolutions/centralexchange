<?php

declare(strict_types=1);

namespace Cenx\Telephony;

/**
 * Vorlagen für SIP-Trunks gängiger Anbieter in Österreich, Deutschland und der
 * Schweiz. Eine Vorlage füllt das Trunk-Formular vor; Zugangsdaten und
 * Rufnummern kommen aus den Vertragsunterlagen des Anbieters.
 *
 * Quellen: Konfigurationsleitfäden der Anbieter (A1 SIP Guideline 4.1,
 * easybell VoIP-Experteneinstellungen, sipgate-Hilfe zu Asterisk) und
 * Interop-Dokumente von Unify, 3CX und der Asterisk-Community.
 */
final class TrunkTemplates
{
    /**
     * @return array<string, array{
     *     name: string,
     *     country: string,
     *     values: array<string, string>,
     *     username: string,
     *     from_user: string,
     *     notes: string
     * }>
     *
     * values: Formularfelder, die gesetzt werden.
     * username: wie der Benutzername aussieht (Platzhalter im Formular).
     * from_user: 'username' = gleich wie der Benutzername, sonst Platzhalter.
     */
    public static function all(): array
    {
        return [
            'a1' => [
                'name' => 'A1 SIP-Trunk',
                'country' => 'AT',
                'values' => [
                    'provider' => 'A1 Telekom Austria',
                    'host' => 'siptrunk.a1.net',
                    'port' => '5060',
                    'transport' => 'udp',
                    'auth_mode' => 'register',
                    'codecs' => 'alaw',
                    'from_domain' => 'siptrunk.a1.net',
                    'outbound_proxy' => '',
                    'dial_format' => 'e164',
                    'srtp' => '0',
                ],
                'username' => '+4312345678',
                'from_user' => 'username',
                'notes' => t(
                    'Benutzername ist die Kopfnummer im Format +43… ohne Durchwahl, das Passwort steht im '
                        . 'Kundendatenblatt. Durchwahlen (1–7 Stellen) als Durchwahlblock unter „Eingehende '
                        . 'Regeln“ anlegen. Durchwahl als Anrufer-ID nur mit „CLIP no screening“.',
                ),
            ],
            'magenta' => [
                'name' => 'Magenta Business SIP-Trunk',
                'country' => 'AT',
                'values' => [
                    'provider' => 'Magenta Telekom',
                    'host' => 'sip1.magenta.at',
                    'port' => '5060',
                    'transport' => 'udp',
                    'auth_mode' => 'register',
                    'codecs' => 'alaw',
                    'from_domain' => '',
                    'outbound_proxy' => '',
                    'dial_format' => 'national',
                    'srtp' => '0',
                ],
                'username' => '012345678',
                'from_user' => 'username',
                'notes' => t(
                    'Benutzername ist die Rufnummer national mit 0. Den SIP-Server und die freigegebene IP-Adresse '
                        . 'im Magenta-Kundenportal prüfen; die Anmeldung klappt nur von dieser Adresse.',
                ),
            ],
            'sipgate' => [
                'name' => 'sipgate (trunking, team, basic)',
                'country' => 'DE',
                'values' => [
                    'provider' => 'sipgate',
                    'host' => 'sipgate.de',
                    'port' => '5060',
                    'transport' => 'udp',
                    'auth_mode' => 'register',
                    'codecs' => 'g722,alaw',
                    'from_domain' => 'sipgate.de',
                    'outbound_proxy' => '',
                    'dial_format' => 'e164',
                    'srtp' => '0',
                ],
                'username' => '1234567t0',
                'from_user' => 'username',
                'notes' => t('Benutzername und Passwort sind SIP-ID und SIP-Passwort aus dem sipgate-Konto.'),
            ],
            'easybell' => [
                'name' => 'easybell',
                'country' => 'DE',
                'values' => [
                    'provider' => 'easybell',
                    'host' => 'sip.easybell.de',
                    'port' => '5060',
                    'transport' => 'udp',
                    'auth_mode' => 'register',
                    'codecs' => 'g722,alaw,ulaw',
                    'from_domain' => '',
                    'outbound_proxy' => '',
                    'dial_format' => 'national',
                    'srtp' => '0',
                ],
                'username' => '',
                'from_user' => '',
                'notes' => t('Benutzername und Passwort stehen im easybell-Kundenportal unter den SIP-Zugangsdaten.'),
            ],
            'easybell-tls' => [
                'name' => 'easybell verschlüsselt (TLS/SRTP)',
                'country' => 'DE',
                'values' => [
                    'provider' => 'easybell',
                    'host' => 'secure.sip.easybell.de',
                    'port' => '5061',
                    'transport' => 'tls',
                    'auth_mode' => 'register',
                    'codecs' => 'g722,alaw,ulaw',
                    'from_domain' => '',
                    'outbound_proxy' => '',
                    'dial_format' => 'national',
                    'srtp' => '1',
                ],
                'username' => '',
                'from_user' => '',
                'notes' => t(
                    'Für TLS braucht CENX ein Zertifikat (Einstellungen > Zertifikat). Zugangsdaten stehen im '
                        . 'easybell-Kundenportal.',
                ),
            ],
            'telekom-dlan' => [
                'name' => 'Telekom DeutschlandLAN SIP-Trunk',
                'country' => 'DE',
                'values' => [
                    'provider' => 'Deutsche Telekom',
                    'host' => 'sip-trunk.telekom.de',
                    'port' => '5060',
                    'transport' => 'tcp',
                    'auth_mode' => 'register',
                    'codecs' => 'g722,alaw',
                    'from_domain' => 'sip-trunk.telekom.de',
                    'outbound_proxy' => 'reg.sip-trunk.telekom.de',
                    'dial_format' => 'e164',
                    'srtp' => '0',
                ],
                'username' => t('Zugangsnummer'),
                'from_user' => '+4930123456',
                'notes' => t(
                    'Benutzername ist die Zugangsnummer, Passwort das Telefonie-Passwort aus dem Telekom-Brief. '
                        . 'From-User ist die Stammnummer im Format +49….',
                ),
            ],
            'swisscom-sbc' => [
                'name' => 'Swisscom Smart Business Connect',
                'country' => 'CH',
                'values' => [
                    'provider' => 'Swisscom',
                    'host' => 'strunkpub.join.swisscom.ch',
                    'port' => '5061',
                    'transport' => 'tls',
                    'auth_mode' => 'register',
                    'codecs' => 'g722,alaw',
                    'from_domain' => '',
                    'outbound_proxy' => '',
                    'dial_format' => 'e164',
                    'srtp' => '1',
                ],
                'username' => '',
                'from_user' => '+41441234567',
                'notes' => t(
                    'Zugangsdaten und Stammnummer laut Swisscom-Datenblatt. Für TLS braucht CENX ein Zertifikat '
                        . '(Einstellungen > Zertifikat).',
                ),
            ],
        ];
    }

    /**
     * Auswahlliste nach Land gruppiert.
     *
     * @return array<string, array<string, string>>
     */
    public static function choices(): array
    {
        $countries = ['AT' => t('Österreich'), 'DE' => t('Deutschland'), 'CH' => t('Schweiz')];
        $choices = [];
        foreach (self::all() as $key => $template) {
            $choices[$countries[$template['country']]][$key] = $template['name'];
        }

        return $choices;
    }
}
