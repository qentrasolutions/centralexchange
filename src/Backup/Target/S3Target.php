<?php

declare(strict_types=1);

namespace Tx9\Backup\Target;

use Tx9\Backup\ArchiveName;
use RuntimeException;
use SimpleXMLElement;

/**
 * S3-kompatibler Objektspeicher. Ein Archiv wird in einem Stück hochgeladen
 * (S3 erlaubt bis 5 GB je PUT).
 */
final class S3Target implements BackupTarget
{
    private readonly S3Signer $signer;
    private readonly string $scheme;
    private readonly string $host;
    private readonly string $prefix;

    public function __construct(
        string $endpoint,
        string $region,
        private readonly string $bucket,
        string $prefix,
        string $accessKey,
        string $secretKey,
        private readonly bool $pathStyle = true,
        private readonly HttpClient $http = new HttpClient(),
        private readonly ?int $clock = null,
    ) {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || !isset($parts['host']) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            throw new RuntimeException(t('Endpunkt als URL angeben, z. B. https://s3.eu-central-1.amazonaws.com'));
        }
        if (preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/', $bucket) !== 1) {
            throw new RuntimeException(t('Ungültiger Bucket-Name.'));
        }
        $this->scheme = $parts['scheme'];
        $this->host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $prefix = trim($prefix, '/');
        $this->prefix = $prefix === '' ? '' : $prefix . '/';
        $this->signer = new S3Signer($accessKey, $secretKey, $region === '' ? 'us-east-1' : $region);
    }

    public function test(): void
    {
        $this->list();
    }

    public function upload(string $localFile, string $name): void
    {
        $hash = hash_file('sha256', $localFile);
        $response = $this->send('PUT', $this->prefix . $name, [], $hash, [
            'content-type' => 'application/octet-stream',
        ], $localFile);
        $this->expect($response, [200], 'Hochladen');
    }

    public function list(): array
    {
        $names = [];
        // Auch Sicherungen aus der Zeit vor der Umbenennung (cenx-backup-…)
        foreach (ArchiveName::PREFIXES as $prefix) {
            $token = null;
            do {
                $query = ['list-type' => '2', 'prefix' => $this->prefix . $prefix . '-backup-'];
                if ($token !== null) {
                    $query['continuation-token'] = $token;
                }
                $response = $this->send('GET', '', $query, S3Signer::EMPTY_HASH);
                $this->expect($response, [200], 'Auflisten');
                [$page, $token] = self::parseList($response['body'], $this->prefix);
                array_push($names, ...$page);
            } while ($token !== null);
        }

        return $names;
    }

    public function delete(string $name): void
    {
        $response = $this->send('DELETE', $this->prefix . $name, [], S3Signer::EMPTY_HASH);
        $this->expect($response, [200, 204], 'Löschen');
    }

    /**
     * @return array{0: list<string>, 1: string|null} Dateinamen und Fortsetzungs-Token
     */
    public static function parseList(string $xml, string $prefix): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previous);
        if ($doc === false) {
            throw new RuntimeException('Antwort des Speichers ist kein gültiges XML.');
        }
        $names = [];
        foreach ($doc->Contents as $item) {
            $key = (string) $item->Key;
            if (str_starts_with($key, $prefix)) {
                $name = substr($key, strlen($prefix));
                if (ArchiveName::isBackup($name)) {
                    $names[] = $name;
                }
            }
        }
        $truncated = strtolower((string) $doc->IsTruncated) === 'true';
        $token = (string) $doc->NextContinuationToken;

        return [$names, $truncated && $token !== '' ? $token : null];
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $extraHeaders
     * @return array{status: int, body: string}
     */
    private function send(
        string $method,
        string $key,
        array $query,
        string $payloadHash,
        array $extraHeaders = [],
        ?string $file = null,
    ): array {
        if ($this->pathStyle) {
            $host = $this->host;
            $path = '/' . $this->bucket . '/' . $key;
        } else {
            $host = $this->bucket . '.' . $this->host;
            $path = '/' . $key;
        }
        $headers = $this->signer->sign(
            $method,
            $path,
            $query,
            ['host' => $host, 'x-amz-content-sha256' => $payloadHash] + $extraHeaders,
            $payloadHash,
            $this->clock ?? time(),
        );
        unset($headers['host']);
        $queryString = S3Signer::canonicalQuery($query);
        $url = $this->scheme . '://' . $host . S3Signer::encodePath($path)
            . ($queryString === '' ? '' : '?' . $queryString);

        return $this->http->request($method, $url, $headers, null, $file);
    }

    /**
     * @param array{status: int, body: string} $response
     * @param list<int> $ok
     */
    private function expect(array $response, array $ok, string $action): void
    {
        if (in_array($response['status'], $ok, true)) {
            return;
        }
        $detail = '';
        if (preg_match('#<Code>([^<]+)</Code>#', $response['body'], $m) === 1) {
            $detail = ' (' . $m[1] . ')';
        }
        $hint = match ($response['status']) {
            403 => t(': Zugriff verweigert, Schlüssel oder Berechtigung prüfen'),
            404 => t(': Bucket nicht gefunden'),
            301, 307 => t(': falsche Region oder falscher Endpunkt'),
            default => '',
        };

        throw new RuntimeException("{$action} fehlgeschlagen, HTTP {$response['status']}{$detail}{$hint}.");
    }
}
