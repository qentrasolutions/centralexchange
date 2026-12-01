<?php

declare(strict_types=1);

namespace Cenx\Backup\Target;

use Cenx\Backup\ArchiveName;
use RuntimeException;

/**
 * WebDAV, z. B. Nextcloud, ownCloud, viele NAS-Systeme.
 * Nextcloud-URL: https://cloud.example.at/remote.php/dav/files/<benutzer>/Backups/CENX/
 */
final class WebDavTarget implements BackupTarget
{
    private readonly string $url;

    public function __construct(
        string $url,
        private readonly string $username,
        private readonly string $password,
        private readonly bool $verifyTls = true,
        private readonly HttpClient $http = new HttpClient(),
    ) {
        if (!preg_match('#^https?://[^/]+#i', $url)) {
            throw new RuntimeException(t(
                'WebDAV-Adresse als URL angeben, z. B. https://cloud.example.at/remote.php/dav/files/benutzer/Backups/',
            ));
        }
        $this->url = rtrim($url, '/') . '/';
    }

    public function test(): void
    {
        $this->ensureFolder();
        $this->list();
    }

    public function upload(string $localFile, string $name): void
    {
        $this->ensureFolder();
        $response = $this->send('PUT', $this->url . rawurlencode($name), [
            'Content-Type' => 'application/octet-stream',
        ], null, $localFile);
        $this->expect($response, [200, 201, 204], 'Hochladen');
    }

    public function list(): array
    {
        $body = '<?xml version="1.0"?><d:propfind xmlns:d="DAV:"><d:prop><d:resourcetype/></d:prop></d:propfind>';
        $response = $this->send('PROPFIND', $this->url, [
            'Depth' => '1',
            'Content-Type' => 'application/xml; charset=utf-8',
        ], $body);
        $this->expect($response, [207], 'Auflisten');

        return self::parseListing($response['body']);
    }

    public function delete(string $name): void
    {
        $response = $this->send('DELETE', $this->url . rawurlencode($name));
        $this->expect($response, [200, 204, 404], 'Löschen');
    }

    /**
     * @return list<string>
     */
    public static function parseListing(string $xml): array
    {
        preg_match_all('#<(?:[a-zA-Z0-9]+:)?href>([^<]+)</(?:[a-zA-Z0-9]+:)?href>#', $xml, $matches);
        $names = [];
        foreach ($matches[1] as $href) {
            $path = (string) parse_url(html_entity_decode($href, ENT_XML1), PHP_URL_PATH);
            $name = rawurldecode(basename(rtrim($path, '/')));
            if (ArchiveName::isBackup($name)) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    private function ensureFolder(): void
    {
        $response = $this->send('PROPFIND', $this->url, ['Depth' => '0']);
        if ($response['status'] === 404) {
            $created = $this->send('MKCOL', $this->url);
            $this->expect($created, [201], 'Ordner anlegen');

            return;
        }
        $this->expect($response, [207], 'Verbindung');
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string}
     */
    private function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        ?string $file = null,
    ): array {
        return $this->http->request(
            $method,
            $url,
            $headers,
            $body,
            $file,
            $this->username === '' ? null : [$this->username, $this->password],
            $this->verifyTls,
        );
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
        $hint = match ($response['status']) {
            401 => t(': Benutzername oder Passwort falsch (bei Nextcloud ein App-Passwort verwenden)'),
            403 => t(': keine Berechtigung'),
            404, 409 => t(': übergeordneter Ordner existiert nicht'),
            405 => t(': Adresse ist kein WebDAV-Ordner'),
            507 => t(': Speicherplatz voll'),
            default => '',
        };

        throw new RuntimeException("{$action} fehlgeschlagen, HTTP {$response['status']}{$hint}.");
    }
}
