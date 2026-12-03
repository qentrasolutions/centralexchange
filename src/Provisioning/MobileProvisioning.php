<?php

declare(strict_types=1);

namespace Cenx\Provisioning;

/**
 * Zugangsdaten für ein per QR-Code verbundenes Smartphone, in zwei Formaten:
 *
 *  - Linphone (Android, iOS): XML der Fernkonfiguration. Der QR-Code enthält
 *    nur die Adresse, Linphone lädt die Datei und legt das Konto an.
 *    transient_provisioning sorgt dafür, dass Linphone die Einmal-Adresse nicht
 *    bei jedem Start erneut abruft.
 *  - JSON (Format cenx-mobile/1) für die spätere CENX-App und andere Clients.
 */
final class MobileProvisioning
{
    public const JSON_FORMAT = 'cenx-mobile/1';

    /**
     * @param array{display_name: string, extension: string, username: string, password: string,
     *              domain: string, transport: string, port: int, srtp: bool, server: string, label: string} $account
     */
    public static function linphoneXml(array $account): string
    {
        $uri = 'sip:' . $account['domain'] . ':' . $account['port'] . ';transport=' . $account['transport'];
        $identity = '"' . str_replace(['"', '\\'], '', $account['display_name']) . '" <sip:'
            . $account['username'] . '@' . $account['domain'] . '>';

        $sections = [
            'misc' => ['transient_provisioning' => '1'],
            'sip' => $account['srtp']
                ? ['media_encryption' => 'srtp', 'media_encryption_mandatory' => '0']
                : ['media_encryption' => 'none'],
            'proxy_0' => [
                'reg_proxy' => '<' . $uri . '>',
                'reg_route' => '<' . $uri . '>',
                'reg_identity' => $identity,
                'reg_expires' => '600',
                'reg_sendregister' => '1',
                'publish' => '0',
                'dial_escape_plus' => '0',
            ],
            'auth_info_0' => [
                'username' => $account['username'],
                'passwd' => $account['password'],
                'domain' => $account['domain'],
            ],
        ];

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
     *              domain: string, transport: string, port: int, srtp: bool, server: string, label: string} $account
     * @return array<string, mixed>
     */
    public static function json(array $account): array
    {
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
                'srtp' => $account['srtp'] ? 'optional' : 'off',
            ],
        ];
    }
}
