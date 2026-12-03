<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Mail;

use Cenx\Mail\MailException;
use Cenx\Mail\MailSettings;
use Cenx\Mail\SmtpTransport;
use PHPUnit\Framework\TestCase;

/**
 * Der Server ist ein Socket-Paar: Seine Antworten stehen vorab im Puffer,
 * danach wird gelesen, was der Client geschickt hat.
 */
final class SmtpTransportTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    public function testSendsWithAuthLoginAndDotStuffing(): void
    {
        $transport = $this->transport(
            ['username' => 'pbx@example.at', 'password' => 'geheim'],
            "220 mail.example.at ESMTP\r\n"
            . "250-mail.example.at\r\n250-SIZE 1000000\r\n250 AUTH LOGIN\r\n"
            . "334 VXNlcm5hbWU6\r\n334 UGFzc3dvcmQ6\r\n235 ok\r\n"
            . "250 ok\r\n250 ok\r\n354 go\r\n250 queued\r\n221 bye\r\n",
        );
        $transport->send('pbx@example.at', ['anna@example.at'], "Subject: x\n\n.Punkt am Anfang\nEnde");

        $sent = $this->clientOutput();
        self::assertStringContainsString("AUTH LOGIN\r\n" . base64_encode('pbx@example.at') . "\r\n" . base64_encode('geheim') . "\r\n", $sent);
        self::assertStringContainsString("MAIL FROM:<pbx@example.at>\r\nRCPT TO:<anna@example.at>\r\nDATA\r\n", $sent);
        self::assertStringContainsString("Subject: x\r\n\r\n..Punkt am Anfang\r\nEnde\r\n.\r\nQUIT\r\n", $sent);
        // Das Protokoll für die Anzeige enthält keine Anmeldedaten
        self::assertStringNotContainsString(base64_encode('geheim'), implode("\n", $transport->transcript()));
    }

    public function testAuthPlainIsPreferred(): void
    {
        $transport = $this->transport(
            ['username' => 'u', 'password' => 'p'],
            "220 hi\r\n250-hi\r\n250 AUTH LOGIN PLAIN\r\n235 ok\r\n250 ok\r\n250 ok\r\n354 go\r\n250 ok\r\n221 bye\r\n",
        );
        $transport->send('pbx@example.at', ['anna@example.at'], "Subject: x\r\n\r\nx");
        self::assertStringContainsString('AUTH PLAIN ' . base64_encode("\0u\0p") . "\r\n", $this->clientOutput());
    }

    public function testRejectedLoginReportsServerReply(): void
    {
        $transport = $this->transport(
            ['username' => 'u', 'password' => 'falsch'],
            "220 hi\r\n250-hi\r\n250 AUTH PLAIN\r\n535 5.7.8 Authentication credentials invalid\r\n",
        );
        try {
            $transport->send('pbx@example.at', ['anna@example.at'], "Subject: x\r\n\r\nx");
            self::fail('Erwartet: MailException');
        } catch (MailException $e) {
            self::assertStringContainsString('535 5.7.8 Authentication credentials invalid', $e->getMessage());
            self::assertFalse($e->permanent);
        }
    }

    public function testAllRecipientsRejectedIsPermanent(): void
    {
        $transport = $this->transport(
            [],
            "220 hi\r\n250 hi\r\n250 ok\r\n550 5.1.1 unknown user\r\n",
        );
        try {
            $transport->send('pbx@example.at', ['weg@example.at'], "Subject: x\r\n\r\nx");
            self::fail('Erwartet: MailException');
        } catch (MailException $e) {
            self::assertTrue($e->permanent);
            self::assertStringContainsString('550 5.1.1 unknown user', $e->getMessage());
        }
    }

    public function testStartTlsMustBeOffered(): void
    {
        $transport = $this->transport(['encryption' => 'starttls'], "220 hi\r\n250 hi\r\n");
        $this->expectException(MailException::class);
        $this->expectExceptionMessage('STARTTLS');
        $transport->send('pbx@example.at', ['anna@example.at'], "Subject: x\r\n\r\nx");
    }

    /**
     * @param array<string, string> $settings
     */
    private function transport(array $settings, string $replies): SmtpTransport
    {
        [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        fwrite($server, $replies);
        $this->server = $server;
        $mail = new MailSettings(
            host: 'mail.example.at',
            port: 25,
            encryption: $settings['encryption'] ?? 'none',
            username: $settings['username'] ?? '',
            password: $settings['password'] ?? '',
        );

        return new SmtpTransport($mail, static fn () => $client, 'pbx.example.at');
    }

    private function clientOutput(): string
    {
        assert($this->server !== null);
        stream_set_blocking($this->server, false);

        return (string) stream_get_contents($this->server);
    }
}
