<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit\Provisioning;

use Tx9\Provisioning\Provisioning;
use Tx9\Provisioning\Redirect\GrandstreamGdms;
use Tx9\Provisioning\Redirect\RedirectSettings;
use Tx9\Provisioning\Redirect\SnomSraps;
use Tx9\Provisioning\Redirect\YealinkYmcs;
use Tx9\Security\SecretBox;
use Tx9\Tests\Unit\Backup\RecordingHttpClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Redirection-Dienste der Hersteller: Anfragen, wie sie die APIs erwarten.
 */
final class RedirectServicesTest extends TestCase
{
    public function testHawkMatchesTheReferenceExample(): void
    {
        // Beispiel aus der Hawk-Beschreibung (github.com/mozilla/hawk)
        $header = SnomSraps::hawk(
            'dh37fgj492je',
            'werxhqb98rpaxn39848xrunpaw3489ruxnpa98w4rxn',
            'GET',
            'http://example.com:8000/resource/1?b=1&a=2',
            '',
            1353832234,
            'j4h3g2',
            'some-app-ext-data',
        );
        self::assertStringContainsString('mac="6R4rV5iE+NPoym+WwjeHzjAGXUtLNIxmo1vpMofpLAE="', $header);
        self::assertSame(
            'Yi9LfIIFRtBEPt74PVmbTF/xVAwPn7ub15ePICfgnuY=',
            SnomSraps::payloadHash('text/plain', 'Thank you for flying Hawk'),
        );
    }

    public function testSrapsSetsTheSettingServerWithOwnCredentials(): void
    {
        $base = 'https://api.sraps.snom.com/api/v1/';
        $http = new RecordingHttpClient([
            ['status' => 200, 'body' => '[{"uuid":"u-1","param_name":"user_host"}]',
                'headers' => ['link' => '<' . $base . 'settings/?page=2>; rel="next"']],
            ['status' => 200, 'body' => '[{"uuid":"u-2","param_name":"setting_server"}]'],
            ['status' => 200, 'body' => '{"links":{"company":"' . $base . 'companies/c-1/"}}'],
            ['status' => 200, 'body' => '{"links":{"endpoints":"' . $base . 'companies/c-1/endpoints/"}}'],
            ['status' => 200, 'body' => '{}'],
        ]);
        (new SnomSraps($http, 'key-1', 'secret-1'))
            ->register('000413aabbcc', 'https://pbx.example.at/provision/snom000413aabbcc.xml', '000413aabbcc', 'pw/1', '');

        self::assertCount(5, $http->requests);
        self::assertSame($base . 'settings/?page=2', $http->requests[1]['url']);
        self::assertSame($base . 'tokens/key-1', $http->requests[2]['url']);
        $put = $http->requests[4];
        self::assertSame('PUT', $put['method']);
        self::assertSame($base . 'companies/c-1/endpoints/000413aabbcc', $put['url']);
        self::assertStringStartsWith('Hawk id="key-1"', $put['headers']['Authorization']);
        $body = json_decode((string) $put['body'], true);
        self::assertTrue($body['autoprovisioning_enabled']);
        self::assertSame(
            'https://000413aabbcc:pw%2F1@pbx.example.at/provision/snom000413aabbcc.xml',
            $body['settings_manager']['u-2']['value'],
        );
    }

    public function testYmcsRegistersAUniqueUrlWithCredentials(): void
    {
        $http = new RecordingHttpClient([
            ['status' => 200, 'body' => '{"access_token":"tok","expires_in":3600}'],
            ['status' => 200, 'body' => '{"total":1,"successCount":0,"failureCount":1}'],
            ['status' => 200, 'body' => '{"total":1,"successCount":1,"failureCount":0,"errors":[]}'],
        ]);
        (new YealinkYmcs($http, 'https://eu-api.ymcs.yealink.com', 'cid', 'csecret'))
            ->register('001565aabbcc', 'https://pbx.example.at/provision/', '001565aabbcc', 'pw', '');

        self::assertSame('https://eu-api.ymcs.yealink.com/v2/token', $http->requests[0]['url']);
        self::assertSame('Basic ' . base64_encode('cid:csecret'), $http->requests[0]['headers']['Authorization']);
        self::assertSame('Bearer tok', $http->requests[2]['headers']['Authorization']);
        self::assertStringEndsWith('/v2/rps/addDevicesByMac', $http->requests[2]['url']);
        $device = json_decode((string) $http->requests[2]['body'], true)[0];
        self::assertSame('https://pbx.example.at/provision/', $device['uniqueServerUrl']);
        self::assertSame('001565aabbcc', $device['authName']);
        self::assertSame('pw', $device['password']);
    }

    public function testYmcsReportsRejection(): void
    {
        $http = new RecordingHttpClient([
            ['status' => 200, 'body' => '{"access_token":"tok"}'],
            ['status' => 200, 'body' => '{}'],
            ['status' => 200, 'body' => '{"successCount":0,"errors":[{"errorInfo":"device belongs to another account"}]}'],
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('device belongs to another account');
        (new YealinkYmcs($http, 'https://eu-api.ymcs.yealink.com', 'cid', 'x'))
            ->register('001565aabbcc', 'https://pbx/provision/', 'u', 'p', '');
    }

    public function testGdmsAddsTheDeviceWithSignature(): void
    {
        $http = new RecordingHttpClient([
            ['status' => 200, 'body' => '{"access_token":"tok"}'],
            ['status' => 200, 'body' => '{"retCode":0,"msg":"success"}'],
        ]);
        (new GrandstreamGdms($http, 'eu.gdms.cloud', 'admin', 'pw', '42', 'sec', '7'))
            ->register('000b82aabbcc', 'https://pbx/provision/', 'u', 'p', 'SN123');

        parse_str((string) $http->requests[0]['body'], $form);
        self::assertSame(hash('sha256', md5('pw')), $form['password']);
        self::assertSame('password', $form['grant_type']);

        $url = $http->requests[1]['url'];
        self::assertStringStartsWith('https://eu.gdms.cloud/oapi/v1.0.0/device/add?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $body = (string) $http->requests[1]['body'];
        self::assertSame(GrandstreamGdms::signature('tok', '42', 'sec', $query['timestamp'], $body), $query['signature']);
        self::assertSame(
            hash('sha256', '&access_token=tok&client_id=42&client_secret=sec&timestamp=' . $query['timestamp'] . '&'
                . hash('sha256', $body) . '&'),
            $query['signature'],
        );
        $device = json_decode($body, true)[0];
        self::assertSame('00:0B:82:AA:BB:CC', $device['mac']);
        self::assertSame('SN123', $device['sn']);
        self::assertSame(7, $device['siteId']);
    }

    public function testGdmsNeedsTheSerialNumber(): void
    {
        $this->expectException(RuntimeException::class);
        (new GrandstreamGdms(new RecordingHttpClient([]), 'eu.gdms.cloud', 'a', 'b', 'c', 'd'))
            ->register('000b82aabbcc', 'https://pbx/provision/', 'u', 'p', '');
    }

    public function testSettingsKeepSecretsEncryptedAndUnchangedWhenLeftEmpty(): void
    {
        $box = new SecretBox(SecretBox::generateKey());
        $first = RedirectSettings::fromSettings([], $box)->withInput([
            'yealink_client_id' => 'cid',
            'yealink_secret' => 'geheim',
        ]);
        self::assertTrue($first->configured('yealink'));
        self::assertFalse($first->configured('snom'));

        $stored = [];
        foreach ($first->values as $name => $value) {
            $stored['redirect_' . $name] = in_array($name, RedirectSettings::SECRETS, true) && $value !== ''
                ? base64_encode($box->encrypt($value)) : $value;
        }
        self::assertNotSame('geheim', $stored['redirect_yealink_secret']);

        $again = RedirectSettings::fromSettings($stored, $box)->withInput(['yealink_client_id' => 'cid']);
        self::assertSame('geheim', $again->values['yealink_secret']);
        // Kennung geleert: Dienst aus, Secret weg
        self::assertSame('', RedirectSettings::fromSettings($stored, $box)->withInput([])->values['yealink_secret']);
    }

    public function testModelIsReadFromTheUserAgent(): void
    {
        self::assertSame('T54W', Provisioning::modelFromUserAgent('Yealink SIP-T54W 96.86.0.70 80:5e:c0:12:34:56'));
        self::assertSame('D785', Provisioning::modelFromUserAgent('Mozilla/4.0 (compatible; snomD785-SIP 10.1.84.12)'));
        self::assertSame('GRP2614', Provisioning::modelFromUserAgent('Grandstream Model HW GRP2614 SW 1.0.5.15 DevId c074ad'));
        self::assertSame('', Provisioning::modelFromUserAgent('curl/8.0'));
    }

    public function testRoutes(): void
    {
        self::assertSame(['type' => 'config', 'vendor' => 'yealink', 'mac' => '001565aabbcc'], Provisioning::route('001565AABBCC.cfg'));
        self::assertSame(['type' => 'phonebook', 'vendor' => 'yealink', 'mac' => null], Provisioning::route('phonebook-yealink.xml'));
        self::assertSame(['type' => 'template', 'vendor' => 'favorite', 'mac' => null], Provisioning::route('favorite_setting.xml'));
        self::assertSame(['type' => 'template', 'vendor' => 'super_search', 'mac' => null], Provisioning::route('super_search.xml'));
        self::assertSame('grandstream', Provisioning::route('cfg000b82aabbcc')['vendor'] ?? null);
        self::assertSame('common', Provisioning::route('y000000000000.cfg')['type'] ?? null);
        self::assertNull(Provisioning::route('../etc/passwd'));
    }
}
