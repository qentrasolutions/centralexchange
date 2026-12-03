<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Meet;

use Cenx\Meet\JitsiFiles;
use Cenx\Meet\JitsiSettings;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Anpassung der Dateien eines lokal installierten Jitsi Meet (bin/cenx-system jitsi-apply).
 * Die Vorlagen entsprechen dem, was die Debian-Pakete von Jitsi anlegen.
 */
final class JitsiFilesTest extends TestCase
{
    private const PROSODY = <<<'LUA'
plugin_paths = { "/usr/share/jitsi-meet/prosody-plugins/" }

VirtualHost "meet.example.at"
    authentication = "jitsi-anonymous" -- do not delete me
    -- Properties below are modified by jitsi-meet-tokens package config
    -- and authentication above is switched to "token"
    --app_id="example_app_id"
    --app_secret="example_app_secret"
    ssl = {
        key = "/etc/prosody/certs/meet.example.at.key";
        certificate = "/etc/prosody/certs/meet.example.at.crt";
    }
    modules_enabled = {
        "bosh";
        "ping";
    }

Component "conference.meet.example.at" "muc"
    restrict_room_creation = true
    storage = "memory"
    modules_enabled = {
        "muc_hide_all";
        "muc_meeting_id";
        --"token_verification";
        "muc_rate_limit";
    }
    admins = { "focus@auth.meet.example.at" }
    muc_room_locking = false

VirtualHost "auth.meet.example.at"
    authentication = "internal_hashed"
LUA;

    private static function settings(int $max = 12, string $secret = 'geheim-0123456789-0123456789-0123456789'): JitsiSettings
    {
        return new JitsiSettings(true, 'meet.example.at', 'cenx', $secret, $max, true, true, 20500);
    }

    public function testProsodyRequiresTokensAndLimitsParticipants(): void
    {
        $out = JitsiFiles::prosody(self::PROSODY, self::settings());

        self::assertStringContainsString('authentication = "token" -- do not delete me', $out);
        self::assertStringContainsString('app_id = "cenx"', $out);
        self::assertStringContainsString('app_secret = "geheim-0123456789-0123456789-0123456789"', $out);
        self::assertStringContainsString('allow_empty_token = false', $out);
        self::assertStringNotContainsString('example_app_id', $out);
        self::assertStringContainsString("        \"token_verification\";\n", $out);
        self::assertStringNotContainsString('--"token_verification"', $out);
        self::assertStringContainsString('"muc_max_occupants";', $out);
        self::assertStringContainsString('"token_affiliation";', $out);
        self::assertStringContainsString('muc_max_occupants = 12', $out);
        self::assertStringContainsString('muc_access_whitelist = { "focus@auth.meet.example.at" }', $out);
        // Andere Hosts bleiben unberührt
        self::assertStringContainsString("VirtualHost \"auth.meet.example.at\"\n    authentication = \"internal_hashed\"", $out);
        self::assertSame(1, substr_count($out, 'authentication = "token"'));
    }

    public function testProsodyIsIdempotentAndFollowsChanges(): void
    {
        $once = JitsiFiles::prosody(self::PROSODY, self::settings());
        self::assertSame($once, JitsiFiles::prosody($once, self::settings()));

        $changed = JitsiFiles::prosody($once, self::settings(6, 'anderes-geheimnis-0123456789-0123456789'));
        self::assertStringContainsString('muc_max_occupants = 6', $changed);
        self::assertStringNotContainsString('muc_max_occupants = 12', $changed);
        self::assertStringContainsString('app_secret = "anderes-geheimnis-0123456789-0123456789"', $changed);
        self::assertSame(1, substr_count($changed, 'app_secret ='));
        self::assertSame(1, substr_count($changed, '"muc_max_occupants";'));
        self::assertSame(1, substr_count($changed, '"token_affiliation";'));
        self::assertSame(1, substr_count($changed, JitsiFiles::BEGIN . "\n    muc_max_occupants"));
    }

    public function testTokenProblemsExplainTheLoginDialog(): void
    {
        // Unverändertes Jitsi (Gastzugang, keine Token-Prüfung)
        self::assertSame(
            [JitsiFiles::PROBLEM_PACKAGE, JitsiFiles::PROBLEM_AUTHENTICATION, JitsiFiles::PROBLEM_APP_ID,
                JitsiFiles::PROBLEM_SECRET, JitsiFiles::PROBLEM_VERIFICATION],
            JitsiFiles::tokenProblems(self::PROSODY, self::settings(), false),
        );

        // Nach jitsi-apply passt alles
        $applied = JitsiFiles::prosody(self::PROSODY, self::settings());
        self::assertSame([], JitsiFiles::tokenProblems($applied, self::settings(), true));

        // Geheimnis in CENX geändert, Prosody hat noch das alte (z. B. Jitsi auf eigenem Server)
        $other = self::settings(secret: 'anderes-0123456789-0123456789-0123456789');
        self::assertSame([JitsiFiles::PROBLEM_SECRET], JitsiFiles::tokenProblems($applied, $other, true));

        // „secure domain“: Anmeldung mit Benutzername und Passwort
        $secure = str_replace('authentication = "token"', 'authentication = "internal_hashed"', $applied);
        self::assertSame([JitsiFiles::PROBLEM_AUTHENTICATION], JitsiFiles::tokenProblems($secure, self::settings(), true));

        // So schreibt es das Paket jitsi-meet-tokens selbst (ohne Leerzeichen)
        $package = str_replace(
            ['authentication = "jitsi-anonymous"', '--app_id="example_app_id"', '--app_secret="example_app_secret"', '--"token_verification"'],
            ['authentication = "token"', 'app_id="cenx"', 'app_secret="geheim-0123456789-0123456789-0123456789"', '"token_verification"'],
            self::PROSODY,
        );
        self::assertSame([], JitsiFiles::tokenProblems($package, self::settings(), true));
        self::assertSame([JitsiFiles::PROBLEM_AUTHENTICATION], JitsiFiles::tokenProblems('', self::settings(), true));
    }

    public function testProsodyRejectsUnknownLayout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        JitsiFiles::prosody("VirtualHost \"andere.example.at\"\n", self::settings());
    }

    public function testMeetConfigAddsBrandingOnce(): void
    {
        $js = "var config = {\n    hosts: { domain: 'meet.example.at' },\n};\n";
        $out = JitsiFiles::meetConfig($js, self::settings());
        self::assertStringStartsWith($js === '' ? '' : 'var config = {', $out);
        self::assertStringContainsString("config.dynamicBrandingUrl = 'https://meet.example.at/cenx-branding';", $out);
        self::assertStringContainsString('config.disableDeepLinking = true;', $out);
        self::assertSame($out, JitsiFiles::meetConfig($out, self::settings()));

        $off = new JitsiSettings(true, 'meet.example.at', 'cenx', 'geheim-0123456789-0123456789-0123456789', 12, true, false, 20500);
        $without = JitsiFiles::meetConfig($out, $off);
        self::assertStringNotContainsString('dynamicBrandingUrl', $without);
        self::assertSame(1, substr_count($without, JitsiFiles::BEGIN));
    }

    public function testVideobridgePort(): void
    {
        $conf = "videobridge {\n  http-servers { public { port = 9090 } }\n}\n";
        $out = JitsiFiles::videobridge($conf, self::settings());
        self::assertStringContainsString('videobridge.ice.udp.port = 20500', $out);
        self::assertSame($out, JitsiFiles::videobridge($out, self::settings()));
        self::assertStringStartsWith('videobridge {', $out);
    }

    public function testApacheAllowsAcmeAndProxiesLogo(): void
    {
        $site = <<<'CONF'
<VirtualHost *:80>
    ServerName meet.example.at
    Redirect permanent / https://meet.example.at/
</VirtualHost>

<VirtualHost *:443>
    ServerName meet.example.at
    SSLEngine on
    SSLCertificateFile /etc/jitsi/meet/meet.example.at.crt
    SSLCertificateKeyFile /etc/jitsi/meet/meet.example.at.key
    DocumentRoot "/usr/share/jitsi-meet"
</VirtualHost>
CONF;
        $out = JitsiFiles::apache($site, '/var/lib/cenx/acme');
        self::assertStringNotContainsString('Redirect permanent', $out);
        self::assertStringContainsString('Alias /.well-known/acme-challenge/ /var/lib/cenx/acme/.well-known/acme-challenge/', $out);
        self::assertStringContainsString('ProxyPass /cenx-branding https://127.0.0.1/meet/branding', $out);
        self::assertStringContainsString('ProxyPass /cenx-logo https://127.0.0.1/branding/logo', $out);
        self::assertStringContainsString('SSLCertificateFile /etc/jitsi/meet/meet.example.at.crt', $out);
        self::assertSame($out, JitsiFiles::apache($out, '/var/lib/cenx/acme'));

        $withCert = JitsiFiles::apache($out, '/var/lib/cenx/acme', '/etc/cenx/tls/fullchain.pem', '/etc/cenx/tls/privkey.pem');
        self::assertStringContainsString('SSLCertificateFile /etc/cenx/tls/fullchain.pem', $withCert);
        self::assertStringContainsString('SSLCertificateKeyFile /etc/cenx/tls/privkey.pem', $withCert);
        self::assertSame(2, substr_count($withCert, JitsiFiles::BEGIN));
    }

    public function testValuesCannotBreakOutOfLuaStrings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new JitsiSettings(true, 'meet.example.at', 'cenx', 'geheim"; os.execute("x") --0123456789', 12);
    }
}
