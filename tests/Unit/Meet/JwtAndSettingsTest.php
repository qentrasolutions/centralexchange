<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Meet;

use Cenx\Meet\JitsiSettings;
use Cenx\Meet\Jwt;
use Cenx\Meet\Meetings;
use Cenx\Meet\MeetingToken;
use Cenx\Network\NetworkSettings;
use Cenx\Security\SecretBox;
use Cenx\System\FirewallPlan;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class JwtAndSettingsTest extends TestCase
{
    private const KEY = 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';
    private const SECRET = 'geheim-0123456789-0123456789-0123456789';

    public function testJwtRoundTripAndTampering(): void
    {
        $token = Jwt::encode(['room' => 'x', 'exp' => 2000], 'secret');
        self::assertSame(['room' => 'x', 'exp' => 2000], Jwt::decode($token, 'secret', 1000));
        self::assertNull(Jwt::decode($token, 'anderes', 1000));
        self::assertNull(Jwt::decode($token, 'secret', 3000), 'abgelaufen');
        [$h, $p, $sig] = explode('.', $token);
        $forged = $h . '.' . rtrim(strtr(base64_encode('{"room":"*","exp":2000}'), '+/', '-_'), '=') . '.' . $sig;
        self::assertNull(Jwt::decode($forged, 'secret', 1000));
        self::assertNull(Jwt::decode('a.b', 'secret'));
    }

    public function testJwtMatchesKnownHs256Signature(): void
    {
        // Beispiel von jwt.io (Geheimnis „your-256-bit-secret“)
        $token = Jwt::encode(['sub' => '1234567890', 'name' => 'John Doe', 'iat' => 1516239022], 'your-256-bit-secret');
        self::assertSame(
            'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIiwibmFtZSI6IkpvaG4gRG9lIiwiaWF0IjoxNTE2MjM5MDIyfQ'
            . '.SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJV_adQssw5c',
            $token,
        );
    }

    public function testMeetingTokenHasJitsiClaims(): void
    {
        $settings = new JitsiSettings(true, 'meet.example.at', 'cenx', self::SECRET);
        $claims = Jwt::decode(MeetingToken::issue($settings, 'Team-ABC', 'Anna', true, 'cenx-1', 'a@example.at', 1000), self::SECRET, 1000);
        self::assertIsArray($claims);
        self::assertSame('jitsi', $claims['aud']);
        self::assertSame('cenx', $claims['iss']);
        self::assertSame('meet.example.at', $claims['sub']);
        self::assertSame('team-abc', $claims['room']);
        self::assertSame(1000 + MeetingToken::LIFETIME, $claims['exp']);
        // Uhr des Jitsi-Servers darf einige Minuten nachgehen
        self::assertSame(1000 - MeetingToken::CLOCK_SKEW, $claims['nbf']);
        self::assertSame(['id' => 'cenx-1', 'name' => 'Anna', 'moderator' => 'true', 'email' => 'a@example.at'], $claims['context']['user']);
        self::assertFalse($claims['context']['features']['recording']);
    }

    public function testSettingsFallBackToConfigAndEncryptSecret(): void
    {
        $box = new SecretBox(self::KEY);
        $config = ['jitsi' => ['enabled' => true, 'domain' => 'meet.example.at', 'app_secret' => self::SECRET]];
        $fromConfig = JitsiSettings::fromSettings(['jitsi_enabled' => ''], $config, $box);
        self::assertTrue($fromConfig->isUsable());
        self::assertSame('cenx', $fromConfig->appId);
        self::assertSame(JitsiSettings::DEFAULT_JVB_PORT, $fromConfig->jvbPort);

        // Gespeicherte Werte haben Vorrang, das Geheimnis liegt verschlüsselt
        $stored = (new JitsiSettings(false, 'video.example.at', 'firma', 'anderes-geheimnis-0123456789-0123456789', 8))->toSettings($box);
        self::assertStringNotContainsString('anderes', $stored['jitsi_app_secret']);
        $s = JitsiSettings::fromSettings($stored, $config, $box);
        self::assertFalse($s->enabled);
        self::assertSame('video.example.at', $s->domain);
        self::assertSame('anderes-geheimnis-0123456789-0123456789', $s->appSecret);
        self::assertSame(8, $s->maxParticipants);
    }

    public function testInputValidation(): void
    {
        $current = new JitsiSettings(true, 'meet.example.at', 'cenx', self::SECRET);
        $input = ['enabled' => '1', 'domain' => 'HTTPS://Meet.Example.at/', 'app_id' => '', 'app_secret' => '',
            'max_participants' => '12', 'guests' => '', 'branding' => '1', 'jvb_port' => '20500'];
        $s = JitsiSettings::fromInput($input, $current);
        self::assertSame('meet.example.at', $s->domain);
        self::assertSame(self::SECRET, $s->appSecret, 'leer = bisheriges Geheimnis');
        self::assertSame('cenx', $s->appId);
        self::assertFalse($s->guests);

        foreach ([['max_participants' => '101'], ['jvb_port' => '443'], ['app_id' => 'a b'], ['max_participants' => 'x']] as $bad) {
            try {
                JitsiSettings::fromInput($bad + $input, $current);
                self::fail('ungültig: ' . json_encode($bad));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRoomNames(): void
    {
        self::assertMatchesRegularExpression('/^aeoeue-strasse-[a-z0-9]{10}$/', Meetings::roomName('ÄÖÜ Straße'));
        self::assertMatchesRegularExpression('/^meeting-[a-z0-9]{10}$/', Meetings::roomName('!!!'));
        self::assertNotSame(Meetings::roomName('Team'), Meetings::roomName('Team'));
        self::assertLessThanOrEqual(64, strlen(Meetings::roomName(str_repeat('lang ', 40))));
        // In Jitsi nur Buchstaben und Ziffern, sonst leitet Apache den Raum nicht an Jitsi weiter
        self::assertSame('aeoeuestrasseabc234', Meetings::jitsiRoom('aeoeue-strasse-abc234'));
        self::assertMatchesRegularExpression('/^[a-z0-9]+$/', Meetings::jitsiRoom(Meetings::roomName('Team Süd')));
        self::assertSame('meeting', Meetings::jitsiRoom('---'));
    }

    public function testFirewallOpensJitsiMediaPort(): void
    {
        $network = new NetworkSettings(firewallEnabled: true);
        self::assertContains(['ufw', 'allow', '20500/udp', 'comment', 'CENX Jitsi'], FirewallPlan::commands($network, 20500));
        self::assertNotContains(['ufw', 'allow', '20500/udp', 'comment', 'CENX Jitsi'], FirewallPlan::commands($network));
        self::assertSame(['ufw', '--force', 'enable'], array_slice(FirewallPlan::commands($network, 20500), -1)[0]);
    }
}
