<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Asterisk\ConfigGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Webclient im Wählplan: zweiter WebRTC-Endpunkt je Nebenstelle, paralleles
 * Klingeln, Hints für den Präsenzstatus, Status aus der AstDB und
 * Warteschlangen-Agenten über Local-Kanäle.
 */
final class WebclientDialplanTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private function generate(): array
    {
        $extension = [
            'id' => 1,
            'number' => '100',
            'display_name' => 'Empfang',
            'sip_username' => 'ext100',
            'sip_secret' => 'GeheimGeheimGeheim1234',
            'max_contacts' => 3,
            'outbound_permission' => 'mobile',
            'voicemail_enabled' => 0,
            'ring_timeout_seconds' => 20,
        ];

        return (new ConfigGenerator())->generate([$extension], [], [], ['outbound_prefix' => '0']);
    }

    public function testBrowserEndpointUsesWebRtcAndOwnAuth(): void
    {
        $pjsip = $this->generate()['pjsip.conf'];

        self::assertStringContainsString("[ext100-web]\ntype=endpoint\n", $pjsip);
        self::assertStringContainsString("auth=ext100-web-auth\naors=ext100-web\n", $pjsip);
        self::assertStringContainsString("webrtc=yes\ndtls_auto_generate_cert=yes\n", $pjsip);
        self::assertStringContainsString("allow=opus,g722,alaw,ulaw\n", $pjsip);
        self::assertStringContainsString("[ext100-web-auth]\ntype=auth\nauth_type=userpass\nusername=ext100-web\n", $pjsip);
        // gleiche Berechtigungen wie das Tischtelefon
        self::assertSame(2, substr_count($pjsip, 'set_var=CENX_EXTENSION=100'));
    }

    public function testPhoneAndBrowserRingTogetherAndShareOneHint(): void
    {
        $dialplan = $this->generate()['extensions.conf'];

        self::assertStringContainsString('exten => 100,hint,PJSIP/ext100&PJSIP/ext100-web', $dialplan);
        self::assertStringContainsString('Dial(PJSIP/ext100&PJSIP/ext100-web,20,t)', $dialplan);
    }

    public function testPresenceStatusIsReadFromAstDb(): void
    {
        $dialplan = $this->generate()['extensions.conf'];

        self::assertStringContainsString('Set(CENX_STATUS=${DB(cenx-status/100)})', $dialplan);
        self::assertStringContainsString('GotoIf($["${CENX_STATUS}" = "dnd"]?busy)', $dialplan);
        self::assertStringContainsString('Set(CENX_AWAY=${DB(cenx-away/100)})', $dialplan);
        self::assertStringContainsString('Dial(Local/${FILTER(0123456789+,${CENX_AWAY})}@cenx-forward-100/n,,T)', $dialplan);
    }

    public function testQueueAgentsRingBothDevicesAndRespectDnd(): void
    {
        $dialplan = $this->generate()['extensions.conf'];

        self::assertStringContainsString(
            "[cenx-agent]\nexten => 100,1,GotoIf(\$[\"\${DB(cenx-status/100)}\" = \"dnd\"]?busy)\n"
            . " same => n,Dial(PJSIP/ext100&PJSIP/ext100-web,,t)\n",
            $dialplan,
        );
    }
}
