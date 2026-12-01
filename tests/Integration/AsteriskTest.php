<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Asterisk\AmiClient;
use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Asterisk\AsteriskEngine;
use Cenx\Asterisk\ConfigGenerator;
use Cenx\Event\EventLog;
use Cenx\Settings\SettingsRepository;

/**
 * Gegen ein laufendes Asterisk. Nur mit
 *   CENX_TEST_AMI_SECRET=…  (AMI-Benutzer cenx auf 127.0.0.1:5038)
 *   CENX_TEST_ASTERISK_DIR=/etc/asterisk/cenx
 */
final class AsteriskTest extends DatabaseTestCase
{
    private AmiClient $ami;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $secret = getenv('CENX_TEST_AMI_SECRET');
        $dir = getenv('CENX_TEST_ASTERISK_DIR');
        if (!$secret || !$dir) {
            self::markTestSkipped('CENX_TEST_AMI_SECRET/CENX_TEST_ASTERISK_DIR nicht gesetzt.');
        }
        $this->ami = new AmiClient('127.0.0.1', 5038, 'cenx', $secret);
        $this->dir = $dir;
    }

    public function testApplyLoadsEndpointsIntoAsterisk(): void
    {
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, sip_username, sip_secret, voicemail_pin)"
            . " VALUES ('200', 'Test 200', 'cxtest200', 'TestSecret200TestSecret', '1234')",
        );
        $this->pdo()->exec(
            "INSERT INTO trunks (id, name, host, auth_mode, username, secret)"
            . " VALUES (7, 'Testprovider', '192.0.2.77', 'register', 'user7', 'pass7pass7')",
        );

        $engine = new AsteriskEngine($this->ami);
        $configurator = new AsteriskConfigurator(
            $this->pdo(),
            new ConfigGenerator(),
            $engine,
            new SettingsRepository($this->pdo()),
            new EventLog($this->pdo()),
            $this->dir,
        );

        self::assertTrue($configurator->apply(true));
        self::assertFalse($configurator->apply(), 'ohne Änderung kein zweites Neuladen');

        $names = array_column($this->ami->listAction('PJSIPShowEndpoints'), 'ObjectName');
        self::assertContains('cxtest200', $names);
        self::assertContains('cenx-trunk-7', $names);

        $status = $engine->status();
        self::assertTrue($status->connected);
        self::assertStringStartsWith('Asterisk ', $status->version);
        self::assertSame(0, $status->registeredEndpoints);
    }

    public function testWrongSecretMeansNotConnected(): void
    {
        $status = (new AsteriskEngine(new AmiClient('127.0.0.1', 5038, 'cenx', 'falsch')))->status();

        self::assertFalse($status->connected);
    }
}
