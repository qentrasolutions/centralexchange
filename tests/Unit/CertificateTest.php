<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Certificate\CertificateInfo;
use Cenx\Certificate\Domain;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CertificateTest extends TestCase
{
    public static function selfSignedPem(string $cn = 'tel.firma.at', int $days = 90): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => $cn], $key);
        self::assertNotFalse($csr);
        $cert = openssl_csr_sign($csr, null, $key, $days);
        self::assertNotFalse($cert);
        openssl_x509_export($cert, $pem);

        return $pem;
    }

    public function testReadsCertificate(): void
    {
        $info = CertificateInfo::fromPem(self::selfSignedPem() . "\n" . self::selfSignedPem('other.example'));

        self::assertNotNull($info);
        self::assertSame(['tel.firma.at'], $info->names);
        self::assertTrue($info->selfSigned);
        self::assertFalse($info->isLetsEncrypt());
        self::assertTrue($info->covers('TEL.firma.at'));
        self::assertFalse($info->covers('firma.at'));
        self::assertSame(89, $info->daysLeft(new DateTimeImmutable('+1 hour')));
    }

    public function testGarbageIsNoCertificate(): void
    {
        self::assertNull(CertificateInfo::fromPem('kein Zertifikat'));
        self::assertNull(CertificateInfo::fromFile('/nicht/vorhanden.pem'));
    }

    public function testDomainValidation(): void
    {
        self::assertSame('tel.firma.at', Domain::normalize(' Tel.Firma.AT. '));
        self::assertSame('', Domain::email(''));

        foreach (['localhost', '203.0.113.10', 'tel firma.at', '-x.firma.at', "tel.firma.at\n--x", 'a.b.1'] as $bad) {
            try {
                Domain::normalize($bad);
                self::fail("{$bad} hätte abgelehnt werden müssen");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        Domain::email('keine-mail');
    }
}
