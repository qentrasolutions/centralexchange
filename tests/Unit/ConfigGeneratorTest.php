<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Asterisk\NumberClass;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ConfigGeneratorTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function extension(array $overrides = []): array
    {
        return $overrides + [
            'id' => 1,
            'number' => '100',
            'display_name' => 'Empfang',
            'email' => 'empfang@example.at',
            'sip_username' => 'ext100',
            'sip_secret' => 'GeheimGeheimGeheim1234',
            'max_contacts' => 3,
            'outbound_caller_id' => null,
            'caller_id_restricted' => 0,
            'outbound_permission' => 'mobile',
            'voicemail_enabled' => 1,
            'voicemail_pin' => '4711',
            'do_not_disturb' => 0,
            'forward_always' => null,
            'forward_busy' => null,
            'forward_no_answer' => null,
            'forward_unavailable' => null,
            'ring_timeout_seconds' => 20,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function trunk(array $overrides = []): array
    {
        return $overrides + [
            'id' => 1,
            'name' => 'Provider A',
            'host' => 'sip.provider.at',
            'port' => 5060,
            'transport' => 'udp',
            'auth_mode' => 'register',
            'username' => '4312345',
            'secret' => 'trunkpass',
            'from_user' => null,
            'from_domain' => null,
            'outbound_proxy' => null,
            'caller_id_number' => '+4312345678',
            'codecs' => 'alaw,g722',
            'is_emergency_trunk' => 0,
        ];
    }

    /**
     * @param list<array<string, mixed>> $extensions
     * @param list<array<string, mixed>> $trunks
     * @param list<array<string, mixed>> $dids
     * @return array<string, string>
     */
    private function generate(array $extensions = [], array $trunks = [], array $dids = []): array
    {
        return (new ConfigGenerator())->generate(
            $extensions === [] ? [self::extension()] : $extensions,
            $trunks,
            $dids,
            ['outbound_prefix' => '0', 'max_concurrent_calls' => '15'],
        );
    }

    public function testExtensionBecomesEndpointAuthAndAor(): void
    {
        $pjsip = $this->generate()['pjsip.conf'];

        self::assertStringContainsString("[ext100]\ntype=endpoint\n", $pjsip);
        self::assertStringContainsString("[ext100-auth]\ntype=auth\nauth_type=userpass\nusername=ext100\npassword=GeheimGeheimGeheim1234\n", $pjsip);
        self::assertStringContainsString("[ext100]\ntype=aor\nmax_contacts=3\n", $pjsip);
        self::assertStringContainsString('callerid="Empfang" <100>', $pjsip);
        self::assertStringContainsString('set_var=CENX_PERM=' . NumberClass::Mobile->level(), $pjsip);
        self::assertStringContainsString('mailboxes=100@default', $pjsip);
    }

    public function testMobileDevicesGetOwnEndpointAndRingAlong(): void
    {
        $ext = self::extension(['mobile_devices' => [['id' => 7, 'secret' => 'MobilGeheim1234567890ab']]]);
        $files = $this->generate([$ext]);
        $pjsip = $files['pjsip.conf'];
        self::assertStringContainsString("[ext100-m7]\ntype=endpoint", $pjsip);
        self::assertStringContainsString("allow=opus,g722,alaw,ulaw\nauth=ext100-m7-auth\naors=ext100-m7", $pjsip);
        self::assertStringContainsString("username=ext100-m7\npassword=MobilGeheim1234567890ab", $pjsip);
        self::assertStringContainsString("[ext100-m7]\ntype=aor\nmax_contacts=1", $pjsip);
        // Ohne Zertifikat kein SRTP
        self::assertStringNotContainsString('media_encryption=sdes', $pjsip);
        self::assertSame('PJSIP/ext100&PJSIP/ext100-web&PJSIP/ext100-m7', ConfigGenerator::dialTarget($ext));
        self::assertStringContainsString('Dial(PJSIP/ext100&PJSIP/ext100-web&PJSIP/ext100-m7,', $files['extensions.conf']);

        $this->expectException(InvalidArgumentException::class);
        $this->generate([self::extension(['mobile_devices' => [['id' => 8, 'secret' => "a\nb"]]])]);
    }

    public function testMediaEncryptionIsRequiredOverTls(): void
    {
        $tls = [
            'tls_cert_file' => '/etc/cenx/tls/fullchain.pem',
            'tls_key_file' => '/etc/cenx/tls/privkey.pem',
        ];
        $mobile = ['mobile_devices' => [['id' => 7, 'secret' => 'MobilGeheim1234567890ab']]];
        $files = (new ConfigGenerator())->generate([
            self::extension($mobile + ['desk_srtp' => true]),
            self::extension(['id' => 2, 'number' => '101', 'sip_username' => 'ext101', 'desk_srtp' => false]),
        ], [], [], $tls);
        $sections = self::sections($files['pjsip.conf']);

        // Smartphone: SRTP ist Pflicht, kein Rückfall auf unverschlüsseltes RTP
        self::assertSame('sdes', $sections['ext100-m7']['media_encryption']);
        self::assertSame('no', $sections['ext100-m7']['media_encryption_optimistic']);
        // Tischtelefone nur, wenn alle Telefone der Nebenstelle über TLS laufen
        self::assertSame('sdes', $sections['ext100']['media_encryption']);
        self::assertSame('no', $sections['ext100']['media_encryption_optimistic']);
        self::assertArrayNotHasKey('media_encryption', $sections['ext101']);
        // Browser bleibt bei WebRTC (DTLS-SRTP), SDES darf nicht durchrutschen
        self::assertArrayNotHasKey('media_encryption', $sections['ext100-web']);
        self::assertSame('yes', $sections['ext100-web']['webrtc']);

        $transports = $files['transports.conf'];
        self::assertStringContainsString("method=tlsv1_2\ncipher=" . ConfigGenerator::TLS_CIPHERS . "\n", $transports);
        self::assertStringNotContainsString('CBC', ConfigGenerator::TLS_CIPHERS);
        foreach (explode(',', ConfigGenerator::TLS_CIPHERS) as $cipher) {
            self::assertStringStartsWith('ECDHE-', $cipher);
        }

        // Ohne Zertifikat bleibt alles unverschlüsselt (sonst wären die Schlüssel lesbar)
        $plain = self::sections((new ConfigGenerator())->generate(
            [self::extension($mobile + ['desk_srtp' => true])],
            [],
            [],
            [],
        )['pjsip.conf']);
        self::assertArrayNotHasKey('media_encryption', $plain['ext100']);
        self::assertArrayNotHasKey('media_encryption', $plain['ext100-m7']);
    }

    /**
     * Endpunkte aus pjsip.conf: Abschnitt => Optionen (nur type=endpoint).
     *
     * @return array<string, array<string, string>>
     */
    private static function sections(string $pjsip): array
    {
        $result = [];
        foreach (preg_split('/^(?=\[)/m', $pjsip) ?: [] as $block) {
            if (!preg_match('/^\[([^\]]+)\]\ntype=endpoint\n/', $block, $m)) {
                continue;
            }
            foreach (explode("\n", $block) as $line) {
                if (preg_match('/^([a-z_]+)=(.*)$/', $line, $kv)) {
                    $result[$m[1]][$kv[1]] = $kv[2];
                }
            }
        }

        return $result;
    }

    public function testSipPortsFromSettings(): void
    {
        $default = (new ConfigGenerator())->generate([self::extension()], [], [], [])['transports.conf'];
        self::assertStringContainsString("[cenx-udp]\ntype=transport\nallow_reload=yes\nprotocol=udp\nbind=0.0.0.0:5060\n", $default);

        $files = (new ConfigGenerator())->generate([self::extension()], [], [], [
            'sip_port' => '5070',
            'sip_tls_port' => '5071',
            'tls_cert_file' => '/etc/cenx/tls/fullchain.pem',
            'tls_key_file' => '/etc/cenx/tls/privkey.pem',
        ]);
        $transports = $files['transports.conf'];
        self::assertStringContainsString("protocol=udp\nbind=0.0.0.0:5070\n", $transports);
        self::assertStringContainsString("protocol=tcp\nbind=0.0.0.0:5070\n", $transports);
        self::assertStringContainsString("protocol=tls\nbind=0.0.0.0:5071\n", $transports);
        self::assertStringNotContainsString(':5060', $transports);
    }

    public function testDisplayNameCannotInjectConfiguration(): void
    {
        $pjsip = $this->generate([self::extension(['display_name' => "Böse\n[evil]\ntype=endpoint;x"])])['pjsip.conf'];

        self::assertStringNotContainsString("\n[evil]", $pjsip);
        self::assertStringContainsString('callerid="Böse (evil) type=endpoint\;x" <100>', $pjsip);
    }

    public function testInvalidSecretIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->generate([self::extension(['sip_secret' => "abc\ndef"])]);
    }

    public function testRegisteringTrunkHasRegistrationAndIdentify(): void
    {
        $pjsip = $this->generate(trunks: [self::trunk()])['pjsip.conf'];

        self::assertStringContainsString("[cenx-trunk-1-reg]\ntype=registration\n", $pjsip);
        self::assertStringContainsString('server_uri=sip:sip.provider.at:5060', $pjsip);
        self::assertStringContainsString('client_uri=sip:4312345@sip.provider.at:5060', $pjsip);
        self::assertStringContainsString("[cenx-trunk-1-identify]\ntype=identify\nendpoint=cenx-trunk-1\nmatch=sip.provider.at\n", $pjsip);
        self::assertStringContainsString('context=cenx-inbound', $pjsip);
    }

    public function testIpTrunkHasNoRegistration(): void
    {
        $pjsip = $this->generate(trunks: [self::trunk(['auth_mode' => 'ip', 'username' => null, 'secret' => null])])['pjsip.conf'];

        self::assertStringNotContainsString('type=registration', $pjsip);
        self::assertStringNotContainsString('outbound_auth', $pjsip);
    }

    public function testDialplanRoutesInternalEmergencyAndOutbound(): void
    {
        $plan = $this->generate(trunks: [
            self::trunk(['id' => 2, 'is_emergency_trunk' => 0]),
            self::trunk(['id' => 3, 'is_emergency_trunk' => 1, 'host' => 'notruf.provider.at']),
        ])['extensions.conf'];

        self::assertStringContainsString("exten => 100,1,Gosub(cenx-ext-100,s,1)\n", $plan);
        self::assertStringContainsString("exten => 112,1,Goto(cenx-emergency,112,1)\n", $plan);
        self::assertStringContainsString("exten => 0112,1,Goto(cenx-emergency,112,1)\n", $plan);
        self::assertStringContainsString('exten => _0X.,1,Goto(cenx-outbound,${EXTEN:1},1)', $plan);
        self::assertStringContainsString('exten => _00X.,1,Set(CENX_NEED=3)', $plan);
        self::assertStringContainsString('exten => _0900X.,1,Set(CENX_NEED=4)', $plan);
        self::assertStringContainsString('GotoIf($[0${CENX_PERM} < ${CENX_NEED}]?denied)', $plan);
        self::assertStringContainsString('GotoIf($[${GROUP_COUNT(cenx-outbound)} > 15]?limit)', $plan);

        // Normale Gespräche in Prioritätsreihenfolge, Notruf über den Notruf-Trunk zuerst
        $route = substr($plan, (int) strpos($plan, '[cenx-route]'), (int) strpos($plan, '[cenx-emergency]') - (int) strpos($plan, '[cenx-route]'));
        self::assertLessThan(strpos($route, 'cenx-trunk-3'), strpos($route, 'cenx-trunk-2'));
        $emergency = substr($plan, (int) strpos($plan, '[cenx-emergency]'), (int) strpos($plan, '[cenx-inbound]') - (int) strpos($plan, '[cenx-emergency]'));
        self::assertLessThan(strpos($emergency, 'cenx-trunk-2'), strpos($emergency, 'cenx-trunk-3'));
    }

    public function testWithoutTrunksOutboundCallsAreRejectedCleanly(): void
    {
        $plan = $this->generate()['extensions.conf'];

        self::assertStringContainsString('NoOp(Kein Trunk eingerichtet)', $plan);
    }

    public function testDidVariantsAndTargets(): void
    {
        $plan = $this->generate(
            [self::extension(), self::extension(['id' => 2, 'number' => '101', 'sip_username' => 'ext101'])],
            [self::trunk()],
            [
                ['number' => '+4312345678', 'description' => 'Zentrale', 'destination_type' => 'extension', 'destination_id' => 1],
                ['number' => '+4312345679', 'description' => 'Mailbox', 'destination_type' => 'voicemail', 'destination_id' => 2],
            ],
        )['extensions.conf'];

        foreach (['+4312345678', '4312345678', '012345678'] as $variant) {
            self::assertStringContainsString("exten => {$variant},1,NoOp(Durchwahl Zentrale)\n same => n,Gosub(cenx-ext-100,s,1)", $plan);
        }
        self::assertStringContainsString("exten => 012345679,1,NoOp(Durchwahl Mailbox)\n same => n,Answer()\n same => n,VoiceMail(101@default,u)", $plan);
    }

    public function testForwardingAndDoNotDisturb(): void
    {
        $plan = $this->generate([
            self::extension(['forward_busy' => '101', 'forward_no_answer' => '00664123456']),
            self::extension(['id' => 2, 'number' => '101', 'sip_username' => 'ext101', 'do_not_disturb' => 1, 'voicemail_enabled' => 0]),
        ])['extensions.conf'];

        self::assertStringContainsString('Dial(Local/101@cenx-forward-100/n,,T) ; Umleitung bei besetzt', $plan);
        self::assertStringContainsString('Dial(Local/00664123456@cenx-forward-100/n,,T) ; Umleitung bei Nichtmelden', $plan);
        self::assertStringContainsString("[cenx-forward-100]\nexten => _X.,1,Set(CENX_PERM=2)", $plan);
        // Nicht stören ohne Mailbox: besetzt
        $ext101 = substr($plan, (int) strpos($plan, '[cenx-ext-101]'));
        self::assertStringContainsString(" same => n,Goto(busy)\n", $ext101);
        self::assertStringContainsString(' same => n,Busy(10)', $ext101);
    }

    public function testVoicemailOnlyWithValidPin(): void
    {
        $files = $this->generate([
            self::extension(),
            self::extension(['id' => 2, 'number' => '101', 'sip_username' => 'ext101', 'voicemail_pin' => null]),
        ]);

        // Ohne eingerichteten E-Mail-Versand keine Adresse, sonst versucht Asterisk sendmail
        self::assertStringContainsString("100 => 4711,Empfang,,,attach=yes|delete=no\n", $files['voicemail.conf']);
        self::assertStringNotContainsString('[general]', $files['voicemail.conf']);
        self::assertStringNotContainsString('101 =>', $files['voicemail.conf']);
        self::assertStringNotContainsString('mailboxes=101@default', $files['pjsip.conf']);
    }

    public function testVoicemailByEmailThroughCenxQueue(): void
    {
        $settings = [
            'outbound_prefix' => '0',
            'voicemail_mail' => '1',
            'mail_from' => 'pbx@example.at',
            'mail_from_name' => 'Telefonanlage',
            'mail_command' => '/usr/bin/php /opt/cenx/bin/cenx-sendmail -t --spool=/var/spool/cenx-mail',
        ];
        $voicemail = (new ConfigGenerator())->generate([self::extension()], [], [], $settings)['voicemail.conf'];

        self::assertStringContainsString("[general](+)\nserveremail=pbx@example.at\nfromstring=Telefonanlage\n"
            . "mailcmd=/usr/bin/php /opt/cenx/bin/cenx-sendmail -t --spool=/var/spool/cenx-mail\n", $voicemail);
        self::assertStringContainsString('emailsubject=Neue Sprachnachricht von ${VM_CALLERID}', $voicemail);
        self::assertStringContainsString("100 => 4711,Empfang,empfang@example.at,,attach=yes|attachfmt=wav|delete=no\n", $voicemail);
        self::assertLessThan(strpos($voicemail, '[default]'), strpos($voicemail, '[general](+)'));

        $english = (new ConfigGenerator())->generate([self::extension()], [], [], ['default_language' => 'en'] + $settings);
        self::assertStringContainsString('emailsubject=New voicemail from ${VM_CALLERID}', $english['voicemail.conf']);

        // Ein manipulierter Befehl landet nie in der Konfiguration
        $evil = ['mail_command' => '/usr/bin/php x; rm -rf /'] + $settings;
        $files = (new ConfigGenerator())->generate([self::extension()], [], [], $evil);
        self::assertStringNotContainsString('mailcmd', $files['voicemail.conf']);
        self::assertStringNotContainsString('empfang@example.at', $files['voicemail.conf']);
    }

    public function testOutputIsDeterministic(): void
    {
        self::assertSame($this->generate(trunks: [self::trunk()]), $this->generate(trunks: [self::trunk()]));
    }

    public function testTransportsWithoutNatAndCertificate(): void
    {
        $files = $this->generate();
        $transports = $files['transports.conf'];

        self::assertStringContainsString("[cenx-udp]\ntype=transport\nallow_reload=yes\nprotocol=udp\nbind=0.0.0.0:5060\n\n", $transports);
        self::assertStringContainsString("[cenx-tcp]\n", $transports);
        self::assertStringContainsString("[cenx-ws]\n", $transports);
        self::assertStringNotContainsString('[cenx-tls]', $transports);
        self::assertStringNotContainsString('external_', $transports);
        self::assertStringNotContainsString('transport=cenx-udp', $files['pjsip.conf']);
        self::assertStringContainsString("rtpstart=10000\nrtpend=20000\n", $files['rtp.conf']);
        self::assertStringNotContainsString('stunaddr=', $files['rtp.conf']);
    }

    public function testTransportsBehindNatWithTls(): void
    {
        $files = (new ConfigGenerator())->generate([self::extension()], [], [], [
            'public_ip' => '203.0.113.10',
            'nat_local_nets' => '192.168.0.0/16, 10.0.0.0/8',
            'rtp_port_start' => '16384',
            'rtp_port_end' => '16584',
            'tls_cert_file' => '/etc/cenx/tls/fullchain.pem',
            'tls_key_file' => '/etc/cenx/tls/privkey.pem',
        ]);
        $transports = $files['transports.conf'];

        self::assertStringContainsString(
            "external_media_address=203.0.113.10\nexternal_signaling_address=203.0.113.10\n"
            . "local_net=192.168.0.0/16\nlocal_net=10.0.0.0/8\n",
            $transports,
        );
        self::assertStringContainsString(
            "[cenx-tls]\ntype=transport\nallow_reload=yes\nprotocol=tls\nbind=0.0.0.0:5061\n"
            . "cert_file=/etc/cenx/tls/fullchain.pem\npriv_key_file=/etc/cenx/tls/privkey.pem\n",
            $transports,
        );
        self::assertSame(3, substr_count($transports, 'external_media_address='), 'UDP, TCP und TLS');
        self::assertStringContainsString("rtpstart=16384\nrtpend=16584\n", $files['rtp.conf']);
        // Hinter NAT: öffentliche Adresse als ICE-Kandidat für den Webclient
        self::assertStringContainsString("icesupport=yes\nstunaddr=stun.l.google.com:19302\n", $files['rtp.conf']);
    }

    public function testOwnStunServerForWebrtc(): void
    {
        $files = (new ConfigGenerator())->generate([], [], [], [
            'webrtc_stun_server' => 'stun:stun.example.at:3478',
        ]);
        self::assertStringContainsString("stunaddr=stun.example.at:3478\n", $files['rtp.conf']);
    }

    public function testNatValuesCannotInjectConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ConfigGenerator())->generate([], [], [], ['public_ip' => "203.0.113.10\nbind=0.0.0.0:1"]);
    }

    public function testDidBlockRoutesDirectDialToExtension(): void
    {
        $plan = $this->generate(
            [self::extension(), self::extension(['id' => 2, 'number' => '120', 'sip_username' => 'ext120'])],
            [self::trunk()],
            [[
                'number' => '+431234567', 'description' => 'Block', 'destination_type' => 'extension',
                'destination_id' => 1, 'block_digits' => 2, 'block_prefix' => '1', 'block_unknown' => 'destination',
            ]],
        )['extensions.conf'];

        // Stammnummer allein: Ziel der Regel
        self::assertStringContainsString("exten => +431234567,1,NoOp(Durchwahl Block)\n same => n,Gosub(cenx-ext-100,s,1)", $plan);
        foreach (['+431234567' => 10, '431234567' => 9, '01234567' => 8] as $stem => $offset) {
            self::assertStringContainsString(
                "exten => _{$stem}XX,1,NoOp(Durchwahlblock Block)\n same => n,Set(CENX_DW=1\${EXTEN:{$offset}})\n"
                    . ' same => n,GotoIf($[${DIALPLAN_EXISTS(cenx-did-ext,${CENX_DW},1)}]?cenx-did-ext,${CENX_DW},1)'
                    . "\n same => n,NoOp(Keine Nebenstelle fuer Durchwahl \${CENX_DW})\n same => n,Gosub(cenx-ext-100,s,1)",
                $plan,
            );
        }
        self::assertStringContainsString("[cenx-did-ext]\nexten => 100,1,Gosub(cenx-ext-100,s,1)\n same => n,Hangup()\n"
            . "exten => 120,1,Gosub(cenx-ext-120,s,1)\n", $plan);
    }

    public function testDidBlockCanRejectUnknownAndAcceptAnyLength(): void
    {
        $plan = $this->generate(trunks: [self::trunk()], dids: [[
            'number' => '+431234567', 'description' => 'Block', 'destination_type' => 'extension',
            'destination_id' => 1, 'block_digits' => 99, 'block_prefix' => '', 'block_unknown' => 'reject',
        ]])['extensions.conf'];

        self::assertStringContainsString(
            "exten => _431234567X.,1,NoOp(Durchwahlblock Block)\n same => n,Set(CENX_DW=\${EXTEN:9})\n",
            $plan,
        );
        self::assertMatchesRegularExpression(
            '/_431234567X\.,1,.*\n.*\n.*\n same => n,NoOp\(Keine Nebenstelle[^\n]*\n same => n,Hangup\(1\)\n/',
            $plan,
        );
    }

    public function testSingleNumbersHaveNoBlockContext(): void
    {
        $plan = $this->generate(trunks: [self::trunk()], dids: [
            ['number' => '+4312345678', 'description' => 'Zentrale', 'destination_type' => 'extension', 'destination_id' => 1],
        ])['extensions.conf'];

        self::assertStringNotContainsString('cenx-did-ext', $plan);
        self::assertStringNotContainsString('Durchwahlblock', $plan);
    }

    public function testExtensionInBlockCallsOutWithDirectDial(): void
    {
        $block = [
            'number' => '+431234567', 'description' => 'Block', 'destination_type' => 'extension',
            'destination_id' => 1, 'block_digits' => 3, 'block_prefix' => '', 'block_caller_id' => 1,
        ];
        $files = $this->generate(
            [self::extension(), self::extension(['id' => 2, 'number' => '20', 'sip_username' => 'ext20']),
                self::extension(['id' => 3, 'number' => '101', 'sip_username' => 'ext101', 'outbound_caller_id' => '+4319999'])],
            [self::trunk()],
            [$block],
        );

        self::assertStringContainsString("[ext100]\ntype=endpoint\n", $files['pjsip.conf']);
        self::assertMatchesRegularExpression('/\[ext100\]\ntype=endpoint\n(.*\n)*?set_var=CENX_OUTBOUND_CID=\+431234567100\n/', $files['pjsip.conf']);
        // Falsche Länge: keine Durchwahl-ID; eigene Anrufer-ID geht vor
        self::assertMatchesRegularExpression('/\[ext20\]\ntype=endpoint\n(.*\n)*?set_var=CENX_OUTBOUND_CID=\n/', $files['pjsip.conf']);
        self::assertMatchesRegularExpression('/\[ext101\]\ntype=endpoint\n(.*\n)*?set_var=CENX_OUTBOUND_CID=\+4319999\n/', $files['pjsip.conf']);
        self::assertStringContainsString("[cenx-forward-100]\nexten => _X.,1,Set(CENX_PERM=", $files['extensions.conf']);
        self::assertStringContainsString("Set(CENX_OUTBOUND_CID=+431234567100)", $files['extensions.conf']);

        $off = $this->generate(trunks: [self::trunk()], dids: [['block_caller_id' => 0] + $block])['pjsip.conf'];
        self::assertStringContainsString("set_var=CENX_OUTBOUND_CID=\n", $off);
    }

    public function testTrunkNumberFormats(): void
    {
        $plan = $this->generate(trunks: [
            self::trunk(['dial_format' => 'e164']),
            self::trunk(['id' => 2, 'name' => 'B', 'dial_format' => 'international']),
            self::trunk(['id' => 3, 'name' => 'C']),
        ])['extensions.conf'];

        self::assertStringContainsString(
            " same => n,Set(CENX_NUM=\${EXTEN})\n"
                . ' same => n,ExecIf($["${CENX_NUM:0:2}" = "00"]?Set(CENX_NUM=+${CENX_NUM:2}))' . "\n"
                . ' same => n,ExecIf($["${CENX_NUM:0:1}" = "0"]?Set(CENX_NUM=+43${CENX_NUM:1}))' . "\n"
                . " same => n,Dial(PJSIP/\${CENX_NUM}@cenx-trunk-1,,T\${CENX_DIALOPT})\n",
            $plan,
        );
        self::assertStringContainsString('Set(CENX_NUM=0043${CENX_NUM:1})', $plan);
        self::assertStringContainsString('Dial(PJSIP/${CENX_NUM}@cenx-trunk-2,,T${CENX_DIALOPT})', $plan);
        self::assertStringContainsString('Dial(PJSIP/${EXTEN}@cenx-trunk-3,,T${CENX_DIALOPT})', $plan);
    }

    public function testTrunkRegistersFromUserViaProxyWithSrtp(): void
    {
        $pjsip = $this->generate(trunks: [self::trunk([
            'transport' => 'tcp',
            'host' => 'sip-trunk.telekom.de',
            'username' => '551234567890',
            'from_user' => '+49301234567',
            'from_domain' => 'sip-trunk.telekom.de',
            'outbound_proxy' => 'reg.sip-trunk.telekom.de',
            'srtp' => 1,
        ])])['pjsip.conf'];

        self::assertStringContainsString('client_uri=sip:+49301234567@sip-trunk.telekom.de' . "\n", $pjsip);
        self::assertStringContainsString("contact_user=+49301234567\n", $pjsip);
        self::assertStringContainsString("username=551234567890\n", $pjsip);
        self::assertMatchesRegularExpression('/type=registration\n(.*\n)*?outbound_proxy=sip:reg\.sip-trunk\.telekom\.de\\\;lr\n/', $pjsip);
        self::assertStringContainsString("media_encryption=sdes\n", $pjsip);
    }
}
