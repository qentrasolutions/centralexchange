<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Network\Cidr;
use Cenx\Network\Firewall\CheckResult;
use Cenx\Network\Firewall\CheckSettings;
use Cenx\Network\Firewall\CheckStatus;
use Cenx\Network\Firewall\Evaluator;
use Cenx\Network\Firewall\Facts;
use Cenx\Network\Firewall\ProbeClient;
use Cenx\Network\Firewall\SipAlg;
use Cenx\Network\Firewall\Stun;
use Cenx\Security\SecretBox;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Firewall-Prüfung: STUN, SIP-ALG-Vergleich, Signaturen und vor allem die
 * Bewertung. Kein „in Ordnung“ für etwas, das nicht geprüft wurde.
 */
final class FirewallCheckTest extends TestCase
{
    public function testStunParsesXorMappedAddress(): void
    {
        $tx = str_repeat("\x01", 12);
        $ip = inet_pton('80.123.84.158') ^ pack('N', Stun::MAGIC_COOKIE);
        $attr = pack('nn', 0x0020, 8) . "\x00\x01" . pack('n', 54012 ^ (Stun::MAGIC_COOKIE >> 16)) . $ip;
        $packet = pack('nnN', 0x0101, strlen($attr), Stun::MAGIC_COOKIE) . $tx . $attr;

        self::assertSame(['ip' => '80.123.84.158', 'port' => 54012], Stun::parse($packet, $tx));
        self::assertNull(Stun::parse($packet, str_repeat("\x02", 12)), 'fremde Transaktion');
        self::assertSame(20, strlen(Stun::request($tx)));
    }

    public function testStunFallsBackToPlainMappedAddress(): void
    {
        $tx = random_bytes(12);
        $attr = pack('nn', 0x0001, 8) . "\x00\x01" . pack('n', 3478) . inet_pton('203.0.113.7');
        $packet = pack('nnN', 0x0101, strlen($attr), Stun::MAGIC_COOKIE) . $tx . $attr;

        self::assertSame(['ip' => '203.0.113.7', 'port' => 3478], Stun::parse($packet, $tx));
    }

    public function testStunServerNames(): void
    {
        self::assertSame(['host' => 'stun.l.google.com', 'port' => 19302], Stun::server('stun.l.google.com:19302'));
        self::assertSame(['host' => 'stun.example.org', 'port' => 3478], Stun::server('stun.example.org'));
        self::assertNull(Stun::server('stun.example.org:99999'));
        self::assertNull(Stun::server('evil host;rm'));
    }

    public function testSipAlgDetectsRewrittenLines(): void
    {
        $sent = SipAlg::invite('192.168.1.18', 40000, 'probe.example.org', 5060, 10000, 'x');
        self::assertSame([], SipAlg::differences($sent, $sent));

        $rewritten = str_replace('192.168.1.18', '80.123.84.158', $sent);
        $changes = SipAlg::differences($sent, $rewritten);
        self::assertNotEmpty($changes);
        self::assertStringContainsString('192.168.1.18', $changes[0]['sent']);
        self::assertStringContainsString('80.123.84.158', $changes[0]['received']);

        $reply = "SIP/2.0 486 Busy Here\r\nX-Cenx-Echo: " . base64_encode($rewritten) . "\r\n\r\n";
        self::assertSame($rewritten, SipAlg::echoFrom($reply));
        self::assertNull(SipAlg::echoFrom("SIP/2.0 486 Busy Here\r\n\r\n"));
    }

    public function testProbeAnswersMustBeSignedWithTheKey(): void
    {
        $body = (string) json_encode(['nonce' => 'n1', 'results' => []]);
        $good = ['HTTP/1.1 200 OK', 'X-Cenx-Signature: ' . ProbeClient::sign($body, 'schluessel-1234567')];
        self::assertSame(['nonce' => 'n1', 'results' => []], ProbeClient::verify($body, $good, 'schluessel-1234567', 'n1'));

        try {
            ProbeClient::verify($body, $good, 'anderer-schluessel-99', 'n1');
            self::fail('falscher Schlüssel muss abgelehnt werden');
        } catch (RuntimeException) {
        }
        $this->expectException(RuntimeException::class);
        ProbeClient::verify($body, $good, 'schluessel-1234567', 'n2');
    }

    public function testSettingsValidateAndEncryptTheKey(): void
    {
        $box = new SecretBox(SecretBox::generateKey());
        $settings = CheckSettings::fromInput([
            'probe_url' => 'http://203.0.113.50:8099/',
            'probe_token' => 'ein-langer-schluessel',
            'probe_sip_port' => '5060',
            'stun_servers' => "stun.l.google.com:19302\nstun.cloudflare.com:3478",
        ], '');
        self::assertSame('http://203.0.113.50:8099', $settings->probeUrl);
        $stored = $settings->toSettings($box);
        self::assertStringNotContainsString('ein-langer-schluessel', $stored['firewall_probe_token']);
        self::assertSame('ein-langer-schluessel', CheckSettings::fromSettings($stored, $box)->probeToken);

        // Leer gelassen: bisheriger Schlüssel bleibt
        $kept = CheckSettings::fromInput(['probe_url' => 'http://203.0.113.50:8099', 'probe_token' => ''], 'alter-schluessel-1234');
        self::assertSame('alter-schluessel-1234', $kept->probeToken);

        foreach (['ftp://x', 'http://user:pw@x', 'http://x/pfad', 'http://x?a=1'] as $bad) {
            self::assertNull(CheckSettings::probeEndpoint($bad), $bad);
        }
        $this->expectException(InvalidArgumentException::class);
        CheckSettings::fromInput(['probe_url' => 'http://203.0.113.50:8099', 'probe_token' => 'kurz'], '');
    }

    public function testWithoutProbeNothingFromOutsideIsReportedAsOk(): void
    {
        $f = self::behindNat();
        $results = self::byId(Evaluator::evaluate($f));

        self::assertSame(CheckStatus::Ok, $results['public_ip']->status);
        self::assertSame(CheckStatus::Ok, $results['nat']->status);
        foreach (['probe', 'http', 'https', 'websocket', 'sip_udp', 'sip_tcp', 'sip_tls', 'rtp', 'sip_alg'] as $id) {
            self::assertSame(CheckStatus::Skipped, $results[$id]->status, $id);
        }
        self::assertSame(CheckStatus::Skipped, Evaluator::overall(array_values($results)));
    }

    public function testNatWithoutExternalAddressIsAnError(): void
    {
        $f = self::behindNat();
        $f->configuredExternal = '';
        $f->configuredExternalIps = [];
        $nat = self::byId(Evaluator::evaluate($f))['nat'];

        self::assertSame(CheckStatus::Error, $nat->status);
        self::assertStringContainsString('80.123.84.158', $nat->hint);
    }

    public function testSymmetricNatIsAWarning(): void
    {
        $f = self::behindNat();
        $f->stun[1]['port'] = 61000;
        self::assertSame(CheckStatus::Warning, self::byId(Evaluator::evaluate($f))['nat_mapping']->status);
    }

    public function testDnsPointingElsewhereIsAnError(): void
    {
        $f = self::behindNat();
        $f->fqdn = 'tel.example.at';
        $f->fqdnIps = ['198.51.100.1'];
        self::assertSame(CheckStatus::Error, self::byId(Evaluator::evaluate($f))['dns']->status);
        $f->fqdnIps = ['80.123.84.158'];
        self::assertSame(CheckStatus::Ok, self::byId(Evaluator::evaluate($f))['dns']->status);
    }

    public function testClosedPort80GivesForwardingHint(): void
    {
        $f = self::withProbe();
        $f->probe['http'] = ['reachable' => false, 'error' => 'Zeitüberschreitung, Pakete werden verworfen'];
        $http = self::byId(Evaluator::evaluate($f))['http'];

        self::assertSame(CheckStatus::Error, $http->status);
        self::assertStringContainsString('80/TCP', $http->hint);
        self::assertStringContainsString('192.168.1.18', $http->hint);
    }

    public function testPort80MustReachThisServer(): void
    {
        $f = self::withProbe();
        $f->probe['http'] = ['reachable' => true, 'status' => 200, 'body' => 'router-login'];
        self::assertSame(CheckStatus::Error, self::byId(Evaluator::evaluate($f))['http']->status);

        $f->marker = null;
        self::assertSame(CheckStatus::Warning, self::byId(Evaluator::evaluate($f))['http']->status, 'ohne Kennung kein OK');
    }

    public function testEverythingReachableIsOk(): void
    {
        $results = Evaluator::evaluate(self::withProbe());
        foreach ($results as $result) {
            self::assertSame(CheckStatus::Ok, $result->status, $result->id . ': ' . $result->detail . ' ' . $result->hint);
        }
        self::assertSame(CheckStatus::Ok, Evaluator::overall($results));
    }

    public function testForeignCertificateAndPartialRtp(): void
    {
        $f = self::withProbe();
        $f->probe['https']['fingerprint'] = str_repeat('ff', 32);
        $f->rtpReceived = [10000, 12000];
        $results = self::byId(Evaluator::evaluate($f));

        self::assertSame(CheckStatus::Error, $results['https']->status);
        self::assertSame(CheckStatus::Warning, $results['rtp']->status);
        self::assertStringContainsString('14000', $results['rtp']->detail);
    }

    public function testSipAlgDetectedAndRestrictedSip(): void
    {
        $f = self::withProbe();
        $f->algChanges = [['sent' => 'c=IN IP4 192.168.1.18', 'received' => 'c=IN IP4 80.123.84.158']];
        $f->probe['sip-udp'] = ['reachable' => false, 'response' => '', 'error' => 'keine Antwort'];
        $f->sipNets = [Cidr::parse('198.51.100.0/24')];
        $results = self::byId(Evaluator::evaluate($f));

        self::assertSame(CheckStatus::Error, $results['sip_alg']->status);
        self::assertSame(CheckStatus::Warning, $results['sip_udp']->status, 'absichtlich beschränkt');
    }

    private static function behindNat(): Facts
    {
        $f = new Facts();
        $f->localIp = '192.168.1.18';
        $f->stun = [
            ['server' => 'a:3478', 'ip' => '80.123.84.158', 'port' => 50000],
            ['server' => 'b:3478', 'ip' => '80.123.84.158', 'port' => 50000],
        ];
        $f->configuredExternal = '80.123.84.158';
        $f->configuredExternalIps = ['80.123.84.158'];
        $f->localNets = [Cidr::parse('192.168.0.0/16')];
        $f->fqdn = 'tel.example.at';
        $f->fqdnIps = ['80.123.84.158'];
        $f->rtpStart = 10000;
        $f->rtpEnd = 20000;
        $f->local = ['http' => true, 'https' => true, 'sip-udp' => true, 'sip-tcp' => true, 'sip-tls' => true];

        return $f;
    }

    private static function withProbe(): Facts
    {
        $fp = str_repeat('ab', 32);
        $f = self::behindNat();
        $f->marker = 'abc123';
        $f->tlsFingerprint = $fp;
        $f->probeConfigured = true;
        $f->probeSeenIp = '80.123.84.158';
        $f->probeTarget = '80.123.84.158';
        $f->probe = [
            'http' => ['reachable' => true, 'status' => 200, 'body' => "abc123\n"],
            'https' => ['reachable' => true, 'tls' => true, 'fingerprint' => $fp],
            'websocket' => ['reachable' => true, 'tls' => true, 'status' => 101],
            'sip-udp' => ['reachable' => true, 'response' => 'SIP/2.0 401 Unauthorized'],
            'sip-tcp' => ['reachable' => true, 'response' => 'SIP/2.0 401 Unauthorized'],
            'sip-tls' => ['reachable' => true, 'tls' => true, 'fingerprint' => strtoupper($fp), 'response' => 'SIP/2.0 401 Unauthorized'],
            'rtp' => ['sent' => 3],
        ];
        $f->rtpTested = [10000, 12000, 14000];
        $f->rtpReceived = [10000, 12000, 14000];
        $f->algTested = true;
        $f->algReply = true;

        return $f;
    }

    /**
     * @param list<CheckResult> $results
     * @return array<string, CheckResult>
     */
    private static function byId(array $results): array
    {
        $map = [];
        foreach ($results as $result) {
            $map[$result->id] = $result;
        }

        return $map;
    }
}
