<?php

declare(strict_types=1);

namespace Cenx\Provisioning\Redirect;

use Cenx\Backup\Target\HttpClient;
use RuntimeException;

/**
 * Grandstream GDMS. Grandstream-Telefone fragen ab Werk GDMS; dort muss das
 * Gerät mit MAC-Adresse und Seriennummer in einem Standort stehen. Die Adresse
 * des Konfigurationsservers kommt aus der Vorlage des Standorts in GDMS
 * (einmalig einrichten), deshalb meldet sich ein Grandstream-Telefon beim
 * ersten Mal über den Erstzugang und übernimmt danach seinen eigenen Zugang.
 */
final class GrandstreamGdms implements RedirectService
{
    public const REGIONS = [
        'eu.gdms.cloud' => 'Europa',
        'www.gdms.cloud' => 'USA',
    ];

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $domain,
        private readonly string $username,
        private readonly string $password,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $siteId = '',
    ) {
    }

    public function name(): string
    {
        return 'Grandstream GDMS';
    }

    public function register(string $mac, string $url, string $username, string $password, string $serial): void
    {
        if ($serial === '') {
            throw new RuntimeException(t('GDMS verlangt die Seriennummer des Telefons (steht auf dem Etikett).'));
        }
        $token = $this->token();
        $device = [
            'deviceName' => 'CENX ' . strtoupper($mac),
            'mac' => strtoupper(implode(':', str_split($mac, 2))),
            'sn' => $serial,
        ];
        if ($this->siteId !== '') {
            $device['siteId'] = (int) $this->siteId;
        }
        $body = (string) json_encode([$device], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) (int) floor(microtime(true) * 1000);
        $signature = self::signature($token, $this->clientId, $this->clientSecret, $timestamp, $body);
        $response = $this->http->request(
            'POST',
            'https://' . $this->domain . '/oapi/v1.0.0/device/add?' . http_build_query([
                'access_token' => $token,
                'signature' => $signature,
                'timestamp' => $timestamp,
            ]),
            ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            $body,
        );
        $data = json_decode($response['body'], true);
        $code = is_array($data) ? (int) ($data['retCode'] ?? -1) : -1;
        if ($response['status'] !== 200 || $code !== 0) {
            $message = is_array($data) ? (string) ($data['msg'] ?? '') : mb_substr($response['body'], 0, 200);
            // Schon vorhanden ist kein Fehler: Das Gerät steht dann bereits in GDMS.
            if (!preg_match('/exist/i', $message)) {
                throw new RuntimeException(t('{service} antwortet mit HTTP {status}: {body}', [
                    'service' => $this->name(),
                    'status' => $response['status'],
                    'body' => $message,
                ]));
            }
        }
    }

    private function token(): string
    {
        $response = $this->http->request(
            'POST',
            'https://' . $this->domain . '/oapi/oauth/token',
            ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query([
                'username' => $this->username,
                // GDMS erwartet SHA-256 über den MD5-Hash des Passworts
                'password' => hash('sha256', md5($this->password)),
                'grant_type' => 'password',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ]),
        );
        $data = json_decode($response['body'], true);
        if ($response['status'] !== 200 || !is_array($data) || !is_string($data['access_token'] ?? null)) {
            throw new RuntimeException(t(
                'Anmeldung bei {service} fehlgeschlagen (HTTP {status}). Client-ID und Secret prüfen.',
                ['service' => $this->name(), 'status' => $response['status']],
            ));
        }

        return $data['access_token'];
    }

    public static function signature(
        string $token,
        string $clientId,
        string $clientSecret,
        string $timestamp,
        string $body,
    ): string {
        $base = "&access_token={$token}&client_id={$clientId}&client_secret={$clientSecret}&timestamp={$timestamp}&";
        if ($body !== '') {
            $base .= hash('sha256', $body) . '&';
        }

        return hash('sha256', $base);
    }
}
