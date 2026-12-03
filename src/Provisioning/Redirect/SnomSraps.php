<?php

declare(strict_types=1);

namespace Cenx\Provisioning\Redirect;

use Cenx\Backup\Target\HttpClient;
use RuntimeException;

/**
 * Snom SRAPS (Secure Redirection and Provisioning Service). REST-API mit
 * Hawk-Signatur; Zugang (Access Key ID und Secret) aus dem SRAPS-Portal unter
 * „API Tokens“. Das Telefon bekommt die Einstellung setting_server mit der
 * eigenen Adresse samt Zugang.
 */
final class SnomSraps implements RedirectService
{
    public const BASE_URL = 'https://api.sraps.snom.com/api/v1/';

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $keyId,
        private readonly string $secret,
        private readonly string $baseUrl = self::BASE_URL,
    ) {
    }

    public function name(): string
    {
        return 'Snom SRAPS';
    }

    public function register(string $mac, string $url, string $username, string $password, string $serial): void
    {
        $base = rtrim($this->baseUrl, '/') . '/';
        $settingId = $this->settingServerId($base);
        $token = $this->json('GET', $base . 'tokens/' . rawurlencode($this->keyId));
        $company = $this->json('GET', (string) ($token['links']['company'] ?? ''));
        $endpoints = (string) ($company['links']['endpoints'] ?? '');
        if ($endpoints === '') {
            throw new RuntimeException(
                t('{service}: keine Firma zum API-Zugang gefunden.', ['service' => $this->name()]),
            );
        }
        // Benutzername und Passwort stehen in der Adresse: Snom übernimmt sie für alle weiteren Abrufe.
        $scheme = str_starts_with($url, 'http://') ? 'http://' : 'https://';
        $withAuth = $scheme . rawurlencode($username) . ':' . rawurlencode($password) . '@'
            . substr($url, strlen($scheme));
        $this->json('PUT', rtrim($endpoints, '/') . '/' . $mac, [
            'mac' => $mac,
            'autoprovisioning_enabled' => true,
            'settings_manager' => [
                $settingId => ['value' => $withAuth, 'attrs' => ['perm' => 'RW']],
            ],
        ]);
    }

    private function settingServerId(string $base): string
    {
        $next = $base . 'settings/?page_size=1000';
        for ($page = 0; $next !== '' && $page < 20; $page++) {
            [$settings, $headers] = $this->send('GET', $next);
            foreach (is_array($settings) ? $settings : [] as $setting) {
                if (is_array($setting) && ($setting['param_name'] ?? '') === 'setting_server') {
                    return (string) $setting['uuid'];
                }
            }
            $next = preg_match('/<([^>]+)>;\s*rel="next"/', $headers, $m) ? $m[1] : '';
        }
        throw new RuntimeException(
            t('{service}: Einstellung setting_server nicht gefunden.', ['service' => $this->name()]),
        );
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function json(string $method, string $url, ?array $body = null): array
    {
        [$data] = $this->send($method, $url, $body);

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: mixed, 1: string} Antwort und Link-Kopfzeile
     */
    private function send(string $method, string $url, ?array $body = null): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new RuntimeException(t('{service}: unerwartete Antwort.', ['service' => $this->name()]));
        }
        $payload = $body === null ? null : (string) json_encode($body, JSON_UNESCAPED_SLASHES);
        $headers = [
            'Accept' => 'application/json',
            'Authorization' => self::hawk(
                $this->keyId,
                $this->secret,
                $method,
                $url,
                // Wie der Snom-Client: auch ohne Inhalt eine Prüfsumme (über den leeren Inhalt)
                self::payloadHash($payload === null ? '' : 'application/json', $payload ?? ''),
                time(),
                self::nonce(),
            ),
        ];
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $response = $this->http->request($method, $url, $headers, $payload);
        if ($response['status'] === 401 || $response['status'] === 403) {
            throw new RuntimeException(t(
                'Anmeldung bei {service} fehlgeschlagen (HTTP {status}). Client-ID und Secret prüfen.',
                ['service' => $this->name(), 'status' => $response['status']],
            ));
        }
        if ($response['status'] >= 400) {
            throw new RuntimeException(t('{service} antwortet mit HTTP {status}: {body}', [
                'service' => $this->name(),
                'status' => $response['status'],
                'body' => mb_substr($response['body'], 0, 200),
            ]));
        }

        return [json_decode($response['body'], true), (string) ($response['headers']['link'] ?? '')];
    }

    private static function nonce(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
    }

    /**
     * Prüfsumme über den Inhalt für Hawk.
     */
    public static function payloadHash(string $contentType, string $payload): string
    {
        return base64_encode(hash('sha256', "hawk.1.payload\n{$contentType}\n{$payload}\n", true));
    }

    /**
     * Hawk-Kopfzeile (https://github.com/mozilla/hawk).
     */
    public static function hawk(
        string $id,
        string $key,
        string $method,
        string $url,
        string $hash,
        int $timestamp,
        string $nonce,
        string $ext = '',
    ): string {
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        $port = (string) ($parts['port'] ?? (($parts['scheme'] ?? '') === 'http' ? 80 : 443));
        $uri = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $normalized = "hawk.1.header\n{$timestamp}\n{$nonce}\n" . strtoupper($method) . "\n{$uri}\n{$host}\n{$port}\n"
            . "{$hash}\n{$ext}\n";
        $mac = base64_encode(hash_hmac('sha256', $normalized, $key, true));

        return sprintf('Hawk id="%s", ts="%d", nonce="%s"', $id, $timestamp, $nonce)
            . ($hash !== '' ? sprintf(', hash="%s"', $hash) : '')
            . ($ext !== '' ? sprintf(', ext="%s"', $ext) : '')
            . sprintf(', mac="%s"', $mac);
    }
}
