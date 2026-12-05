<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Provisioning;

use Cenx\Provisioning\MobileProvisioning;
use PHPUnit\Framework\TestCase;

final class MobileProvisioningTest extends TestCase
{
    /**
     * @return array{display_name: string, extension: string, username: string, password: string,
     *               domain: string, transport: string, port: int, srtp: bool, server: string, label: string}
     */
    private static function account(array $overrides = []): array
    {
        return $overrides + [
            'display_name' => 'Anna <Berger> & "Co"',
            'extension' => '101',
            'username' => '101-abc-m1',
            'password' => 'Geheim<&>1234567890',
            'domain' => 'pbx.example.at',
            'transport' => 'tls',
            'port' => 5061,
            'srtp' => true,
            'server' => 'https://pbx.example.at',
            'label' => 'iPhone',
            'carddav' => 'https://pbx.example.at/carddav/',
            'carddav_realm' => 'CENX',
        ];
    }

    public function testLinphoneXmlIsWellFormedAndEscaped(): void
    {
        $xml = MobileProvisioning::linphoneXml(self::account());
        $doc = simplexml_load_string($xml);
        self::assertNotFalse($doc);
        $values = [];
        foreach ($doc->section as $section) {
            foreach ($section->entry as $entry) {
                self::assertSame('true', (string) $entry['overwrite']);
                $values[(string) $section['name'] . '.' . (string) $entry['name']] = (string) $entry;
            }
        }
        self::assertSame('Geheim<&>1234567890', $values['auth_info_0.passwd']);
        self::assertSame('"Anna <Berger> & Co" <sip:101-abc-m1@pbx.example.at>', $values['proxy_0.reg_identity']);
        self::assertSame('<sip:pbx.example.at:5061;transport=tls>', $values['proxy_0.reg_proxy']);
        self::assertSame('srtp', $values['sip.media_encryption']);
        self::assertSame('1', $values['sip.media_encryption_mandatory']);
        self::assertSame(MobileProvisioning::SRTP_SUITES, $values['sip.srtp_crypto_suites']);
        self::assertSame('1', $values['sip.verify_server_certs']);
        self::assertSame('1', $values['sip.verify_server_cn']);
        self::assertSame('1', $values['misc.transient_provisioning']);
        self::assertSame('carddav', $values['remote_contact_directory_0.type']);
        self::assertSame('https://pbx.example.at/carddav/', $values['remote_contact_directory_0.uri']);
        self::assertSame('CENX', $values['auth_info_1.realm']);
    }

    public function testLinphoneKeepsRunningInBackgroundWithoutPush(): void
    {
        $values = self::entries(MobileProvisioning::linphoneXml(self::account(['backup' => 'pbx2.example.at'])));
        // Vordergrunddienst statt Push, auch nach Neustart des Handys
        self::assertSame('1', $values['app.keep_service_alive']);
        self::assertSame('1', $values['app.auto_start']);
        foreach (['proxy_0', 'proxy_1'] as $proxy) {
            self::assertSame('0', $values[$proxy . '.push_notification_allowed']);
            self::assertSame('0', $values[$proxy . '.remote_push_notification_allowed']);
        }
    }

    /**
     * @return array<string, string>
     */
    private static function entries(string $xml): array
    {
        $doc = simplexml_load_string($xml);
        self::assertNotFalse($doc);
        $values = [];
        foreach ($doc->section as $section) {
            foreach ($section->entry as $entry) {
                $values[(string) $section['name'] . '.' . (string) $entry['name']] = (string) $entry;
            }
        }

        return $values;
    }

    public function testJsonFormat(): void
    {
        $json = MobileProvisioning::json(self::account(['srtp' => false, 'transport' => 'udp', 'port' => 5060]));
        self::assertSame('cenx-mobile/1', $json['format']);
        self::assertSame('pbx.example.at:5060', $json['sip']['proxy']);
        self::assertSame('off', $json['sip']['srtp']);
        self::assertSame('https://pbx.example.at/carddav/', $json['contacts']['url']);
    }
}
