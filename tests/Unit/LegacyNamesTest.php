<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tx9\Backup\ArchiveCipher;
use Tx9\Backup\ArchiveName;
use Tx9\Meet\JitsiFiles;
use Tx9\Meet\JitsiSettings;
use Tx9\Mesh\Envelope;
use Tx9\Network\Firewall\ProbeClient;
use Tx9\Network\Firewall\SipAlg;

/**
 * Das Produkt hieß früher CENX. Daten, Dateien und Gegenstellen aus dieser
 * Zeit müssen nach dem Update weiter funktionieren.
 */
final class LegacyNamesTest extends TestCase
{
    public function testBackupsFromBeforeTheRenameAreRecognisedAndExpireInDateOrder(): void
    {
        self::assertTrue(ArchiveName::isBackup('cenx-backup-20261101-023000.tar.gz'));
        self::assertTrue(ArchiveName::isValid('cenx-upload-20261101-023000.tar.gz.enc'));
        self::assertTrue(ArchiveName::isBackup('tx9-backup-20261201-023000.tar.gz'));
        self::assertFalse(ArchiveName::isBackup('xyz-backup-20261201-023000.tar.gz'));

        $names = [
            'cenx-backup-20261130-023000.tar.gz',
            'tx9-backup-20261201-023000.tar.gz',
            'cenx-backup-20261129-023000.tar.gz',
            'tx9-backup-20261202-023000.tar.gz',
        ];
        self::assertSame(
            ['cenx-backup-20261130-023000.tar.gz', 'cenx-backup-20261129-023000.tar.gz'],
            ArchiveName::expired($names, 2),
        );
        self::assertStringStartsWith('tx9-backup-', ArchiveName::forBackup(new \DateTimeImmutable(), false));
    }

    public function testEncryptedBackupsWithTheOldMarkerCanBeDecrypted(): void
    {
        $dir = sys_get_temp_dir() . '/tx9-legacy-' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            $cipher = new ArchiveCipher(1, 8192);
            file_put_contents($dir . '/plain', 'Inhalt der Sicherung');
            $cipher->encrypt($dir . '/plain', $dir . '/enc', 'richtig-lange-passphrase');
            $bytes = (string) file_get_contents($dir . '/enc');
            self::assertStringStartsWith('TX9ENC01', $bytes);

            // Gleicher Aufbau, nur die Kennung von früher
            file_put_contents($dir . '/legacy', 'CENXENC1' . substr($bytes, 8));
            self::assertTrue(ArchiveCipher::isEncrypted($dir . '/legacy'));
            $cipher->decrypt($dir . '/legacy', $dir . '/out', 'richtig-lange-passphrase');
            self::assertSame('Inhalt der Sicherung', file_get_contents($dir . '/out'));
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }

    public function testMeshMessagesFromNodesWithTheOldNameAreAccepted(): void
    {
        $key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        $sealed = Envelope::seal(['from' => 'graz'], $key, 1000);
        $legacy = Envelope::LEGACY_MAGIC . substr($sealed, strlen(Envelope::MAGIC));

        self::assertSame('graz', Envelope::open($legacy, $key, 1000)['from']);
    }

    public function testJitsiBlocksWrittenUnderTheOldNameAreReplaced(): void
    {
        $settings = new JitsiSettings(true, 'meet.example.at', 'tx9', str_repeat('g', 40), 12, true, true, 20500);
        $old = "var config = {};\n\n// " . JitsiFiles::LEGACY_BEGIN . "\nconfig.enableWelcomePage = true;\n// "
            . JitsiFiles::LEGACY_END . "\n";

        $out = JitsiFiles::meetConfig($old, $settings);

        self::assertStringNotContainsString('CENX', $out);
        self::assertSame(1, substr_count($out, JitsiFiles::BEGIN));
        self::assertStringNotContainsString('enableWelcomePage = true', $out);

        $jvb = JitsiFiles::videobridge("a = 1\n\n# " . JitsiFiles::LEGACY_BEGIN . "\nx = 2\n# "
            . JitsiFiles::LEGACY_END . "\n", $settings);
        self::assertStringNotContainsString('x = 2', $jvb);
    }

    public function testFirewallProbeWithTheOldNameIsUnderstood(): void
    {
        $body = (string) json_encode(['nonce' => 'n1', 'ok' => true]);
        $signature = ProbeClient::sign($body, 'schluessel-0123456789');

        $data = ProbeClient::verify($body, ['X-Cenx-Signature: ' . $signature], 'schluessel-0123456789', 'n1');
        self::assertTrue($data['ok']);

        $packet = SipAlg::invite('192.168.1.2', 5060, 'probe.example.at', 5062, 10000, 'tag.' . str_repeat('a', 64));
        self::assertStringContainsString("X-Tx9-Probe: tag.", $packet);
        self::assertStringContainsString("X-Cenx-Probe: tag.", $packet);
        self::assertSame('hallo', SipAlg::echoFrom("SIP/2.0 486 Busy Here\r\nX-Cenx-Echo: " . base64_encode('hallo') . "\r\n"));
    }
}
