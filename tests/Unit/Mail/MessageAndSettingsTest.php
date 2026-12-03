<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Mail;

use Cenx\Event\Severity;
use Cenx\Mail\MailSettings;
use Cenx\Mail\Message;
use Cenx\Security\SecretBox;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MessageAndSettingsTest extends TestCase
{
    public function testRendersPlainTextWithEncodedHeaders(): void
    {
        $raw = (new Message('Grüße aus Wien', "Zeile 1\nZeile 2 mit ä"))
            ->to('anna@example.at')
            ->render('pbx@example.at', 'Telefonanlage Müller');

        self::assertStringContainsString("To: anna@example.at\r\n", $raw);
        self::assertStringContainsString('Subject: =?UTF-8?B?' . base64_encode('Grüße aus Wien') . '?=', $raw);
        self::assertStringContainsString('From: =?UTF-8?B?', $raw);
        self::assertStringContainsString('<pbx@example.at>', $raw);
        self::assertMatchesRegularExpression('/Message-ID: <[0-9a-f]{24}@example\.at>/', $raw);
        self::assertStringContainsString("Content-Transfer-Encoding: quoted-printable\r\n\r\nZeile 1\r\nZeile 2 mit =C3=A4", $raw);
    }

    public function testHeaderInjectionIsImpossible(): void
    {
        $raw = (new Message("Betreff\r\nBcc: boese@example.com", 'x'))
            ->to('anna@example.at')
            ->render('pbx@example.at', "Name\r\nX-Evil: 1");
        self::assertStringNotContainsString("\r\nBcc:", $raw);
        self::assertStringNotContainsString("\r\nX-Evil", $raw);

        $this->expectException(InvalidArgumentException::class);
        (new Message('x', 'y'))->to("anna@example.at\r\nBcc: x@example.com");
    }

    public function testAttachmentIsBase64(): void
    {
        $raw = (new Message('Sprachnachricht', 'Text'))
            ->to('anna@example.at')
            ->attach('msg0001.wav', str_repeat("\x00\x01", 100), 'audio/wav')
            ->render('pbx@example.at', 'CENX');

        self::assertStringContainsString('Content-Type: multipart/mixed; boundary="', $raw);
        self::assertStringContainsString('Content-Type: audio/wav; name="msg0001.wav"', $raw);
        self::assertStringContainsString(substr(base64_encode(str_repeat("\x00\x01", 100)), 0, 76), $raw);
    }

    public function testSettingsValidateAndRoundTripWithEncryptedPassword(): void
    {
        $box = new SecretBox(SecretBox::generateKey());
        $settings = MailSettings::fromInput([
            'enabled' => '1',
            'host' => 'smtp.example.at',
            'port' => '465',
            'encryption' => 'ssl',
            'verify_tls' => '1',
            'username' => 'pbx@example.at',
            'password' => 'g€heim',
            'from_address' => 'pbx@example.at',
            'from_name' => 'CENX Wien',
            'voicemail' => '1',
            'missed_calls' => '',
            'admin_recipients' => "it@example.at, chef@example.at\nit@example.at",
            'event_level' => 'error',
        ], new MailSettings());
        $stored = $settings->toSettings($box);
        self::assertNotSame('g€heim', $stored['mail_password']);
        self::assertSame("it@example.at\nchef@example.at", $stored['mail_admin_recipients']);

        $loaded = MailSettings::fromSettings($stored, $box);
        self::assertSame('g€heim', $loaded->password);
        self::assertTrue($loaded->sendsVoicemail());
        self::assertFalse($loaded->sendsMissedCalls());
        self::assertTrue($loaded->reportsEvent(Severity::Error));
        self::assertFalse($loaded->reportsEvent(Severity::Warning));

        // Leeres Passwortfeld behält das gespeicherte
        $again = MailSettings::fromInput(['port' => '465', 'encryption' => 'ssl', 'event_level' => ''], $loaded);
        self::assertSame('g€heim', $again->password);
        self::assertFalse($again->reportsEvent(Severity::Error));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidInput(): iterable
    {
        yield 'Host' => [['host' => 'smtp example']];
        yield 'Port' => [['port' => '70000']];
        yield 'Absender' => [['from_address' => 'kein-at']];
        yield 'Absendername' => [['from_name' => 'A; mailcmd=rm']];
        yield 'Empfänger' => [['admin_recipients' => 'ok@example.at, kaputt']];
        yield 'ohne Server eingeschaltet' => [['enabled' => '1', 'from_address' => 'pbx@example.at']];
    }

    /**
     * @param array<string, string> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidInput')]
    public function testRejectsInvalidInput(array $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        MailSettings::fromInput($input + ['port' => '587', 'encryption' => 'starttls', 'event_level' => ''], new MailSettings());
    }
}
