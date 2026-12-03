<?php

declare(strict_types=1);

namespace Cenx\Provisioning\Redirect;

use Cenx\Backup\Target\HttpClient;
use RuntimeException;

/**
 * Yealink-Gerätemanagement YMCS (Nachfolger des RPS). OAuth2 mit Client-ID
 * und Secret aus dem YMCS-Portal; jedes Telefon bekommt eine eigene
 * Server-Adresse samt Benutzername und Passwort (uniqueServerUrl, authName).
 */
final class YealinkYmcs implements RedirectService
{
    public const REGIONS = [
        'https://eu-api.ymcs.yealink.com' => 'Europa',
        'https://us-api.ymcs.yealink.com' => 'USA',
    ];

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
    ) {
    }

    public function name(): string
    {
        return 'Yealink YMCS/RPS';
    }

    public function register(string $mac, string $url, string $username, string $password, string $serial): void
    {
        $token = $this->token();
        // Ein vorhandener Eintrag (auch bei einer anderen Anlage dieses Kontos) wird ersetzt.
        $this->call($token, '/v2/rps/delDevices', ['deviceIdType' => 'mac', 'deviceIds' => [$mac]]);
        $result = $this->call($token, '/v2/rps/addDevicesByMac', [[
            'mac' => $mac,
            'uniqueServerUrl' => $url,
            'authName' => $username,
            'password' => $password,
            'remark' => 'CENX',
        ]]);
        if ((int) ($result['successCount'] ?? 0) < 1) {
            $info = (string) ($result['errors'][0]['errorInfo'] ?? json_encode($result));
            throw new RuntimeException(t('Yealink lehnt den Eintrag ab: {error}', ['error' => $info]));
        }
    }

    private function token(): string
    {
        $response = $this->http->request('POST', rtrim($this->baseUrl, '/') . '/v2/token', [
            'Authorization' => 'Basic ' . base64_encode($this->clientId . ':' . $this->clientSecret),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'timestamp' => (string) (int) floor(microtime(true) * 1000),
            'nonce' => bin2hex(random_bytes(16)),
        ], (string) json_encode(['grant_type' => 'client_credentials']));
        $data = json_decode($response['body'], true);
        if ($response['status'] !== 200 || !is_array($data) || !is_string($data['access_token'] ?? null)) {
            throw new RuntimeException(t(
                'Anmeldung bei {service} fehlgeschlagen (HTTP {status}). Client-ID und Secret prüfen.',
                ['service' => $this->name(), 'status' => $response['status']],
            ));
        }

        return $data['access_token'];
    }

    /**
     * @param array<mixed> $body
     * @return array<string, mixed>
     */
    private function call(string $token, string $path, array $body): array
    {
        $response = $this->http->request('POST', rtrim($this->baseUrl, '/') . $path, [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'timestamp' => (string) (int) floor(microtime(true) * 1000),
            'nonce' => bin2hex(random_bytes(16)),
        ], (string) json_encode($body, JSON_UNESCAPED_SLASHES));
        if ($response['status'] >= 400) {
            throw new RuntimeException(t('{service} antwortet mit HTTP {status}: {body}', [
                'service' => $this->name(),
                'status' => $response['status'],
                'body' => mb_substr($response['body'], 0, 200),
            ]));
        }
        $data = json_decode($response['body'], true);

        return is_array($data) ? $data : [];
    }
}
