<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Backup;

use Cenx\Backup\Target\HttpClient;

/**
 * Zeichnet Anfragen auf und liefert vorbereitete Antworten.
 */
final class RecordingHttpClient extends HttpClient
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, auth: mixed, body: ?string}> */
    public array $requests = [];

    /**
     * @param list<array{status: int, body: string, headers?: array<string, string>}> $responses
     */
    public function __construct(private array $responses)
    {
    }

    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        ?string $uploadFile = null,
        ?array $basicAuth = null,
        bool $verifyTls = true,
    ): array {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'auth' => $basicAuth,
            'body' => $body,
        ];

        return array_shift($this->responses) ?? ['status' => 500, 'body' => ''];
    }
}
