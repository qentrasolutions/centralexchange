<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Import;

use Cenx\Import\ThreeCx\BackupReader;
use Cenx\Import\ThreeCx\Importer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ThreeCxBackupReaderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cenx-3cx-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/audio', 0700, true);
    }

    protected function tearDown(): void
    {
        foreach ([...(glob($this->dir . '/audio/*') ?: []), ...(glob($this->dir . '/*.zip') ?: [])] as $file) {
            unlink($file);
        }
        @rmdir($this->dir . '/audio');
        @rmdir($this->dir);
    }

    public function testReadsConfiguration(): void
    {
        $snapshot = $this->read();

        self::assertSame('18.0.9.31', $snapshot['version']);
        self::assertSame('43', $snapshot['country_code']);
        self::assertSame(['park' => '*0', 'pickup' => '*20*'], $snapshot['feature_codes']);

        self::assertSame(['2001', '2002', '2003'], array_column($snapshot['extensions'], 'number'));
        $anna = $snapshot['extensions'][0];
        self::assertSame('Anna', $anna['first_name']);
        self::assertSame('1234', $anna['voicemail_pin']);
        self::assertSame(25, $anna['ring_timeout']);
        self::assertSame(['to' => 'Extension', 'dn' => '2002', 'external' => ''], $anna['forwards']['busy']);
        self::assertSame('06641234567', $anna['forwards']['unavailable']['external']);
        self::assertSame(1, $anna['custom_profiles']);
        self::assertSame([['mac' => '805ec0000001', 'model' => 'Yealink T46', 'template' => 'yealinkT4xeol.ph.xml']], $anna['phones']);
        self::assertNotNull($anna['greeting']);
        self::assertArrayNotHasKey('secret', $anna, 'SIP-Passwörter der Nebenstellen werden nicht gebraucht');

        self::assertSame([['name' => '__DEFAULT__', 'members' => ['2001', '2002']]], $snapshot['groups']);
        self::assertSame(['Hunt', 'Paging'], array_column($snapshot['ring_groups'], 'strategy'));
        self::assertSame(['2002', '2003'], $snapshot['queues'][0]['members']);

        [$holiday, $pin, $menu] = $snapshot['ivrs'];
        self::assertTrue($holiday['holiday']);
        self::assertNotNull($holiday['prompt_file']);
        self::assertTrue($pin['system']);
        self::assertSame(['1', '2', '9'], array_column($menu['options'], 'digit'));
        self::assertSame(['to' => 'RingGroup', 'dn' => '600', 'external' => ''], $menu['options'][1]['destination']);
        self::assertSame(['to' => 'Extension', 'dn' => '2003', 'external' => ''], $menu['timeout_destination']);

        self::assertCount(1, $snapshot['trunks'], 'die Webmeeting-Brücke ist kein Trunk');
        $trunk = $snapshot['trunks'][0];
        self::assertSame('TESTPROVIDER', $trunk['name']);
        self::assertSame('kunde4711', $trunk['username']);
        self::assertSame(['PCMA', 'G722'], $trunk['codecs']);
        self::assertCount(4, $trunk['dids']);

        self::assertCount(4, $snapshot['inbound']);
        self::assertSame(['Alle', 'Plus', 'EM_No_Rettung', 'Ausland'], array_column($snapshot['outbound'], 'name'));
        self::assertTrue($snapshot['outbound'][3]['restricted']);
        self::assertCount(1, $snapshot['contacts']);

        $info = $snapshot['info'];
        self::assertSame(3, $info['calls']);
        self::assertSame(1, $info['chat_messages']);
        self::assertSame(2, $info['denied_ips']);
        self::assertTrue($info['mail_server']);
        self::assertSame('888', $info['fax_number']);
        self::assertSame(5, $info['parking_slots']);

        // Nur Zählwerte, keine Inhalte wie Lizenzschlüssel oder Mail-Passwort
        $json = (string) json_encode($snapshot);
        self::assertStringNotContainsString('XXXX-TEST', $json);
        self::assertStringNotContainsString('Mail-geheim', $json);
        self::assertStringNotContainsString('Alt-Passwort', $json);
        self::assertStringNotContainsString('geheim/', $json);
    }

    public function testExtractsReferencedPromptsOnly(): void
    {
        $snapshot = $this->read();
        $files = array_map('basename', glob($this->dir . '/audio/*.wav') ?: []);
        sort($files);
        $expected = [$snapshot['ivrs'][0]['prompt_file'], $snapshot['ivrs'][2]['prompt_file'], $snapshot['extensions'][0]['greeting']];
        sort($expected);

        self::assertSame($expected, $files);
        foreach ($files as $file) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{24}\.wav$/', $file);
        }
    }

    public function testRejectsOtherFiles(): void
    {
        $text = $this->dir . '/kein.zip';
        file_put_contents($text, 'kein zip');
        $this->assertRejected($text, 'kein ZIP-Archiv');
        $this->assertRejected(ThreeCxFixture::zip($this->dir . '/leer.zip', withConfig: false), 'fehlt die Konfiguration');
        $this->assertRejected(
            ThreeCxFixture::zip($this->dir . '/v20.zip', ThreeCxFixture::xml('20.0.1.2')),
            'Version 18',
        );
        $doctype = '<?xml version="1.0"?><!DOCTYPE PhoneSystem [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<PhoneSystem><header><version>18.0.1</version></header>&x;</PhoneSystem>';
        $this->assertRejected(ThreeCxFixture::zip($this->dir . '/dtd.zip', $doctype), 'keine gültige 3CX-Datei');
    }

    public function testNumberHelpers(): void
    {
        self::assertSame('+43123456701', Importer::e164('0043123456701', '43'));
        self::assertSame('+43664123', Importer::e164('0664 123', '43'));
        self::assertSame('+49301234', Importer::e164('+49301234', '43'));
        self::assertSame('+431234567890', Importer::e164('431234567890', '43'));
        self::assertSame('Nebenstelle 2001', Importer::describe(['to' => 'Extension', 'dn' => '2001', 'external' => '']));
        self::assertSame('80:5E:C0:00:00:01', Importer::formatMac('805ec0000001'));
    }

    /**
     * @return array<string, mixed>
     */
    private function read(): array
    {
        return (new BackupReader($this->dir . '/audio'))->read(ThreeCxFixture::zip($this->dir . '/backup.zip'));
    }

    private function assertRejected(string $file, string $message): void
    {
        try {
            (new BackupReader($this->dir . '/audio'))->read($file);
            self::fail('Erwartet: ' . $message);
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }
}
