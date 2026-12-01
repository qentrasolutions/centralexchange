<?php

declare(strict_types=1);

namespace Cenx\Backup\Target;

/**
 * AWS Signature Version 4 für S3 und S3-kompatible Speicher
 * (AWS, Hetzner, Wasabi, MinIO, IONOS, Backblaze B2 …).
 */
final class S3Signer
{
    public const EMPTY_HASH = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    public function __construct(
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly string $region,
        private readonly string $service = 's3',
    ) {
    }

    /**
     * @param array<string, string> $query unkodierte Parameter
     * @param array<string, string> $headers müssen host und x-amz-content-sha256 enthalten
     * @return array<string, string> $headers ergänzt um x-amz-date und Authorization
     */
    public function sign(
        string $method,
        string $path,
        array $query,
        array $headers,
        string $payloadHash,
        int $timestamp,
    ): array {
        $amzDate = gmdate('Ymd\THis\Z', $timestamp);
        $date = substr($amzDate, 0, 8);
        $headers['x-amz-date'] = $amzDate;

        $canonicalHeaders = [];
        foreach ($headers as $name => $value) {
            $canonicalHeaders[strtolower($name)] = trim((string) preg_replace('/\s+/', ' ', $value));
        }
        ksort($canonicalHeaders, SORT_STRING);
        $signedHeaders = implode(';', array_keys($canonicalHeaders));
        $headerBlock = '';
        foreach ($canonicalHeaders as $name => $value) {
            $headerBlock .= $name . ':' . $value . "\n";
        }

        $canonicalRequest = implode("\n", [
            $method,
            self::encodePath($path),
            self::canonicalQuery($query),
            $headerBlock,
            $signedHeaders,
            $payloadHash,
        ]);
        $scope = "{$date}/{$this->region}/{$this->service}/aws4_request";
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);

        $key = hash_hmac('sha256', $date, 'AWS4' . $this->secretKey, true);
        $key = hash_hmac('sha256', $this->region, $key, true);
        $key = hash_hmac('sha256', $this->service, $key, true);
        $key = hash_hmac('sha256', 'aws4_request', $key, true);
        $signature = hash_hmac('sha256', $stringToSign, $key);

        $headers['Authorization'] = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->accessKey,
            $scope,
            $signedHeaders,
            $signature,
        );

        return $headers;
    }

    public static function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * @param array<string, string> $query
     */
    public static function canonicalQuery(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            $pairs[rawurlencode((string) $name)] = rawurlencode($value);
        }
        ksort($pairs, SORT_STRING);
        $parts = [];
        foreach ($pairs as $name => $value) {
            $parts[] = $name . '=' . $value;
        }

        return implode('&', $parts);
    }
}
