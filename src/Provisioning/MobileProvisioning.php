<?php

declare(strict_types=1);

namespace Tx9\Provisioning;

use Tx9\Telephony\Codecs;

/**
 * Zugangsdaten für ein per QR-Code verbundenes Smartphone, in zwei Formaten:
 *
 *  - Linphone (Android, iOS): XML der Fernkonfiguration. Der QR-Code enthält
 *    nur die Adresse, Linphone lädt die Datei und legt das Konto an.
 *    transient_provisioning sorgt dafür, dass Linphone die Einmal-Adresse nicht
 *    bei jedem Start erneut abruft. Ohne Push hält der Hintergrunddienst die
 *    Anmeldung aufrecht (keep_service_alive).
 *  - JSON (Format tx9-mobile/1) für die spätere TX9-App und andere Clients.
 */
final class MobileProvisioning
{
    public const JSON_FORMAT = 'tx9-mobile/1';

    /** SRTP-Verfahren, die Asterisk (libsrtp2) und Linphone beide können */
    public const SRTP_SUITES = 'AES_256_CM_HMAC_SHA1_80, AES_CM_128_HMAC_SHA1_80';

    /**
     * @param array{display_name: string, extension: string, username: string, password: string,
     *              domain: string, transport: string, port: int, srtp: bool, server: string, label: string,
     *              carddav: string, carddav_realm: string, backup?: string} $account
     */
    public static function linphoneXml(array $account): string
    {
        $uri = 'sip:' . $account['domain'] . ':' . $account['port'] . ';transport=' . $account['transport'];
        $identity = '"' . str_replace(['"', '\\'], '', $account['display_name']) . '" <sip:'
            . $account['username'] . '@' . $account['domain'] . '>';

        $sections = [
            'misc' => ['transient_provisioning' => '1'],
            // Linphone (Android) bekommt Push nur über die Server von linphone.org. Für fremde Anlagen
            // hält ein Vordergrunddienst die App am Leben, sonst beendet Android sie im Hintergrund,
            // die Anmeldung läuft ab und das Smartphone klingelt nicht mehr. Linphone schaltet den
            // Dienst bei Konten aus der Fernkonfiguration nicht selbst ein, deshalb steht er hier.
            // auto_start: Dienst nach dem Neustart des Handys wieder starten.
            'app' => ['keep_service_alive' => '1', 'auto_start' => '1'],
            // Mit TLS: SRTP ist Pflicht (wie am Endpunkt in Asterisk), stärkste Verfahren zuerst.
            // Das Zertifikat der Anlage wird geprüft, auch der Name.
            'sip' => $account['srtp']
                ? [
                    'media_encryption' => 'srtp',
                    'media_encryption_mandatory' => '1',
                    'srtp_crypto_suites' => self::SRTP_SUITES,
                    'verify_server_certs' => '1',
                    'verify_server_cn' => '1',
                ]
                : ['media_encryption' => 'none', 'media_encryption_mandatory' => '0'],
            'proxy_0' => [
                'reg_proxy' => '<' . $uri . '>',
                'reg_route' => '<' . $uri . '>',
                'reg_identity' => $identity,
                'reg_expires' => '600',
                'reg_sendregister' => '1',
                'publish' => '0',
                'dial_escape_plus' => '0',
                // Asterisk kann keine Push-Nachrichten (RFC 8599) senden: keine pn-Parameter anmelden
                'push_notification_allowed' => '0',
                'remote_push_notification_allowed' => '0',
            ],
            'auth_info_0' => [
                'username' => $account['username'],
                'passwd' => $account['password'],
                'domain' => $account['domain'],
            ],
            // Telefonbuch der Anlage: Linphone sucht darin, sobald man tippt (Kontakte, neuer Anruf)
            'remote_contact_directory_0' => [
                'enabled' => '1',
                'type' => 'carddav',
                'uri' => $account['carddav'],
                'min_characters' => '0',
                'results_limit' => '50',
                'timeout' => '5',
                'delay' => '300',
                'carddav_fields_for_user_input' => 'FN,N,ORG,TEL,IMPP,EMAIL',
                'carddav_use_exact_match_policy' => '0',
            ],
            // Zugang für das Telefonbuch (HTTP Digest, Realm der Anlage)
            'auth_info_1' => [
                'username' => $account['username'],
                'passwd' => $account['password'],
                'realm' => $account['carddav_realm'],
                'domain' => $account['domain'],
            ],
        ];

        $backup = (string) ($account['backup'] ?? '');
        if ($backup !== '') {
            // Ausweich-Knoten (Knotenverbund): zweites Konto, gleiche Zugangsdaten. Linphone meldet
            // beide an; Anrufe kommen über das Konto, dessen Knoten gerade für die Nummer zuständig ist.
            $backupUri = 'sip:' . $backup . ':' . $account['port'] . ';transport=' . $account['transport'];
            $sections['proxy_1'] = [
                'reg_proxy' => '<' . $backupUri . '>',
                'reg_route' => '<' . $backupUri . '>',
                'reg_identity' => '"' . str_replace(['"', '\\'], '', $account['display_name']) . '" <sip:'
                    . $account['username'] . '@' . $backup . '>',
                'reg_expires' => '120',
                'reg_sendregister' => '1',
                'publish' => '0',
                'dial_escape_plus' => '0',
                // Asterisk kann keine Push-Nachrichten (RFC 8599) senden: keine pn-Parameter anmelden
                'push_notification_allowed' => '0',
                'remote_push_notification_allowed' => '0',
            ];
            $sections['auth_info_2'] = [
                'username' => $account['username'],
                'passwd' => $account['password'],
                'domain' => $backup,
            ];
        }

        $sections += self::linphoneCodecs($account['codecs'] ?? []);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<config xmlns="http://www.linphone.org/xsds/lpconfig.xsd"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . ' xsi:schemaLocation="http://www.linphone.org/xsds/lpconfig.xsd lpconfig.xsd">' . "\n";
        foreach ($sections as $section => $entries) {
            $xml .= '  <section name="' . $section . '">' . "\n";
            foreach ($entries as $name => $value) {
                $xml .= '    <entry name="' . $name . '" overwrite="true">'
                    . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</entry>' . "\n";
            }
            $xml .= "  </section>\n";
        }

        return $xml . "</config>\n";
    }

    /**
     * @param array{display_name: string, extension: string, username: string, password: string,
     *              domain: string, transport: string, port: int, srtp: bool, server: string, label: string,
     *              carddav: string, carddav_realm: string, backup?: string} $account
     * @return array<string, mixed>
     */
    public static function json(array $account): array
    {
        $backup = (string) ($account['backup'] ?? '');

        return [
            'format' => self::JSON_FORMAT,
            'server' => $account['server'],
            'display_name' => $account['display_name'],
            'extension' => $account['extension'],
            'label' => $account['label'],
            'sip' => [
                'username' => $account['username'],
                'auth_username' => $account['username'],
                'password' => $account['password'],
                'domain' => $account['domain'],
                'proxy' => $account['domain'] . ':' . $account['port'],
                'transport' => $account['transport'],
                'port' => $account['port'],
                'srtp' => $account['srtp'] ? 'mandatory' : 'off',
                // Ausweich-Knoten: dort mit denselben Zugangsdaten anmelden, wenn der eigene ausfällt
                'fallback_proxies' => $backup === '' ? [] : [$backup . ':' . $account['port']],
                // Asterisk-Namen in Reihenfolge (opus, g722, alaw, ulaw, g729 …)
                'codecs' => array_values($account['codecs'] ?? []),
            ],
            'contacts' => [
                'type' => 'carddav',
                'url' => $account['carddav'],
                'realm' => $account['carddav_realm'],
            ],
        ];
    }

    /**
     * Linphone: Abschnitte audio_codec_N in Reihenfolge, gewählte Codecs ein, die
     * übrigen bekannten aus. Linphone ordnet sie über MIME-Typ, Takt und Kanäle zu.
     * Leere Liste = Werkseinstellung von Linphone.
     *
     * @param list<string> $codecs
     * @return array<string, array<string, string>>
     */
    private static function linphoneCodecs(array $codecs): array
    {
        if ($codecs === []) {
            return [];
        }
        $order = array_values(array_intersect($codecs, array_keys(Codecs::CATALOG)));
        foreach (array_keys(Codecs::CATALOG) as $codec) {
            if (!in_array($codec, $order, true)) {
                $order[] = $codec;
            }
        }
        $sections = [];
        foreach ($order as $i => $codec) {
            [$mime, $rate, $channels] = Codecs::CATALOG[$codec]['linphone'];
            $sections['audio_codec_' . $i] = [
                'mime' => $mime,
                'rate' => (string) $rate,
                'channels' => (string) $channels,
                'enabled' => in_array($codec, $codecs, true) ? '1' : '0',
            ];
        }

        return $sections;
    }
}
