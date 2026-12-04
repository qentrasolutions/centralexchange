<?php

declare(strict_types=1);

namespace Cenx\Mesh;

/**
 * HTTP(S) zu den Nachbarknoten mit curl, alle Nachbarn parallel.
 *
 * Das Zertifikat der Gegenstelle wird bewusst nicht geprüft: Knoten laufen oft
 * mit selbst signierten Zertifikaten und ohne Internet (kein Let's Encrypt).
 * Vertraulichkeit und Echtheit kommen aus der Hülle (Envelope), die mit dem
 * Verbundschlüssel verschlüsselt und signiert ist.
 */
final class CurlTransport implements MeshTransport
{
    public function send(array $requests, int $timeoutSeconds): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($requests as $id => $request) {
            $handle = curl_init($request['url']);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $request['body'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Expect:'],
                CURLOPT_CONNECTTIMEOUT => max(1, min(5, $timeoutSeconds)),
                CURLOPT_TIMEOUT => max(1, $timeoutSeconds),
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_PROXY => '',
                CURLOPT_NOPROXY => '*',
                CURLOPT_USERAGENT => 'CENX-Mesh/1',
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[$id] = $handle;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 0.2);
            }
        } while ($running > 0 && $status === CURLM_OK);

        $out = [];
        foreach ($handles as $id => $handle) {
            $body = curl_multi_getcontent($handle);
            $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $ms = (int) round((float) curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000);
            $out[$id] = curl_errno($handle) === 0 && $code > 0 && is_string($body)
                ? ['status' => $code, 'body' => $body, 'ms' => $ms]
                : null;
            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
        }
        curl_multi_close($multi);

        return $out;
    }
}
