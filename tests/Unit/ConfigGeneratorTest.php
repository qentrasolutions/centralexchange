<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Asterisk\ConfigGenerator;
use Tx9\Asterisk\NumberClass;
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
        self::assertStringContainsString('set_var=TX9_PERM=' . NumberClass::Mobile->level(), $pjsip);
        self::assertStringContainsString('mailboxes=100@default', $pjsip);
    }

    public function testEveryEndpointSpeaksThePromptLanguage(): void
    {
        $ext = self::extension(['mobile_devices' => [['id' => 8, 'secret' => 'GeheimGeheimGeheim5678']]]);
        $pjsip = $this->generate([$ext], [self::trunk()])['pjsip.conf'];

        $endpoints = substr_count($pjsip, "type=endpoint\n");
        self::assertGreaterThanOrEqual(4, $endpoints);
        self::assertSame($endpoints, substr_count($pjsip, "language=de\n"));

        $english = (new ConfigGenerator())->generate([$ext], [self::trunk()], [], ['prompt_language' => 'en']);
        self::assertSame($endpoints, substr_count($english['pjsip.conf'], "language=en\n"));
    }

    public function testPromptLanguageFallsBackToInterfaceLanguageThenGerman(): void
    {
        self::assertSame('de', ConfigGenerator::promptLanguage([]));
        self::assertSame('en', ConfigGenerator::promptLanguage(['default_language' => 'en']));
        self::assertSame('de', ConfigGenerator::promptLanguage(['default_language' => 'fr']));
        self::assertSame('de', ConfigGenerator::promptLanguage(['prompt_language' => 'de', 'default_language' => 'en']));
        self::assertSame('de', ConfigGenerator::promptLanguage(['prompt_language' => "en\nx"]));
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
            'tls_cert_file' => '/etc/tx9/tls/fullchain.pem',
            'tls_key_file' => '/etc/tx9/tls/privkey.pem',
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
        self::assertStringContainsString("[tx9-udp]\ntype=transport\nallow_reload=yes\nprotocol=udp\nbind=0.0.0.0:5060\n", $default);

        $files = (new ConfigGenerator())->generate([self::extension()], [], [], [
            'sip_port' => '5070',
            'sip_tls_port' => '5071',
            'tls_cert_file' => '/etc/tx9/tls/fullchain.pem',
            'tls_key_file' => '/etc/tx9/tls/privkey.pem',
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

        self::assertStringContainsString("[tx9-trunk-1-reg]\ntype=registration\n", $pjsip);
        self::assertStringContainsString('server_uri=sip:sip.provider.at:5060', $pjsip);
        self::assertStringContainsString('client_uri=sip:4312345@sip.provider.at:5060', $pjsip);
        self::assertStringContainsString("[tx9-trunk-1-identify]\ntype=identify\nendpoint=tx9-trunk-1\nmatch=sip.provider.at\n", $pjsip);
        self::assertStringContainsString('context=tx9-inbound', $pjsip);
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

        self::assertStringContainsString("exten => 100,1,Gosub(tx9-ext-100,s,1)\n", $plan);
        self::assertStringContainsString("exten => 112,1,Goto(tx9-emergency,112,1)\n", $plan);
        self::assertStringContainsString("exten => 0112,1,Goto(tx9-emergency,112,1)\n", $plan);
        self::assertStringContainsString('exten => _0X.,1,Goto(tx9-outbound,${EXTEN:1},1)', $plan);
        self::assertStringContainsString('exten => _00X.,1,Set(TX9_NEED=3)', $plan);
        self::assertStringContainsString('exten => _0900X.,1,Set(TX9_NEED=4)', $plan);
        self::assertStringContainsString('GotoIf($[0${TX9_PERM} < ${TX9_NEED}]?denied)', $plan);
        self::assertStringContainsString('GotoIf($[${GROUP_COUNT(tx9-outbound)} > 15]?limit)', $plan);

        // Normale Gespräche in Prioritätsreihenfolge, Notruf über den Notruf-Trunk zuerst
        $route = substr($plan, (int) strpos($plan, '[tx9-route]'), (int) strpos($plan, '[tx9-emergency]') - (int) strpos($plan, '[tx9-route]'));
        self::assertLessThan(strpos($route, 'tx9-trunk-3'), strpos($route, 'tx9-trunk-2'));
        $emergency = substr($plan, (int) strpos($plan, '[tx9-emergency]'), (int) strpos($plan, '[tx9-inbound]') - (int) strpos($plan, '[tx9-emergency]'));
        self::assertLessThan(strpos($emergency, 'tx9-trunk-2'), strpos($emergency, 'tx9-trunk-3'));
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
            self::assertStringContainsString("exten => {$variant},1,NoOp(Durchwahl Zentrale)\n same => n,Gosub(tx9-ext-100,s,1)", $plan);
        }
        self::assertStringContainsString("exten => 012345679,1,NoOp(Durchwahl Mailbox)\n same => n,Answer()\n same => n,VoiceMail(101@default,u)", $plan);
    }

    public function testForwardingAndDoNotDisturb(): void
    {
        $plan = $this->generate([
            self::extension(['forward_busy' => '101', 'forward_no_answer' => '00664123456']),
            self::extension(['id' => 2, 'number' => '101', 'sip_username' => 'ext101', 'do_not_disturb' => 1, 'voicemail_enabled' => 0]),
        ])['extensions.conf'];

        self::assertStringContainsString('Dial(Local/101@tx9-forward-100/n,,T) ; Umleitung bei besetzt', $plan);
        self::assertStringContainsString('Dial(Local/00664123456@tx9-forward-100/n,,T) ; Umleitung bei Nichtmelden', $plan);
        self::assertStringContainsString("[tx9-forward-100]\nexten => _X.,1,Set(TX9_PERM=2)", $plan);
        // Nicht stören ohne Mailbox: besetzt
        $ext101 = substr($plan, (int) strpos($plan, '[tx9-ext-101]'));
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

    public function testVoicemailByEmailThroughTx9Queue(): void
    {
        $settings = [
            'outbound_prefix' => '0',
            'voicemail_mail' => '1',
            'mail_from' => 'pbx@example.at',
            'mail_from_name' => 'Telefonanlage',
            'mail_command' => '/usr/bin/php /opt/tx9/bin/tx9-sendmail -t --spool=/var/spool/tx9-mail',
        ];
        $voicemail = (new ConfigGenerator())->generate([self::extension()], [], [], $settings)['voicemail.conf'];

        self::assertStringContainsString("[general](+)\nserveremail=pbx@example.at\nfromstring=Telefonanlage\n"
            . "mailcmd=/usr/bin/php /opt/tx9/bin/tx9-sendmail -t --spool=/var/spool/tx9-mail\n", $voicemail);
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

    public function testVoicemailByEmailCanBeSwitchedOffPerExtension(): void
    {
        $settings = [
            'outbound_prefix' => '0',
            'voicemail_mail' => '1',
            'mail_from' => 'pbx@example.at',
            'mail_command' => '/usr/bin/php /opt/tx9/bin/tx9-sendmail -t --spool=/var/spool/tx9-mail',
        ];
        $generate = static fn (array $ext): string => (new ConfigGenerator())
            ->generate([self::extension($ext)], [], [], $settings)['voicemail.conf'];

        // Abgeschaltet: keine Adresse, nichts wird gelöscht
        self::assertStringContainsString(
            "100 => 4711,Empfang,,,attach=yes|delete=no\n",
            $generate(['voicemail_email' => 0, 'voicemail_email_delete' => 1]),
        );
        // Nach dem Versand löschen
        self::assertStringContainsString(
            "100 => 4711,Empfang,empfang@example.at,,attach=yes|attachfmt=wav|delete=yes\n",
            $generate(['voicemail_email' => 1, 'voicemail_email_delete' => 1]),
        );
        // Ohne E-Mail-Adresse löscht Asterisk nie
        self::assertStringContainsString(
            "100 => 4711,Empfang,,,attach=yes|delete=no\n",
            $generate(['email' => null, 'voicemail_email_delete' => 1]),
        );
    }

    public function testOutputIsDeterministic(): void
    {
        self::assertSame($this->generate(trunks: [self::trunk()]), $this->generate(trunks: [self::trunk()]));
    }

    public function testTransportsWithoutNatAndCertificate(): void
    {
        $files = $this->generate();
        $transports = $files['transports.conf'];

        self::assertStringContainsString("[tx9-udp]\ntype=transport\nallow_reload=yes\nprotocol=udp\nbind=0.0.0.0:5060\n\n", $transports);
        self::assertStringContainsString("[tx9-tcp]\n", $transports);
        self::assertStringContainsString("[tx9-ws]\n", $transports);
        self::assertStringNotContainsString('[tx9-tls]', $transports);
        self::assertStringNotContainsString('external_', $transports);
        self::assertStringNotContainsString('transport=tx9-udp', $files['pjsip.conf']);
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
            'tls_cert_file' => '/etc/tx9/tls/fullchain.pem',
            'tls_key_file' => '/etc/tx9/tls/privkey.pem',
        ]);
        $transports = $files['transports.conf'];

        self::assertStringContainsString(
            "external_media_address=203.0.113.10\nexternal_signaling_address=203.0.113.10\n"
            . "local_net=192.168.0.0/16\nlocal_net=10.0.0.0/8\n",
            $transports,
        );
        self::assertStringContainsString(
            "[tx9-tls]\ntype=transport\nallow_reload=yes\nprotocol=tls\nbind=0.0.0.0:5061\n"
            . "cert_file=/etc/tx9/tls/fullchain.pem\npriv_key_file=/etc/tx9/tls/privkey.pem\n",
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
        self::assertStringContainsString("exten => +431234567,1,NoOp(Durchwahl Block)\n same => n,Gosub(tx9-ext-100,s,1)", $plan);
        foreach (['+431234567' => 10, '431234567' => 9, '01234567' => 8] as $stem => $offset) {
            self::assertStringContainsString(
                "exten => _{$stem}XX,1,NoOp(Durchwahlblock Block)\n same => n,Set(TX9_DW=1\${EXTEN:{$offset}})\n"
                    . ' same => n,GotoIf($[${DIALPLAN_EXISTS(tx9-did-ext,${TX9_DW},1)}]?tx9-did-ext,${TX9_DW},1)'
                    . "\n same => n,NoOp(Keine Nebenstelle fuer Durchwahl \${TX9_DW})\n same => n,Gosub(tx9-ext-100,s,1)",
                $plan,
            );
        }
        self::assertStringContainsString("[tx9-did-ext]\nexten => 100,1,Gosub(tx9-ext-100,s,1)\n same => n,Hangup()\n"
            . "exten => 120,1,Gosub(tx9-ext-120,s,1)\n", $plan);
    }

    public function testDidBlockCanRejectUnknownAndAcceptAnyLength(): void
    {
        $plan = $this->generate(trunks: [self::trunk()], dids: [[
            'number' => '+431234567', 'description' => 'Block', 'destination_type' => 'extension',
            'destination_id' => 1, 'block_digits' => 99, 'block_prefix' => '', 'block_unknown' => 'reject',
        ]])['extensions.conf'];

        self::assertStringContainsString(
            "exten => _431234567X.,1,NoOp(Durchwahlblock Block)\n same => n,Set(TX9_DW=\${EXTEN:9})\n",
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

        self::assertStringNotContainsString('tx9-did-ext', $plan);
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
        self::assertMatchesRegularExpression('/\[ext100\]\ntype=endpoint\n(.*\n)*?set_var=TX9_OUTBOUND_CID=\+431234567100\n/', $files['pjsip.conf']);
        // Falsche Länge: keine Durchwahl-ID; eigene Anrufer-ID geht vor
        self::assertMatchesRegularExpression('/\[ext20\]\ntype=endpoint\n(.*\n)*?set_var=TX9_OUTBOUND_CID=\n/', $files['pjsip.conf']);
        self::assertMatchesRegularExpression('/\[ext101\]\ntype=endpoint\n(.*\n)*?set_var=TX9_OUTBOUND_CID=\+4319999\n/', $files['pjsip.conf']);
        self::assertStringContainsString("[tx9-forward-100]\nexten => _X.,1,Set(TX9_PERM=", $files['extensions.conf']);
        self::assertStringContainsString("Set(TX9_OUTBOUND_CID=+431234567100)", $files['extensions.conf']);

        $off = $this->generate(trunks: [self::trunk()], dids: [['block_caller_id' => 0] + $block])['pjsip.conf'];
        self::assertStringContainsString("set_var=TX9_OUTBOUND_CID=\n", $off);
    }

    public function testTrunkNumberFormats(): void
    {
        $plan = $this->generate(trunks: [
            self::trunk(['dial_format' => 'e164']),
            self::trunk(['id' => 2, 'name' => 'B', 'dial_format' => 'international']),
            self::trunk(['id' => 3, 'name' => 'C']),
        ])['extensions.conf'];

        self::assertStringContainsString(
            " same => n,Set(TX9_NUM=\${EXTEN})\n"
                . ' same => n,ExecIf($["${TX9_NUM:0:2}" = "00"]?Set(TX9_NUM=+${TX9_NUM:2}))' . "\n"
                . ' same => n,ExecIf($["${TX9_NUM:0:1}" = "0"]?Set(TX9_NUM=+43${TX9_NUM:1}))' . "\n"
                . " same => n,Dial(PJSIP/\${TX9_NUM}@tx9-trunk-1,,T\${TX9_DIALOPT})\n",
            $plan,
        );
        self::assertStringContainsString('Set(TX9_NUM=0043${TX9_NUM:1})', $plan);
        self::assertStringContainsString('Dial(PJSIP/${TX9_NUM}@tx9-trunk-2,,T${TX9_DIALOPT})', $plan);
        self::assertStringContainsString('Dial(PJSIP/${EXTEN}@tx9-trunk-3,,T${TX9_DIALOPT})', $plan);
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
