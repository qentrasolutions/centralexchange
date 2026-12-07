<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit\Backup;

use Tx9\Backup\Target\DirectoryTarget;
use Tx9\Backup\Target\HttpClient;
use Tx9\Backup\Target\S3Signer;
use Tx9\Backup\Target\S3Target;
use Tx9\Backup\Target\SftpTarget;
use Tx9\Backup\Target\SmbTarget;
use Tx9\Backup\Target\WebDavTarget;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TargetsTest extends TestCase
{
    /**
     * Beispiel "GET Object" aus der AWS-Dokumentation zu Signature Version 4.
     */
    public function testS3SignatureMatchesAwsExample(): void
    {
        $signer = new S3Signer('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1');
        $headers = $signer->sign('GET', '/test.txt', [], [
            'host' => 'examplebucket.s3.amazonaws.com',
            'range' => 'bytes=0-9',
            'x-amz-content-sha256' => S3Signer::EMPTY_HASH,
        ], S3Signer::EMPTY_HASH, gmmktime(0, 0, 0, 5, 24, 2013));

        self::assertSame('20130524T000000Z', $headers['x-amz-date']);
        self::assertSame(
            'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, '
            . 'SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, '
            . 'Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41',
            $headers['Authorization'],
        );
    }

    /**
     * Beispiel "GET Bucket (List Objects)" aus der AWS-Dokumentation: Abfrageparameter.
     */
    public function testS3SignatureWithQueryMatchesAwsExample(): void
    {
        $signer = new S3Signer('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1');
        $headers = $signer->sign('GET', '/', ['prefix' => 'J', 'max-keys' => '2'], [
            'host' => 'examplebucket.s3.amazonaws.com',
            'x-amz-content-sha256' => S3Signer::EMPTY_HASH,
        ], S3Signer::EMPTY_HASH, gmmktime(0, 0, 0, 5, 24, 2013));

        self::assertStringEndsWith(
            'Signature=34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7',
            $headers['Authorization'],
        );
    }

    public function testS3RequestsUsePathStyleAndSignedHeaders(): void
    {
        $http = new RecordingHttpClient([
            ['status' => 200, 'body' => '<ListBucketResult><IsTruncated>false</IsTruncated>'
                . '<Contents><Key>tx9/tx9-backup-20261201-023000.tar.gz.enc</Key></Contents>'
                . '<Contents><Key>tx9/sonstiges.txt</Key></Contents></ListBucketResult>'],
            // Sicherungen aus der Zeit vor der Umbenennung
            ['status' => 200, 'body' => '<ListBucketResult><IsTruncated>false</IsTruncated>'
                . '<Contents><Key>tx9/cenx-backup-20261101-023000.tar.gz</Key></Contents></ListBucketResult>'],
        ]);
        $target = new S3Target('https://fsn1.your-objectstorage.com', 'fsn1', 'firma', '/tx9/', 'AK', 'SK', true, $http);

        self::assertSame(
            ['tx9-backup-20261201-023000.tar.gz.enc', 'cenx-backup-20261101-023000.tar.gz'],
            $target->list(),
        );
        self::assertStringEndsWith('prefix=tx9%2Fcenx-backup-', $http->requests[1]['url']);
        $request = $http->requests[0];
        self::assertSame('GET', $request['method']);
        self::assertSame(
            'https://fsn1.your-objectstorage.com/firma/?list-type=2&prefix=tx9%2Ftx9-backup-',
            $request['url'],
        );
        self::assertStringStartsWith('AWS4-HMAC-SHA256 Credential=AK/', $request['headers']['Authorization']);
        self::assertArrayNotHasKey('host', $request['headers']);
    }

    public function testS3ListFollowsContinuationAndReportsErrors(): void
    {
        [$names, $token] = S3Target::parseList(
            '<ListBucketResult><IsTruncated>true</IsTruncated><NextContinuationToken>abc</NextContinuationToken>'
            . '<Contents><Key>tx9-backup-20261201-023000.tar.gz</Key></Contents></ListBucketResult>',
            '',
        );
        self::assertSame(['tx9-backup-20261201-023000.tar.gz'], $names);
        self::assertSame('abc', $token);

        $http = new RecordingHttpClient([['status' => 403, 'body' => '<Error><Code>AccessDenied</Code></Error>']]);
        $target = new S3Target('https://s3.example.com', '', 'firma', '', 'AK', 'SK', true, $http);
        $this->expectExceptionMessage('HTTP 403 (AccessDenied): Zugriff verweigert');
        $target->test();
    }

    public function testWebDavListingFromNextcloud(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0"?>
            <d:multistatus xmlns:d="DAV:">
              <d:response><d:href>/remote.php/dav/files/anna/Backups/TX9/</d:href></d:response>
              <d:response><d:href>/remote.php/dav/files/anna/Backups/TX9/tx9-backup-20261201-023000.tar.gz.enc</d:href></d:response>
              <d:response><d:href>/remote.php/dav/files/anna/Backups/TX9/Notizen%20alt.txt</d:href></d:response>
            </d:multistatus>
            XML;

        self::assertSame(['tx9-backup-20261201-023000.tar.gz.enc'], WebDavTarget::parseListing($xml));
    }

    public function testWebDavCreatesMissingFolderAndUploads(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'tx9');
        file_put_contents((string) $file, 'daten');
        $http = new RecordingHttpClient([
            ['status' => 404, 'body' => ''],
            ['status' => 201, 'body' => ''],
            ['status' => 201, 'body' => ''],
        ]);
        $target = new WebDavTarget('https://cloud.example.at/dav/TX9', 'anna', 'app-pass', true, $http);
        $target->upload((string) $file, 'tx9-backup-20261201-023000.tar.gz');
        unlink((string) $file);

        self::assertSame(['PROPFIND', 'MKCOL', 'PUT'], array_column($http->requests, 'method'));
        self::assertSame('https://cloud.example.at/dav/TX9/tx9-backup-20261201-023000.tar.gz', $http->requests[2]['url']);
        self::assertSame(['anna', 'app-pass'], $http->requests[2]['auth']);
    }

    public function testDirectoryTargetOnlyAllowsDataLocations(): void
    {
        foreach (['/etc/cron.d', '/', '/mnt/', '/mnt/../etc', 'relativ', '/root/x'] as $bad) {
            try {
                new DirectoryTarget($bad);
                self::fail("{$bad} hätte abgelehnt werden müssen");
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
        new DirectoryTarget('/mnt/nas/tx9');
        self::assertTrue(true);
    }

    public function testDirectoryTargetUploadListAndRetention(): void
    {
        $root = sys_get_temp_dir() . '/tx9-dir-' . bin2hex(random_bytes(4));
        mkdir($root . '/nas', 0700, true);
        $target = new DirectoryTarget($root . '/nas', [$root . '/']);
        $file = $root . '/archiv';
        file_put_contents($file, 'x');
        file_put_contents($root . '/nas/fremd.txt', 'bleibt');

        $target->upload($file, 'tx9-backup-20261201-023000.tar.gz');
        $target->upload($file, 'tx9-backup-20261202-023000.tar.gz');
        self::assertSame(
            ['tx9-backup-20261201-023000.tar.gz', 'tx9-backup-20261202-023000.tar.gz'],
            $target->list(),
        );
        $target->delete('tx9-backup-20261201-023000.tar.gz');
        self::assertSame(['tx9-backup-20261202-023000.tar.gz'], $target->list());
        self::assertFileExists($root . '/nas/fremd.txt');

        try {
            $target->delete('fremd.txt');
            self::fail('Fremde Dateien dürfen nicht gelöscht werden');
        } catch (RuntimeException) {
            self::assertFileExists($root . '/nas/fremd.txt');
        }
        exec('rm -rf ' . escapeshellarg($root));
    }

    public function testInputValidationAgainstInjection(): void
    {
        $cases = [
            static fn () => new SftpTarget('nas; rm -rf /', 22, 'u', 'p', '/backup'),
            static fn () => new SftpTarget('nas', 22, 'u', 'p', '/backup"; rm x'),
            static fn () => new SmbTarget('nas', 'backup', 'tx9"; del *', 'u', 'p', '', '/tmp'),
            static fn () => new SmbTarget('nas', 'backup', 'tx9', 'u', "p\nusername = x", '', '/tmp'),
            static fn () => new S3Target('ftp://x', '', 'bucket', '', 'a', 'b'),
            static fn () => new WebDavTarget('file:///etc/passwd', '', ''),
        ];
        foreach ($cases as $i => $case) {
            try {
                $case();
                self::fail("Fall {$i} hätte abgelehnt werden müssen");
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }
}
