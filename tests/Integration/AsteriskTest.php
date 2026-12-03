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

    /**
     * Parken über den Funktionscode, Anzeige als geparkter Anruf mit BLF-Zustand
     * der Position; Konferenzraum mit Teilnehmerliste und Stummschalten.
     */
    public function testParkingAndConferenceWork(): void
    {
        $pdo = $this->pdo();
        $pdo->exec(
            "INSERT INTO extensions (id, number, display_name, sip_username, sip_secret, voicemail_pin)"
            . " VALUES (51, '251', 'Park 251', 'cxtest251', 'TestSecret251TestSecret', '1234')",
        );
        $pdo->exec(
            "INSERT INTO parking_lots (id, name, number, slot_start, slot_count, timeout_seconds)"
            . " VALUES (3, 'Empfang', '770', '771', 3, 60)",
        );
        $pdo->exec("INSERT INTO conference_rooms (id, name, number, pin) VALUES (4, 'Team', '880', '4711')");
        $pdo->exec('INSERT INTO conference_moderators (room_id, extension_id, position) VALUES (4, 51, 1)');

        $engine = new AsteriskEngine($this->ami);
        $configurator = new AsteriskConfigurator(
            $pdo,
            new ConfigGenerator(),
            $engine,
            new SettingsRepository($pdo),
            new EventLog($pdo),
            $this->dir,
        );
        self::assertTrue($configurator->apply(true));

        $state = $this->ami->action('ExtensionState', ['Exten' => '771', 'Context' => 'cenx-internal']);
        self::assertSame('park:771@cenx-park-3', $state['Hint'] ?? null, 'Position mit Hinweis für BLF');

        // *0 parkt den Anrufer im ersten Parkplatz
        $this->ami->action('Originate', [
            'Channel' => 'Local/*0@cenx-internal',
            'Application' => 'Wait',
            'Data' => '20',
            'CallerID' => '"Kunde" <06641234567>',
            'Async' => 'true',
        ]);
        $parked = $this->waitFor(static fn (): array => $engine->parkedCalls());
        self::assertSame('cenx-lot-3', $parked[0]['lot']);
        self::assertSame('771', $parked[0]['space']);
        self::assertSame('06641234567', $parked[0]['number']);
        $state = $this->ami->action('ExtensionState', ['Exten' => '771', 'Context' => 'cenx-internal']);
        self::assertSame('1', $state['Status'] ?? null, 'Position belegt');

        // Eingeladen: ohne PIN als Teilnehmer im Raum
        $this->ami->action('Originate', [
            'Channel' => 'Local/invited@cenx-conf-4',
            'Application' => 'Wait',
            'Data' => '20',
            'CallerID' => '"Gast" <06607654321>',
            'Async' => 'true',
        ]);
        $rooms = $this->waitFor(static fn (): array => $engine->conferences());
        $participant = $rooms['cenx-room-4']['participants'][0];
        self::assertFalse($participant['moderator']);
        self::assertFalse($participant['muted']);
        $engine->conferenceAction('cenx-room-4', 'mute', $participant['channel']);
        self::assertTrue($engine->conferences()['cenx-room-4']['participants'][0]['muted']);
        $engine->conferenceAction('cenx-room-4', 'lock');
        self::assertTrue($engine->conferences()['cenx-room-4']['locked']);
        $engine->conferenceAction('cenx-room-4', 'kick', $participant['channel']);
        $this->ami->action('Hangup', ['Channel' => '/^Local/']);
    }

    /**
     * @param callable(): array<mixed> $probe
     * @return array<mixed>
     */
    private function waitFor(callable $probe): array
    {
        $deadline = microtime(true) + 6;
        do {
            $result = $probe();
            if ($result !== []) {
                return $result;
            }
            usleep(200_000);
        } while (microtime(true) < $deadline);
        self::fail('Asterisk hat nicht rechtzeitig geantwortet.');
    }
}
