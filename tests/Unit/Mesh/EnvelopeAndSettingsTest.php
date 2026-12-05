<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Mesh;

use Cenx\Mesh\Envelope;
use Cenx\Mesh\MeshSettings;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Verschlüsselte Meldungen zwischen Knoten und Einstellungen des Verbunds.
 */
final class EnvelopeAndSettingsTest extends TestCase
{
    private string $key;

    protected function setUp(): void
    {
        $this->key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function testRoundTripKeepsPayloadAndAddsTimestamp(): void
    {
        $sealed = Envelope::seal(['from' => 'graz', 'routes' => [1, 2]], $this->key, 1000);

        self::assertStringStartsWith(Envelope::MAGIC, $sealed);
        self::assertStringNotContainsString('graz', $sealed);
        self::assertSame(['from' => 'graz', 'routes' => [1, 2], 'ts' => 1000], Envelope::open($sealed, $this->key, 1010));
    }

    public function testWrongKeyIsRejected(): void
    {
        $sealed = Envelope::seal(['from' => 'graz'], $this->key);

        $this->expectException(RuntimeException::class);
        Envelope::open($sealed, random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    public function testTamperedMessageIsRejected(): void
    {
        $sealed = Envelope::seal(['from' => 'graz'], $this->key);
        $raw = base64_decode(substr($sealed, strlen(Envelope::MAGIC)));
        $raw[30] = chr(ord($raw[30]) ^ 1);

        $this->expectException(RuntimeException::class);
        Envelope::open(Envelope::MAGIC . base64_encode($raw), $this->key);
    }

    public function testOldMessageIsRejected(): void
    {
        $sealed = Envelope::seal(['from' => 'graz'], $this->key, 1000);

        $this->expectException(RuntimeException::class);
        Envelope::open($sealed, $this->key, 1000 + Envelope::MAX_SKEW + 1);
    }

    public function testSettingsRequireIdAddressRangeAndKeyToSwitchOn(): void
    {
        $input = [
            'enabled' => '1',
            'node_id' => 'Graz-1',
            'name' => 'Gefechtsstand',
            'address' => '10.0.0.11',
            'ranges' => '41, 42',
            'key' => MeshSettings::generateKey(),
            'interval' => '10',
            'down_after' => '30',
            'sync_contacts' => '1',
        ];
        $values = MeshSettings::fromInput($input);
        self::assertSame('graz-1', $values['mesh_node_id']);
        self::assertSame('41,42', $values['mesh_ranges']);
        self::assertSame('1', $values['mesh_sync_contacts']);
        self::assertSame('0', $values['mesh_sync_blocklist']);

        $config = MeshSettings::fromSettings($values);
        self::assertTrue($config->enabled);
        self::assertSame('https://10.0.0.11', $config->apiUrl);
        self::assertTrue($config->ownsNumber('41100'));
        self::assertFalse($config->ownsNumber('43100'));
        self::assertSame(['contacts'], $config->datasets);
        self::assertSame(40, strlen($config->sipSecret()));

        $this->expectException(InvalidArgumentException::class);
        MeshSettings::fromInput(['key' => ''] + $input);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function invalidInput(): array
    {
        return [
            'Kennung' => [['node_id' => 'Graz Nord']],
            'Bereich mit 0' => [['ranges' => '0']],
            'Bereich Notruf' => [['ranges' => '1']],
            'Schlüssel' => [['key' => 'abc']],
            'Herzschlag' => [['interval' => '1']],
            'Ausfall zu früh' => [['interval' => '10', 'down_after' => '20']],
            'Ausweich = selbst' => [['node_id' => 'a', 'backup_node' => 'a']],
        ];
    }

    /**
     * @param array<string, string> $override
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidInput')]
    public function testInvalidInputIsRejected(array $override): void
    {
        $this->expectException(InvalidArgumentException::class);
        MeshSettings::fromInput($override + ['node_id' => 'a', 'address' => '10.0.0.1', 'ranges' => '41']);
    }

    public function testInvalidStoredSettingsKeepTheNetworkOff(): void
    {
        $config = MeshSettings::fromSettings([
            'mesh_enabled' => '1',
            'mesh_node_id' => 'a',
            'mesh_address' => '10.0.0.1',
            'mesh_key' => 'kaputt',
        ]);

        self::assertFalse($config->enabled);
    }
}
