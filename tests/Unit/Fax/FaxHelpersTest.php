<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Fax;

use Cenx\Fax\FaxService;
use Cenx\Fax\FaxSettings;
use Cenx\Fax\GhostscriptConverter;
use Cenx\Fax\MailToFax;
use Cenx\Fax\MimeMessage;
use Cenx\Fax\TiffInfo;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FaxHelpersTest extends TestCase
{
    public function testDialNumberAndIdentity(): void
    {
        self::assertSame('0049301234567', FaxSettings::dialNumber('+49 (30) 123-4567'));
        self::assertSame('0316123456', FaxSettings::dialNumber('0316 / 12 34 56'));
        foreach (['101', '1234567', '0900', '+43abc'] as $bad) {
            try {
                FaxSettings::dialNumber($bad);
                self::fail($bad);
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame('+43 1 2345678', FaxSettings::stationId('+43 (1) 234-5678'));
        self::assertSame('Mueller & Soehne GmbH EXTEN', FaxSettings::headerText('Müller & Söhne GmbH; ${EXTEN}'));
    }

    public function testSettingsFromInputAndDefaults(): void
    {
        $defaults = FaxSettings::fromSettings([]);
        self::assertSame(3, $defaults->maxAttempts);
        self::assertTrue($defaults->ecm);
        self::assertSame(14400, FaxSettings::fromSettings(['fax_max_rate' => '7200'])->maxRate);

        $input = ['max_attempts' => '5', 'retry_minutes' => '3', 'parallel' => '1', 'ecm' => '0', 'max_rate' => '9600',
            'keep_days' => '0', 'mail_enabled' => '1', 'mail_secret' => 'abc123'];
        $settings = FaxSettings::fromInput($input);
        self::assertSame(
            ['fax_max_attempts' => '5', 'fax_retry_minutes' => '3', 'fax_parallel' => '1', 'fax_ecm' => '0',
                'fax_max_rate' => '9600', 'fax_keep_days' => '0', 'fax_mail_enabled' => '1', 'fax_mail_secret' => 'abc123'],
            $settings->toSettings(),
        );
        $this->expectException(InvalidArgumentException::class);
        FaxSettings::fromInput(['max_attempts' => '0'] + $input);
    }

    public function testMimeAttachmentsAndAddresses(): void
    {
        $raw = "From: =?UTF-8?B?QW5uYSBCw6RyZw==?= <Anna@Example.at>\r\nTo: 0316123@fax.example.at\r\n"
            . "Subject: =?UTF-8?Q?Rechnung_M=C3=A4rz?=\r\n"
            . "Content-Type: multipart/mixed; boundary=outer\r\n\r\npreamble\r\n--outer\r\n"
            . "Content-Type: multipart/alternative; boundary=\"inner\"\r\n\r\n--inner\r\nContent-Type: text/plain\r\n\r\n"
            . "Text\r\n--inner--\r\n--outer\r\nContent-Type: application/octet-stream\r\n"
            . "Content-Disposition: attachment; filename*=UTF-8''Rechnung%20M%C3%A4rz.pdf\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode('%PDF-1.4 eins'))
            . "--outer\r\nContent-Type: image/png; name=logo.png\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . base64_encode('png') . "\r\n--outer--\r\n";
        $mail = MimeMessage::parse($raw);
        self::assertSame('Rechnung März', $mail->header('subject'));
        self::assertSame('anna@example.at', MailToFax::firstAddress($mail->header('from')));
        self::assertSame('0316123@fax.example.at', MailToFax::firstAddress($mail->header('to')));
        self::assertSame(
            [['name' => 'Rechnung März.pdf', 'data' => '%PDF-1.4 eins']],
            $mail->attachments('application/pdf', '.pdf'),
        );
    }

    public function testErrorTextsAndMeta(): void
    {
        self::assertSame('Besetzt.', FaxService::dialError('BUSY'));
        self::assertStringContainsString('Berechtigung', FaxService::dialError(''));
        self::assertStringContainsString('kein Faxgerät', FaxService::faxError(
            ['status' => 'FAILED', 'error' => 'FAX_NEGOTIATION_FAILED'],
            false,
        ));
        self::assertStringContainsString('bevor', FaxService::faxError(['status' => ''], false));

        $file = tempnam(sys_get_temp_dir(), 'fax');
        file_put_contents($file, "answered=1|status=SUCCESS|pages=2|end=1");
        self::assertSame(['answered' => '1', 'status' => 'SUCCESS', 'pages' => '2', 'end' => '1'], FaxService::readMeta($file));
        unlink($file);
    }

    public function testGhostscriptRoundTrip(): void
    {
        if (!is_executable('/usr/bin/gs') || !is_executable('/usr/bin/tiff2pdf')) {
            self::markTestSkipped('Ghostscript oder tiff2pdf fehlt.');
        }
        $dir = sys_get_temp_dir() . '/cenx-gs-' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            file_put_contents($dir . '/a.ps', "%!PS\n/Helvetica findfont 20 scalefont setfont\n"
                . "72 700 moveto (Seite 1) show showpage 72 700 moveto (Seite 2) show showpage\n");
            exec('/usr/bin/gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -sOutputFile='
                . escapeshellarg($dir . '/a.pdf') . ' ' . escapeshellarg($dir . '/a.ps'));
            $converter = new GhostscriptConverter();
            self::assertSame(2, $converter->pdfToTiff([$dir . '/a.pdf'], $dir . '/a.tif'));
            self::assertSame(2, TiffInfo::pages($dir . '/a.tif'));
            $converter->tiffToPdf($dir . '/a.tif', $dir . '/b.pdf');
            self::assertTrue(GhostscriptConverter::isPdf($dir . '/b.pdf'));
            self::assertSame(0, TiffInfo::pages($dir . '/a.pdf'));
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }
}
