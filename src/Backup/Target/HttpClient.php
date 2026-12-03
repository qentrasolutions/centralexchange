<?php

declare(strict_types=1);

namespace Cenx\Backup\Target;

use CurlHandle;
use RuntimeException;

/**
 * Schlanker HTTP-Client auf Basis von ext-curl für S3 und WebDAV.
 */
class HttpClient
{
    /**
     * @param array<string, string> $headers
     * @param array{0: string, 1: string}|null $basicAuth
     * @return array{status: int, body: string, headers?: array<string, string>} Kopfzeilen klein geschrieben
     */
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        ?string $uploadFile = null,
        ?array $basicAuth = null,
        bool $verifyTls = true,
    ): array {
        $curl = $this->init($url, $verifyTls);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        if ($method === 'HEAD') {
            curl_setopt($curl, CURLOPT_NOBODY, true);
        }
        $file = null;
        if ($uploadFile !== null) {
            $file = fopen($uploadFile, 'rb');
            if ($file === false) {
                throw new RuntimeException("Datei {$uploadFile} kann nicht gelesen werden.");
            }
            curl_setopt($curl, CURLOPT_UPLOAD, true);
            curl_setopt($curl, CURLOPT_INFILE, $file);
            curl_setopt($curl, CURLOPT_INFILESIZE, (int) filesize($uploadFile));
            // PUT per UPLOAD; andere Methoden bleiben über CUSTOMREQUEST erhalten.
        } elseif ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        if ($basicAuth !== null) {
            curl_setopt($curl, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($curl, CURLOPT_USERPWD, $basicAuth[0] . ':' . $basicAuth[1]);
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        // Kein "Expect: 100-continue": manche Server antworten darauf nicht.
        $lines[] = 'Expect:';
        curl_setopt($curl, CURLOPT_HTTPHEADER, $lines);
        $received = [];
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function ($c, string $line) use (&$received): int {
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $received[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }

            return strlen($line);
        });

        $response = curl_exec($curl);
        if ($file !== null) {
            fclose($file);
        }
        if ($response === false) {
            $error = curl_error($curl);
            throw new RuntimeException(t('Verbindung fehlgeschlagen: {error}', ['error' => $error]));
        }

        return [
            'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'body' => (string) $response,
            'headers' => $received,
        ];
    }

    protected function init(string $url, bool $verifyTls): CurlHandle
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new RuntimeException(t('Nur http:// und https:// werden unterstützt.'));
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 15,
            // Abbruch, wenn eine Minute lang weniger als 1 KB/s fließt; große Uploads dürfen dauern.
            CURLOPT_LOW_SPEED_LIMIT => 1024,
            CURLOPT_LOW_SPEED_TIME => 60,
            CURLOPT_SSL_VERIFYPEER => $verifyTls,
            CURLOPT_SSL_VERIFYHOST => $verifyTls ? 2 : 0,
            CURLOPT_USERAGENT => 'CENX-Backup',
        ]);

        return $curl;
    }
}
