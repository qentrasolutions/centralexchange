<?php

declare(strict_types=1);

namespace Tx9\Network\Firewall;

use RuntimeException;

/**
 * Spricht mit der Gegenstelle bin/tx9-firewall-probe, die auf einem Rechner
 * außerhalb des eigenen Netzes läuft und von dort aus prüft.
 *
 * Anfrage und Antwort sind mit HMAC-SHA256 über den gemeinsamen Schlüssel
 * signiert. Der Schlüssel selbst geht nie über die Leitung; so reicht auch
 * einfaches HTTP, und niemand kann Ergebnisse unterwegs fälschen.
 */
final class ProbeClient
{
    public const SIGNATURE_HEADER = 'X-Tx9-Signature';
    /** Gegenstellen mit älterem Stand (vor der Umbenennung) kennen nur diesen Namen */
    public const LEGACY_SIGNATURE_HEADER = 'X-Cenx-Signature';
    public const PROTOCOL_VERSION = 1;

    public function __construct(private readonly int $timeoutSeconds = 90)
    {
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     * @throws RuntimeException wenn die Gegenstelle nicht oder nicht gültig antwortet
     */
    public function send(CheckSettings $settings, array $request): array
    {
        $body = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n"
                    . self::SIGNATURE_HEADER . ': ' . self::sign($body, $settings->probeToken) . "\r\n"
                    . self::LEGACY_SIGNATURE_HEADER . ': ' . self::sign($body, $settings->probeToken) . "\r\n",
                'content' => $body,
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);
        $response = @file_get_contents($settings->probeUrl . '/check', false, $context);
        if ($response === false) {
            $error = error_get_last()['message'] ?? '';
            throw new RuntimeException(t('Gegenstelle {url} antwortet nicht. {error}', [
                'url' => $settings->probeUrl,
                'error' => preg_replace('/^.*?failed to open stream: /', '', $error) ?? $error,
            ]));
        }
        /** @var list<string> $http_response_header von PHP gesetzt */
        $headers = $http_response_header ?? [];

        return self::verify($response, $headers, $settings->probeToken, (string) ($request['nonce'] ?? ''));
    }

    public static function sign(string $body, string $token): string
    {
        return hash_hmac('sha256', $body, $token);
    }

    /**
     * @param list<string> $headers
     * @return array<string, mixed>
     */
    public static function verify(string $body, array $headers, string $token, string $nonce): array
    {
        $signature = '';
        foreach ($headers as $header) {
            foreach ([self::SIGNATURE_HEADER, self::LEGACY_SIGNATURE_HEADER] as $name) {
                if ($signature === '' && stripos($header, $name . ':') === 0) {
                    $signature = trim(substr($header, strlen($name) + 1));
                }
            }
        }
        $data = json_decode($body, true);
        if ($signature === '' || !hash_equals(self::sign($body, $token), $signature)) {
            $message = is_array($data) && isset($data['error']) && is_string($data['error'])
                ? $data['error']
                : t('Die Antwort der Gegenstelle ist nicht gültig signiert. Stimmt der Schlüssel?');

            throw new RuntimeException($message);
        }
        if (!is_array($data) || ($data['nonce'] ?? null) !== $nonce) {
            throw new RuntimeException(t('Die Antwort der Gegenstelle passt nicht zur Anfrage.'));
        }
        if (isset($data['error'])) {
            throw new RuntimeException(t('Gegenstelle meldet: {error}', ['error' => (string) $data['error']]));
        }

        return $data;
    }
}
